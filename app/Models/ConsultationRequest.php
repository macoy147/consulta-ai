<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ConsultationRequest extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['preferred_date'=>'date','submitted_at'=>'datetime','reviewed_at'=>'datetime','initiated_by'=>'integer']; }
    public function initiatedBy() { return $this->belongsTo(User::class, 'initiated_by')->withTrashed(); }
    public function initiationLabel(): string { return match ($this->initiation_source) { 'student'=>'Submitted by Student', 'faculty'=>'Initiated by Faculty', default=>'Origin not recorded' }; }
    public function student() { return $this->belongsTo(User::class, 'student_id'); }
    public function faculty() { return $this->belongsTo(User::class, 'assigned_faculty_id'); }
    public function reviewer() { return $this->belongsTo(User::class, 'reviewed_by'); }
    public function term() { return $this->belongsTo(AcademicTerm::class, 'academic_term_id'); }
    public function studyLoadItem() { return $this->belongsTo(StudyLoadItem::class); }
    public function concernCategory() { return $this->belongsTo(ConcernCategory::class); }
    public function triageLog() { return $this->hasOne(AiTriageLog::class, 'consultation_request_id'); }
    public function validatedPriority(): ?string
    {
        $assessment = $this->triageLog;
        if ($assessment?->priority_ai_review && ($assessment->priority_ai_review['input_sha256'] ?? null) === hash('sha256', $this->concern_description)) return $this->priority;
        return \App\Services\HitlReviewService::initialComplete($this) ? $this->priority : null;
    }
    public function scopeWithValidatedPriority($query)
    {
        return $query->where(fn ($q) => $q->whereHas('triageLog', fn ($a) => $a->whereNotNull('priority_ai_review'))
            ->orWhere(fn ($r) => $r->whereNotNull('reviewed_at')->whereNotNull('reviewed_by')
                ->whereHas('triageLog', fn ($a) => $a->whereIn('review_status', ['accepted', 'modified'])->whereNotNull('reviewed_at')->whereNotNull('reviewed_by')))
            ->orWhere(fn ($r) => $r->whereNull('initiation_source')->whereDoesntHave('triageLog')));
    }
    public function appointmentSchedule() { return $this->hasOneThrough(AppointmentSchedule::class, ConsultationCase::class, 'consultation_request_id', 'consultation_case_id')->current(); }
    public function appointments() { return $this->hasManyThrough(AppointmentSchedule::class, ConsultationCase::class, 'consultation_request_id', 'consultation_case_id')->orderBy('meeting_number')->orderBy('appointments.id'); }
    public function routingDecisions() { return $this->hasMany(RoutingDecision::class); }
    public function consultationCase() { return $this->hasOne(ConsultationCase::class, 'consultation_request_id'); }
    public function clarificationRounds() { return $this->hasMany(RequestClarification::class, 'consultation_request_id'); }
}
