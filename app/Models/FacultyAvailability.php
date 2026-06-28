<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacultyAvailability extends Model
{
    protected $fillable = [
        'faculty_id',
        'day_of_week',
        'start_time',
        'end_time',
        'slot_duration_minutes',
        'consultation_mode',
        'location_or_link',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function faculty()
    {
        return $this->belongsTo(User::class, 'faculty_id');
    }

    public function slots()
    {
        return $this->hasMany(AppointmentSlot::class, 'availability_id');
    }
}
