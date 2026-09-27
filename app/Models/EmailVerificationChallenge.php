<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmailVerificationChallenge extends Model
{
    protected $primaryKey = 'user_id';
    public $incrementing = false;
    protected $guarded = ['user_id'];
    protected $hidden = ['challenge_id', 'code_digest', 'email_digest', 'issued_at', 'expires_at',
        'resend_available_at', 'wrong_attempts', 'issuance_history'];

    protected function casts(): array
    {
        return ['issued_at' => 'integer', 'expires_at' => 'integer', 'resend_available_at' => 'integer',
            'wrong_attempts' => 'integer', 'issuance_history' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
