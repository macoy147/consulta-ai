<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class StudyLoadItem extends Model
{
    protected $guarded = [];
    public function studyLoad() { return $this->belongsTo(StudyLoad::class); }
    public function classOffering() { return $this->belongsTo(ClassOffering::class); }
}
