<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class OfficeCaseRecord extends Model
{
    protected $guarded = ['id'];
    protected $attributes = ['status'=>'draft','revision'=>1];
    // Consumers must use OfficeRecordService's audience-specific DTO, not serialize ciphertext casts.
    protected $hidden = ['title','private_details','student_summary','staff_summary','private_result','private_reason'];
    protected function casts(): array
    {
        return ['revision'=>'integer','title'=>'encrypted','private_details'=>'encrypted',
            'student_summary'=>'encrypted','staff_summary'=>'encrypted','private_result'=>'encrypted','private_reason'=>'encrypted',
            'recorded_on'=>'date','follow_up_on'=>'date','published_at'=>'datetime','completed_at'=>'datetime','cancelled_at'=>'datetime'];
    }
    protected static function booted(): void
    {
        static::deleting(fn()=>throw new LogicException('Office record history cannot be deleted.'));
    }
    public function consultationCase() { return $this->belongsTo(ConsultationCase::class); }
    public function referral() { return $this->belongsTo(Referral::class); }
}
