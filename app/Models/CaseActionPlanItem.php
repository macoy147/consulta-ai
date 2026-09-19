<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class CaseActionPlanItem extends Model
{
    protected $guarded = ['id'];
    protected $attributes = ['status'=>'pending'];
    protected function casts(): array
    {
        return ['text'=>'encrypted','private_result'=>'encrypted','due_on'=>'date', 'sort_order'=>'integer',
            'completed_at'=>'datetime','cancelled_at'=>'datetime'];
    }
    protected static function booted(): void { static::deleting(fn()=>throw new LogicException('Action plan history cannot be deleted.')); }
    public function plan() { return $this->belongsTo(CaseActionPlan::class,'case_action_plan_id'); }
}
