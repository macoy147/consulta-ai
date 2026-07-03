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
        'target_office_type',
        'referral_reason',
        'minimum_necessary_summary',
        'urgency',
        'consent_required',
        'consent_status',
        'consent_exception_reason',
        'status',
        'referred_at',
        'accepted_by',
        'accepted_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'minimum_necessary_summary' => 'encrypted',
            'consent_required' => 'boolean',
            'referred_at' => 'datetime',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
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
