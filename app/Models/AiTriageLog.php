<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiTriageLog extends Model
{
    protected $fillable = [
        'consultation_request_id',
        'input_text',
        'detected_category',
        'detected_priority',
        'triage_reason',
        'rule_used',
    ];
}
