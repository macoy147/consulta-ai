<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class RequestClarification extends Model
{
    protected $guarded = ['id', 'pending_request_id'];
    protected $hidden = ['question', 'response', 'cancellation_reason'];
    protected $attributes = ['status' => 'awaiting_response', 'revision' => 1];
    protected function casts(): array
    {
        return ['question' => 'encrypted', 'response' => 'encrypted', 'cancellation_reason' => 'encrypted',
            'revision' => 'integer', 'asked_by' => 'integer', 'replied_by' => 'integer', 'cancelled_by' => 'integer',
            'consultation_request_id' => 'integer', 'asked_at' => 'datetime', 'replied_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
    protected static function booted(): void { static::deleting(fn () => throw new LogicException('Clarification history cannot be deleted.')); }
    public function request() { return $this->belongsTo(ConsultationRequest::class, 'consultation_request_id'); }
    public function author() { return $this->belongsTo(User::class, 'asked_by')->withTrashed(); }
}
