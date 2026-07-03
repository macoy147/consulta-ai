<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FollowUp extends Model
{
    protected $fillable = [
        'consultation_case_id',
        'action_plan_id',
        'scheduled_at',
        'handled_by',
        'conducted_at',
        'student_response',
        'progress_notes',
        'outcome',
        'next_follow_up_at',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
            'conducted_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
            'student_response' => 'encrypted',
            'progress_notes' => 'encrypted',
        ];
    }

    public function consultationCase()
    {
        return $this->belongsTo(ConsultationCase::class);
    }

    public function actionPlan()
    {
        return $this->belongsTo(ActionPlan::class);
    }
}
