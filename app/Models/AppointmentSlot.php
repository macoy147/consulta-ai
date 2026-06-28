<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppointmentSlot extends Model
{
    protected $fillable = [
        'faculty_id',
        'availability_id',
        'slot_date',
        'start_time',
        'end_time',
        'consultation_mode',
        'location_or_link',
        'slot_status',
        'expired_at',
    ];

    protected function casts(): array
    {
        return [
            'slot_date' => 'date',
            'expired_at' => 'datetime',
        ];
    }

    public function faculty()
    {
        return $this->belongsTo(User::class, 'faculty_id');
    }

    public function availability()
    {
        return $this->belongsTo(FacultyAvailability::class, 'availability_id');
    }

    public function schedule()
    {
        return $this->hasOne(AppointmentSchedule::class, 'appointment_slot_id');
    }
}
