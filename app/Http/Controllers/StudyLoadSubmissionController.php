<?php

namespace App\Http\Controllers;

use App\Models\{StudyLoad, User};
use App\Services\StudyLoadSubmissionService;
use Illuminate\Http\{RedirectResponse, Request, Response, UploadedFile};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudyLoadSubmissionController extends Controller
{
    public function indexStudent(Request $request, StudyLoadSubmissionService $submissions): Response
    {
        $student = $this->actor($request, 'student');
        $draftData = ['draft'=>null, 'draftRevision'=>null, 'draftError'=>null];
        try { $draftData = $submissions->savedDraft($student) + ['draftError'=>null]; }
        catch (ValidationException) { $draftData['draftError'] = 'Save a valid reviewed study-load draft before submitting.'; }
        $studyLoad = StudyLoad::currentVerifiedForStudent($student);
        $studyLoad?->load(['items'=>fn ($items) => $items->where('enrollment_status','enrolled')
            ->whereHas('classOffering', fn ($offering) => $offering->where('academic_term_id', $studyLoad->academic_term_id)
                ->where('status','active')->whereHas('subject', fn ($subject) => $subject->where('is_active',true))),
            'items.classOffering.subject', 'items.classOffering.meetings', 'items.classOffering.activeFacultyAssignment.faculty']);
        return response()->view('proposal.study-load', $draftData + ['studyLoad'=>$studyLoad,
            'submissions'=>StudyLoad::where('student_user_id',$student->id)->whereIn('submission_status',['pending','returned','approved'])
                ->with('term')->latest('updated_at')->get()])->header('Cache-Control','no-store');
    }

    public function storeStudent(Request $request, StudyLoadSubmissionService $submissions): RedirectResponse
    {
        $student = $this->actor($request, 'student');
        $document = $request->file('document');
        if ($document instanceof UploadedFile && !$document->isValid()) {
            $message = match ($document->getError()) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The document exceeds the server upload limit. Choose a smaller file or contact the administrator.',
                UPLOAD_ERR_PARTIAL => 'The document upload was interrupted. Select the file again and retry.',
                UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE => 'Temporary upload storage is unavailable. Please try again or contact the administrator.',
                UPLOAD_ERR_EXTENSION => 'The server blocked this document upload. Contact the administrator.',
                default => 'The document could not be uploaded. Select the file again and retry.',
            };
            throw ValidationException::withMessages(['document'=>$message]);
        }
        $request->validate(['document'=>['required','file','max:8192']], [
            'document.required'=>'Choose the original study-load document.',
            'document.max'=>'Choose a document no larger than 8 MB.',
        ]);
        $submissions->submit($student, $request->only(['draft_revision','review_confirmed']), $request->file('document'));
        return redirect()->route('student.study-load')->with('success','Study load submitted for review.');
    }

    public function indexAdmin(Request $request): Response
    {
        $this->actor($request, 'admin');
        return response()->view('proposal.study-load-submission-queue', [
            'submissions'=>StudyLoad::whereIn('submission_status',['pending','returned','approved'])->with(['student','term'])
                ->orderByRaw("CASE WHEN submission_status = 'pending' THEN 0 ELSE 1 END")
                ->orderByDesc('updated_at')->paginate(25),
        ])->header('Cache-Control','no-store');
    }

    public function showAdmin(Request $request, StudyLoad $studyLoad, StudyLoadSubmissionService $submissions): Response
    {
        return response()->view('proposal.study-load-submission-review', $submissions->review($this->actor($request,'admin'), $studyLoad))
            ->header('Cache-Control','no-store');
    }

    public function approve(Request $request, StudyLoad $studyLoad, StudyLoadSubmissionService $submissions): RedirectResponse
    {
        $saved = $submissions->approve($this->actor($request,'admin'), $studyLoad, $request->only([
            'submission_id','review_fingerprint','program_name','source_reference','verified','restore_dropped_offering_ids',
        ]) + ['restore_dropped_offering_ids'=>$request->input('restore_dropped_offering_ids',[])]);
        return redirect()->route('admin.study-load.submissions.show',$saved)->with('success','Study load approved and enrollment verified.');
    }

    public function returnForCorrection(Request $request, StudyLoad $studyLoad, StudyLoadSubmissionService $submissions): RedirectResponse
    {
        $saved = $submissions->returnForCorrection($this->actor($request,'admin'), $studyLoad, $request->only(['submission_id','review_notes']));
        return redirect()->route('admin.study-load.submissions.show',$saved)->with('success','Study load returned for correction.');
    }

    public function document(Request $request, StudyLoad $studyLoad, string $submissionId, StudyLoadSubmissionService $submissions): StreamedResponse
    {
        abort_unless($request->user(),403);
        $file = $submissions->document($request->user(), $studyLoad, $submissionId);
        return response()->streamDownload(function () use ($file) { echo $file['content']; }, $file['name'], [
            'Content-Type'=>$file['mime'], 'Content-Length'=>(string)strlen($file['content']),
            'Cache-Control'=>'private, no-store', 'X-Content-Type-Options'=>'nosniff', 'Content-Security-Policy'=>"sandbox",
        ]);
    }

    private function actor(Request $request, string $role): User
    {
        $actor = User::find($request->user()?->id);
        abort_unless($actor && $actor->role === $role && $actor->account_status === 'active',403);
        return $actor;
    }
}
