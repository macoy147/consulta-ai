<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActionPlan extends Model
{
    protected $fillable = [
        'consultation_case_id',
        'created_by',
        'title',
        'summary',
        'status',
        'starts_on',
        'target_completion_date',
        'student_acknowledgment_status',
        'student_acknowledged_at',
        'student_clarification_note',
    ];

    protected function casts(): array
    {
        return [
            'summary' => 'encrypted',
            'starts_on' => 'date',
            'target_completion_date' => 'date',
            'student_acknowledged_at' => 'datetime',
        ];
    }

    public function consultationCase()
    {
        return $this->belongsTo(ConsultationCase::class);
    }

    public function items()
    {
        return $this->hasMany(ActionPlanItem::class)->orderBy('sort_order');
    }
}
