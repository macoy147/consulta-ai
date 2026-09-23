<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudyLoad extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['verified_at'=>'datetime','enrollment_revision'=>'integer']; }
    public function term() { return $this->belongsTo(AcademicTerm::class, 'academic_term_id'); }
    public function student() { return $this->belongsTo(User::class, 'student_user_id'); }
    public function items() { return $this->hasMany(StudyLoadItem::class); }
    public function scopeCurrentVerified($query)
    {
        return $query->where('enrollment_status', 'officially_enrolled')->whereNotNull('verified_at')
            ->whereHas('term', fn ($term) => $term->where('is_active', true)
                ->whereDate('start_date', '<=', \App\Support\SchoolTime::today()->toDateString())->whereDate('end_date', '>=', \App\Support\SchoolTime::today()->toDateString()));
    }
}
