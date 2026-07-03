<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\User;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function download(Request $request, Attachment $attachment)
    {
        $user = $request->user();
        $consultationRequest = $attachment->consultation_request_id
            ? $attachment->consultationRequest()->first()
            : $attachment->consultationCase?->request;
        $case = $attachment->consultationCase ?? $consultationRequest?->consultationCase;

        $authorized = match ($user->role) {
            User::ROLE_STUDENT => $consultationRequest?->student_id === $user->id,
            User::ROLE_FACULTY => $case?->assigned_role === User::ROLE_FACULTY && $case?->assigned_user_id === $user->id,
            User::ROLE_DEAN => $case?->assigned_role === User::ROLE_DEAN && in_array($case?->assigned_user_id, [null, $user->id], true),
            User::ROLE_GUIDANCE_SAO => $case?->assigned_role === User::ROLE_GUIDANCE_SAO
                && ($case?->assigned_user_id === $user->id || ($case?->assigned_user_id === null && $case?->referrals()
                    ->where('target_role', User::ROLE_GUIDANCE_SAO)
                    ->where('target_office_type', $user->office_type)
                    ->whereIn('status', ['pending', 'accepted'])
                    ->exists())),
            default => false,
        };

        abort_unless($authorized, 403);
        abort_unless(Storage::disk($attachment->storage_disk)->exists($attachment->storage_path), 404);

        $this->audit->record('privacy', 'attachment_downloaded', $attachment, $user, null, ['confidentiality_level' => $attachment->confidentiality_level]);

        return Storage::disk($attachment->storage_disk)->download($attachment->storage_path, $attachment->original_filename);
    }
}
