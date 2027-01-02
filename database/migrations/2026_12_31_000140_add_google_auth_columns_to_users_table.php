<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('google_sub', 255)->nullable()->unique()->after('email');
            $table->string('google_avatar', 2048)->nullable()->after('google_sub');
            $table->timestamp('google_linked_at')->nullable()->after('google_avatar');
            $table->string('auth_provider', 20)->default('local')->after('google_linked_at');
            $table->boolean('has_local_password')->default(true)->after('auth_provider');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['google_sub']);
            $table->dropColumn([
                'google_sub',
                'google_avatar',
                'google_linked_at',
                'auth_provider',
                'has_local_password',
            ]);
        });
    }
};
