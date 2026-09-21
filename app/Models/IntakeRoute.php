<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntakeRoute extends Model
{
    public const SLOTS = [
        'faculty_adviser' => ['role' => User::ROLE_FACULTY, 'label' => 'Faculty adviser'],
        'dean' => ['role' => User::ROLE_DEAN, 'label' => 'Dean'],
        'guidance_sao' => ['role' => User::ROLE_GUIDANCE_SAO, 'label' => 'Guidance / SAO'],
    ];

    public const MODES = ['single_eligible', 'assigned', 'disabled'];

    protected $fillable = ['route_code', 'mode', 'recipient_user_id', 'revision', 'updated_by'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'recipient_user_id' => 'integer', 'updated_by' => 'integer'];
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id')->withTrashed();
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by')->withTrashed();
    }
}
