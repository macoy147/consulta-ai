<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentAdviserAssignment extends Model
{
    public const MODES=['assigned','global_default'];
    protected $fillable=['student_user_id','academic_term_id','mode','faculty_user_id','revision','updated_by'];
    protected function casts(): array{return ['student_user_id'=>'integer','academic_term_id'=>'integer','faculty_user_id'=>'integer','revision'=>'integer','updated_by'=>'integer'];}
    public function student(): BelongsTo{return $this->belongsTo(User::class,'student_user_id')->withTrashed();}
    public function faculty(): BelongsTo{return $this->belongsTo(User::class,'faculty_user_id')->withTrashed();}
    public function term(): BelongsTo{return $this->belongsTo(AcademicTerm::class,'academic_term_id');}
    public function updatedBy(): BelongsTo{return $this->belongsTo(User::class,'updated_by')->withTrashed();}
}
