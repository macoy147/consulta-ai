<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudyLoad extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['verified_at'=>'datetime']; }
    public function term() { return $this->belongsTo(AcademicTerm::class, 'academic_term_id'); }
    public function student() { return $this->belongsTo(User::class, 'student_user_id'); }
    public function items() { return $this->hasMany(StudyLoadItem::class); }
}
