<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AiTriageLog extends Model
{
    protected $table = 'ai_assessments';
    protected $guarded = [];
    protected function casts(): array { return ['reviewed_at'=>'datetime']; }
    public function suggestedCategory() { return $this->belongsTo(ConcernCategory::class, 'suggested_category_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
}
