<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class AppointmentSchedule extends Model
{
    protected $table = 'appointments';
    protected $guarded = [];
    protected function casts(): array { return ['scheduled_start'=>'datetime','scheduled_end'=>'datetime','requested_date'=>'date','student_confirmed_at'=>'datetime','completed_at'=>'datetime','cancelled_at'=>'datetime']; }
    public function consultationCase() { return $this->belongsTo(ConsultationCase::class); }
    public function request() { return $this->hasOneThrough(ConsultationRequest::class, ConsultationCase::class, 'id', 'id', 'consultation_case_id', 'consultation_request_id'); }
    public function student() { return $this->belongsTo(User::class, 'student_id'); }
    public function faculty() { return $this->belongsTo(User::class, 'provider_user_id'); }
    public function availability() { return $this->belongsTo(FacultyAvailability::class, 'availability_slot_id'); }
    public function getScheduledDateAttribute() { return $this->scheduled_start?->copy()->startOfDay(); }
    public function getStartTimeAttribute() { return $this->scheduled_start?->format('H:i:s'); }
    public function getEndTimeAttribute() { return $this->scheduled_end?->format('H:i:s'); }
    public function getAppointmentStatusAttribute() { return $this->status; }
    public function getFacultyIdAttribute() { return $this->provider_user_id; }
}
