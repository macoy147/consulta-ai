<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DAYS = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
    private const MODES = ['Face-to-face','Online','Hybrid'];

    public function up(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['sqlite','mysql'], true)) throw new RuntimeException('Class meetings require a verified database driver.');
        if (Schema::hasTable('class_offering_meetings') || Schema::hasColumn('class_offerings', 'schedule_revision')) {
            throw new RuntimeException('Review the class-meeting migration state before continuing.');
        }
        // Validate every original block before any DDL; never guess missing days or clocks.
        foreach (DB::table('class_offerings')->orderBy('id')->get() as $offering) {
            if (!in_array($offering->day_of_week, self::DAYS, true)
                || !in_array($offering->delivery_mode, self::MODES, true)
                || !$this->validClock($offering->start_time) || !$this->validClock($offering->end_time)
                || $this->clock($offering->end_time) <= $this->clock($offering->start_time)) {
                throw new RuntimeException('Review invalid legacy class schedules before migration.');
            }
        }

        Schema::create('class_offering_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_offering_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('day_of_week', 12);
            $table->time('start_time');
            $table->time('end_time');
            $table->string('room_or_link')->nullable();
            $table->string('delivery_mode', 30);
            $table->timestamps();
            $table->unique(['class_offering_id','position'], 'class_meetings_position_unique');
            $table->unique(['class_offering_id','day_of_week','start_time','end_time'], 'class_meetings_block_unique');
        });
        if ($driver === 'sqlite') {
            DB::statement('ALTER TABLE class_offerings ADD COLUMN schedule_revision INTEGER NOT NULL DEFAULT 1 CHECK (schedule_revision > 0)');
        } else {
            Schema::table('class_offerings', fn (Blueprint $table) => $table->unsignedInteger('schedule_revision')->default(1));
            DB::statement('ALTER TABLE class_offerings ADD CONSTRAINT class_offerings_positive_revision CHECK (schedule_revision > 0)');
        }
        foreach (DB::table('class_offerings')->orderBy('id')->get() as $offering) {
            DB::table('class_offering_meetings')->insert([
                'class_offering_id' => $offering->id, 'position' => 1,
                'day_of_week' => $offering->day_of_week, 'start_time' => $offering->start_time,
                'end_time' => $offering->end_time, 'room_or_link' => $offering->room_or_link,
                'delivery_mode' => $offering->delivery_mode,
                'created_at' => $offering->created_at, 'updated_at' => $offering->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        // A legacy schema cannot represent multiple blocks. Refuse before destructive DDL.
        foreach (DB::table('class_offerings')->orderBy('id')->get() as $offering) {
            $meetings = DB::table('class_offering_meetings')->where('class_offering_id', $offering->id)->get();
            if ($meetings->count() !== 1 || (int) $meetings->first()->position !== 1) {
                throw new RuntimeException('Class meetings cannot be rolled back without losing schedule data. Apply a forward fix.');
            }
            foreach (['day_of_week','start_time','end_time','room_or_link','delivery_mode'] as $field) {
                if ($offering->$field !== $meetings->first()->$field) {
                    throw new RuntimeException('The legacy class projection differs from its meeting. Review before rollback.');
                }
            }
        }
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('ALTER TABLE class_offerings DROP COLUMN schedule_revision');
        } else {
            $maria = str_contains(strtolower((string) DB::selectOne('SELECT VERSION() AS version')->version), 'mariadb');
            DB::statement('ALTER TABLE class_offerings DROP '.($maria ? 'CONSTRAINT' : 'CHECK').' class_offerings_positive_revision');
            Schema::table('class_offerings', fn (Blueprint $table) => $table->dropColumn('schedule_revision'));
        }
        Schema::drop('class_offering_meetings');
    }

    private function validClock(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/D', $value) === 1;
    }

    private function clock(string $value): string { return strlen($value) === 5 ? $value.':00' : $value; }
};
