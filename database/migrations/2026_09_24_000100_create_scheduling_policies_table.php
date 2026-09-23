<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (!in_array($driver, ['sqlite', 'mysql'], true)) throw new RuntimeException('Scheduling policy requires a verified database driver.');
        if (Schema::hasTable('scheduling_policies')) throw new RuntimeException('Review the existing scheduling policy schema before continuing.');
        $shape = 'id = 1 AND availability_preview_days BETWEEN 1 AND 90 AND appointment_suggestion_days BETWEEN 1 AND 90'
            .' AND default_slot_duration_minutes IN (15,30,45,60,90,120) AND appointment_reminder_hours BETWEEN 1 AND 168'
            .' AND allowed_weekday_mask BETWEEN 1 AND 127 AND revision BETWEEN 1 AND 4294967295';
        if ($driver === 'sqlite') {
            $integers = ['id', 'availability_preview_days', 'appointment_suggestion_days', 'default_slot_duration_minutes',
                'appointment_reminder_hours', 'allowed_weekday_mask', 'revision'];
            foreach ($integers as $field) $shape .= " AND typeof($field) = 'integer'";
            DB::statement('CREATE TABLE scheduling_policies (id INTEGER PRIMARY KEY NOT NULL,
                availability_preview_days INTEGER NOT NULL, appointment_suggestion_days INTEGER NOT NULL,
                default_slot_duration_minutes INTEGER NOT NULL, appointment_reminder_hours INTEGER NOT NULL,
                allowed_weekday_mask INTEGER NOT NULL, revision INTEGER NOT NULL,
                updated_by INTEGER NULL REFERENCES users(id) ON DELETE SET NULL,
                created_at DATETIME NULL, updated_at DATETIME NULL,
                CONSTRAINT scheduling_policy_shape CHECK ('.$shape.'))');
        } else {
            Schema::create('scheduling_policies', function (Blueprint $table) {
                $table->unsignedInteger('id')->primary();
                foreach (['availability_preview_days', 'appointment_suggestion_days', 'default_slot_duration_minutes',
                    'appointment_reminder_hours', 'allowed_weekday_mask'] as $field) $table->unsignedSmallInteger($field);
                $table->unsignedInteger('revision');
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
            DB::statement('ALTER TABLE scheduling_policies ADD CONSTRAINT scheduling_policy_shape CHECK ('.$shape.')');
        }
        DB::table('scheduling_policies')->insert(['id' => 1, 'availability_preview_days' => 21,
            'appointment_suggestion_days' => 28, 'default_slot_duration_minutes' => 30,
            'appointment_reminder_hours' => 24, 'allowed_weekday_mask' => 127, 'revision' => 1,
            'updated_by' => null, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
    }

    public function down(): void
    {
        $rows = DB::table('scheduling_policies')->get();
        $defaults = ['id' => 1, 'availability_preview_days' => 21, 'appointment_suggestion_days' => 28,
            'default_slot_duration_minutes' => 30, 'appointment_reminder_hours' => 24, 'allowed_weekday_mask' => 127, 'revision' => 1];
        $pristine = $rows->count() === 1 && $rows->first()->updated_by === null;
        foreach ($defaults as $field => $value) $pristine = $pristine && (int) ($rows->first()?->$field ?? -1) === $value;
        if (!$pristine || DB::table('audit_logs')->where('action', 'scheduling.policy_updated')->exists()) {
            throw new RuntimeException('Scheduling policy history cannot be discarded. Apply a forward fix.');
        }
        Schema::drop('scheduling_policies');
    }
};
