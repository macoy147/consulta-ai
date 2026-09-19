<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Referral extends Model
{
    protected $fillable = [
        'referral_number',
        'consultation_case_id',
        'referred_by',
        'target_role',
        'target_user_id',
        'target_office',
        'reason',
        'minimum_necessary_summary',
        'status',
        'referred_at',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'minimum_necessary_summary' => 'encrypted',
            'referred_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function consultationCase()
    {
        return $this->belongsTo(ConsultationCase::class);
    }

    public function referredBy()
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    public function targetUser()
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }
}
