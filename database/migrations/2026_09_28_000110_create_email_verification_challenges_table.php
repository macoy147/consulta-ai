<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::getDriverName();
        if (! in_array($driver, ['sqlite', 'mysql'], true)) throw new RuntimeException('Email verification requires a verified database driver.');
        if (Schema::hasTable('email_verification_challenges')) throw new RuntimeException('Review the existing email verification schema before continuing.');

        $shape = 'wrong_attempts BETWEEN 0 AND 5'
            .' AND (challenge_id IS NULL OR LENGTH(challenge_id) = 64)'
            .' AND (code_digest IS NULL OR LENGTH(code_digest) = 64)'
            .' AND (email_digest IS NULL OR LENGTH(email_digest) = 64)'
            .' AND ((challenge_id IS NULL AND issued_at IS NULL AND expires_at IS NULL AND resend_available_at IS NULL)'
            .' OR (challenge_id IS NOT NULL AND issued_at IS NOT NULL AND issued_at >= 0 AND expires_at IS NOT NULL AND resend_available_at IS NOT NULL'
            .' AND expires_at = issued_at + 600 AND resend_available_at = issued_at + 60))'
            .' AND ((code_digest IS NULL AND email_digest IS NULL) OR (code_digest IS NOT NULL AND email_digest IS NOT NULL'
            .' AND challenge_id IS NOT NULL AND wrong_attempts < 5))';

        if ($driver === 'sqlite') {
            $shape .= " AND typeof(wrong_attempts) = 'integer'"
                ." AND (issued_at IS NULL OR typeof(issued_at) = 'integer')"
                ." AND (expires_at IS NULL OR typeof(expires_at) = 'integer')"
                ." AND (resend_available_at IS NULL OR typeof(resend_available_at) = 'integer')"
                ." AND json_valid(issuance_history) AND json_type(issuance_history) = 'array' AND json_array_length(issuance_history) <= 5";
            DB::statement('CREATE TABLE email_verification_challenges (
                user_id INTEGER PRIMARY KEY NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                challenge_id VARCHAR(64) NULL, code_digest VARCHAR(64) NULL, email_digest VARCHAR(64) NULL,
                issued_at INTEGER NULL, expires_at INTEGER NULL, resend_available_at INTEGER NULL,
                wrong_attempts INTEGER NOT NULL DEFAULT 0, issuance_history TEXT NOT NULL,
                created_at DATETIME NULL, updated_at DATETIME NULL,
                CONSTRAINT email_verification_challenge_shape CHECK ('.$shape.'))');
        } else {
            Schema::create('email_verification_challenges', function (Blueprint $table) {
                $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
                foreach (['challenge_id', 'code_digest', 'email_digest'] as $field) $table->string($field, 64)->nullable();
                foreach (['issued_at', 'expires_at', 'resend_available_at'] as $field) $table->unsignedBigInteger($field)->nullable();
                $table->unsignedTinyInteger('wrong_attempts')->default(0);
                $table->json('issuance_history');
                $table->timestamps();
            });
            $shape .= " AND JSON_TYPE(issuance_history) = 'ARRAY' AND JSON_LENGTH(issuance_history) <= 5";
            DB::statement('ALTER TABLE email_verification_challenges ADD CONSTRAINT email_verification_challenge_shape CHECK ('.$shape.')');
        }
    }

    public function down(): void
    {
        if (DB::table('email_verification_challenges')->exists()) {
            throw new RuntimeException('Email verification issuance history cannot be discarded. Apply a forward fix.');
        }
        Schema::drop('email_verification_challenges');
    }
};
