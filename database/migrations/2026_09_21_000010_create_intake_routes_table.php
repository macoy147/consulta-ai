<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('intake_routes', function (Blueprint $table) {
            $table->id();
            $table->string('route_code', 30)->unique();
            $table->string('mode', 20)->default('single_eligible');
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('revision')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        foreach (['faculty_adviser', 'dean', 'guidance_sao'] as $code) {
            DB::table('intake_routes')->insert([
                'route_code' => $code,
                'mode' => 'single_eligible',
                'revision' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('intake_routes');
    }
};
