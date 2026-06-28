<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RescheduleRequest extends Model
{
    protected $fillable = [
        'consultation_request_id',
        'appointment_schedule_id',
        'requested_by',
        'faculty_id',
        'old_date',
        'old_start_time',
        'requested_date',
        'requested_time',
        'reason',
        'reschedule_status',
    ];

    protected function casts(): array
    {
        return [
            'old_date' => 'date',
            'requested_date' => 'date',
        ];
    }
}
