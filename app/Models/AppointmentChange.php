<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppointmentChange extends Model
{
    protected $fillable = [
        'appointment_schedule_id',
        'requested_by',
        'change_type',
        'old_date',
        'old_start_time',
        'old_end_time',
        'requested_date',
        'requested_start_time',
        'requested_end_time',
        'reason',
        'decision_status',
        'decided_by',
        'decided_at',
        'decision_notes',
    ];

    protected function casts(): array
    {
        return [
            'old_date' => 'date',
            'requested_date' => 'date',
            'decided_at' => 'datetime',
        ];
    }

    public function appointment()
    {
        return $this->belongsTo(AppointmentSchedule::class, 'appointment_schedule_id');
    }
}
