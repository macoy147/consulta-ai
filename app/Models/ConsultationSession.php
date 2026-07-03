<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultationSession extends Model
{
    protected $fillable = [
        'consultation_case_id',
        'appointment_schedule_id',
        'conducted_by',
        'started_at',
        'ended_at',
        'mode',
        'attendance_status',
        'outcome_summary',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'outcome_summary' => 'encrypted',
        ];
    }

    public function consultationCase()
    {
        return $this->belongsTo(ConsultationCase::class);
    }
}
