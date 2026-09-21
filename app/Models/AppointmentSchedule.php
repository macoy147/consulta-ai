<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use App\Support\SchoolTime;
class AppointmentSchedule extends Model
{
    protected $table = 'appointments';
    protected $guarded = [];
    protected $attributes = ['revision' => 1, 'meeting_number' => 1];
    protected function casts(): array { return ['revision'=>'integer','meeting_number'=>'integer','scheduled_start'=>'datetime','scheduled_end'=>'datetime','requested_date'=>'date','student_confirmed_at'=>'datetime','completed_at'=>'datetime','cancelled_at'=>'datetime']; }
    public function scopeCurrent(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereExists(fn ($head) => $head->selectRaw('1')->from('consultation_cases as appointment_heads')
            ->whereColumn('appointment_heads.id', 'appointments.consultation_case_id')
            ->whereColumn('appointment_heads.current_appointment_id', 'appointments.id'));
    }
    public function consultationCase() { return $this->belongsTo(ConsultationCase::class); }
    public function request() { return $this->hasOneThrough(ConsultationRequest::class, ConsultationCase::class, 'id', 'id', 'consultation_case_id', 'consultation_request_id'); }
    public function student() { return $this->belongsTo(User::class, 'student_id'); }
    public function faculty() { return $this->belongsTo(User::class, 'provider_user_id'); }
    public function availability() { return $this->belongsTo(FacultyAvailability::class, 'availability_slot_id'); }
    public function getLocalScheduledStartAttribute() { return SchoolTime::local($this->scheduled_start); }
    public function getLocalScheduledEndAttribute() { return SchoolTime::local($this->scheduled_end); }
    public function getScheduledDateAttribute() { return $this->local_scheduled_start?->startOfDay(); }
    public function getStartTimeAttribute() { return $this->local_scheduled_start?->format('H:i:s'); }
    public function getEndTimeAttribute() { return $this->local_scheduled_end?->format('H:i:s'); }
    public function getAppointmentStatusAttribute() { return $this->status; }
    public function getFacultyIdAttribute() { return $this->provider_user_id; }
}
