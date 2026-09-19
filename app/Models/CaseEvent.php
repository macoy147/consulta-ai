<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaseEvent extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'occurred_at' => 'datetime'];
    }

    public function actor() { return $this->belongsTo(User::class, 'actor_user_id')->withTrashed(); }
    public function consultationCase() { return $this->belongsTo(ConsultationCase::class); }
    public function appointment() { return $this->belongsTo(AppointmentSchedule::class, 'appointment_id'); }
}
