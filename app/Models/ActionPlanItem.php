<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActionPlanItem extends Model
{
    protected $fillable = [
        'action_plan_id',
        'description',
        'assigned_to_user_id',
        'due_date',
        'status',
        'completed_at',
        'completion_notes',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'description' => 'encrypted',
            'completion_notes' => 'encrypted',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    public function actionPlan()
    {
        return $this->belongsTo(ActionPlan::class);
    }
}
