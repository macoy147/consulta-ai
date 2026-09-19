<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class CaseActionPlan extends Model
{
    protected $guarded = ['id'];
    protected $attributes = ['revision'=>1, 'status'=>'draft'];
    protected function casts(): array
    {
        return ['title'=>'encrypted', 'private_reason'=>'encrypted', 'revision'=>'integer',
            'published_revision'=>'integer', 'acknowledged_revision'=>'integer',
            'published_at'=>'datetime', 'acknowledged_at'=>'datetime', 'completed_at'=>'datetime', 'retired_at'=>'datetime'];
    }
    protected static function booted(): void { static::deleting(fn()=>throw new LogicException('Action plan history cannot be deleted.')); }
    public function consultationCase() { return $this->belongsTo(ConsultationCase::class); }
    public function items() { return $this->hasMany(CaseActionPlanItem::class)->orderBy('sort_order')->orderBy('id'); }
}
