<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ConsultationCase extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['current_appointment_id'=>'integer','opened_at'=>'datetime','closed_at'=>'datetime']; }
    public function request() { return $this->belongsTo(ConsultationRequest::class, 'consultation_request_id'); }
    public function validatedPriority(): ?string
    {
        // Limited referral views redact the relation. Return only the already-shareable priority scalar.
        $request = $this->request ?? $this->request()->with('triageLog')->first();
        if ($request && ! $request->triageLog && $request->initiation_source === null) return $this->priority;
        return $request?->validatedPriority();
    }
    public function student() { return $this->belongsTo(User::class, 'student_id'); }
    public function assignedUser() { return $this->belongsTo(User::class, 'assigned_user_id'); }
    public function appointment() { return $this->hasOne(AppointmentSchedule::class)->current(); }
    public function currentAppointment() { return $this->appointment(); }
    public function appointments() { return $this->hasMany(AppointmentSchedule::class)->orderBy('meeting_number')->orderBy('id'); }
    public function notes() { return $this->hasMany(CaseNote::class); }
    public function referrals() { return $this->hasMany(Referral::class); }
}
