<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClassSchedule extends Model
{
    protected $fillable = [
        'class_offering_id',
        'day_of_week',
        'start_time',
        'end_time',
        'room_or_location',
        'meeting_link',
    ];

    public function classOffering()
    {
        return $this->belongsTo(ClassOffering::class);
    }
}
