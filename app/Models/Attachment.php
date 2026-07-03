<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'consultation_request_id',
        'consultation_case_id',
        'case_note_id',
        'uploaded_by',
        'original_filename',
        'stored_filename',
        'storage_disk',
        'storage_path',
        'mime_type',
        'file_size_bytes',
        'file_hash',
        'confidentiality_level',
    ];

    public function consultationRequest()
    {
        return $this->belongsTo(ConsultationRequest::class);
    }

    public function consultationCase()
    {
        return $this->belongsTo(ConsultationCase::class);
    }
}
