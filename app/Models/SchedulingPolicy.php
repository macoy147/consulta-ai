<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SchedulingPolicy extends Model
{
    public $incrementing = false;

    protected $fillable = ['availability_preview_days', 'appointment_suggestion_days', 'default_slot_duration_minutes',
        'appointment_reminder_hours', 'allowed_weekday_mask', 'revision', 'updated_by'];

    protected function casts(): array
    {
        return ['id' => 'integer', 'availability_preview_days' => 'integer', 'appointment_suggestion_days' => 'integer',
            'default_slot_duration_minutes' => 'integer', 'appointment_reminder_hours' => 'integer',
            'allowed_weekday_mask' => 'integer', 'revision' => 'integer', 'updated_by' => 'integer'];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}
