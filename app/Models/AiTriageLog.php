<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiTriageLog extends Model
{
    protected $table = 'ai_assessments';
    protected $guarded = [];
    protected $hidden = ['priority_ai_payload', 'priority_ai_review'];
    protected function casts(): array { return ['reviewed_at'=>'datetime',
        'priority_ai_payload'=>'encrypted:array', 'priority_ai_review'=>'encrypted:array',
        'priority_ai_revision'=>'integer', 'priority_ai_generated_at'=>'datetime']; }
    public function suggestedCategory() { return $this->belongsTo(ConcernCategory::class, 'suggested_category_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
