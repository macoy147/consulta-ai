<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FacultyAssignment extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['is_active'=>'boolean', 'verified_by'=>'integer', 'verified_at'=>'datetime', 'verified_schedule_revision'=>'integer']; }
    public function classOffering() { return $this->belongsTo(ClassOffering::class); }
    public function faculty() { return $this->belongsTo(User::class, 'faculty_user_id'); }
    public function verifier() { return $this->belongsTo(User::class, 'verified_by')->withTrashed(); }
}
