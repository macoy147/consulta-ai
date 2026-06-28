<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsultationRequest extends Model
{
    protected $fillable = [
        'student_id',
        'assigned_faculty_id',
        'concern_title',
        'concern_description',
        'category',
        'priority',
        'preferred_date',
        'preferred_time',
        'preferred_mode',
        'request_status',
        'faculty_note',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'preferred_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function faculty()
    {
        return $this->belongsTo(User::class, 'assigned_faculty_id');
    }

    public function triageLog()
    {
        return $this->hasOne(AiTriageLog::class, 'consultation_request_id');
    }

    public function appointmentSchedule()
    {
        return $this->hasOne(AppointmentSchedule::class, 'consultation_request_id');
    }

    public function statusLogs()
    {
        return $this->hasMany(AppointmentStatusLog::class, 'consultation_request_id');
    }
}
