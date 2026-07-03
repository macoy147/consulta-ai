<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ClassOffering extends Model
{
    protected $guarded = [];
    public function subject() { return $this->belongsTo(Subject::class); }
    public function term() { return $this->belongsTo(AcademicTerm::class, 'academic_term_id'); }
    public function facultyAssignments() { return $this->hasMany(FacultyAssignment::class); }
    public function activeFacultyAssignment() { return $this->hasOne(FacultyAssignment::class)->where('is_active', true); }
}
