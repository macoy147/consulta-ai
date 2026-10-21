<?php

namespace App\Http\Controllers;

use App\Models\{StudyLoad, User};
use App\Services\{AcademicEnrollmentService, ReviewedStudyLoadDraft, StudyLoadImportMatcher, StudyLoadOcrParser, TrOcrReader};
use Illuminate\Http\{JsonResponse, Request, Response};
use Illuminate\Support\Facades\{Crypt, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StudyLoadImportController extends Controller
{
    private const SESSION_KEY = 'academic.study_load_import';

    public function index(Request $request, TrOcrReader $reader): Response
    {
        $this->authorizeAdmin($request);
        return response()->view('proposal.study-load-ocr', [
            'importMode'=>true, 'draft'=>null, 'trocrAvailable'=>$reader->available(),
            'students'=>User::where('role', User::ROLE_STUDENT)->where('account_status','active')->orderBy('name')->get(),
        ])->header('Cache-Control','no-store');
    }

    public function parse(Request $request, StudyLoadOcrParser $parser): JsonResponse
    {
        $this->authorizeAdmin($request);
        try {
            $data = Validator::make($request->all(), ['raw_text'=>['required','string','max:40000']])->validate();
            return $this->json($parser->parse($data['raw_text']));
        } catch (ValidationException $exception) { return $this->invalid($exception); }
    }

    public function loadReviewedDraft(Request $request, ReviewedStudyLoadDraft $drafts): JsonResponse
    {
        $actor = User::find($request->user()?->id);
        abort_unless($actor?->isAdmin() && $actor->account_status === 'active', 403);
        $request->session()->forget(self::SESSION_KEY);
        try {
            $this->onlyKeys($request, ['draft', '_token']);
            $data = Validator::make($request->all(), ['draft' => ['required', 'file', 'max:256']])->validate();
            $contents = $data['draft']->get();
            if (! is_string($contents)) throw ValidationException::withMessages(['draft' => 'The reviewed draft could not be read.']);
            $draft = $drafts->decode($contents);
            return $this->json(['draft' => $draft]);
        } catch (ValidationException $exception) { return $this->invalid($exception); }
    }

    public function recognize(Request $request, TrOcrReader $reader, StudyLoadOcrParser $parser): JsonResponse
    {
        $this->authorizeAdmin($request);
        try {
            Validator::make($request->all(), ['image'=>['required','file','mimetypes:image/jpeg,image/png,image/webp','max:8192']])->validate();
            $image = $request->file('image');
            $size = @getimagesize($image->getRealPath());
            if (!$size || $size[0]<1 || $size[1]<1 || $size[0]>12000 || $size[1]>12000 || $size[0]*$size[1]>24000000
                || !in_array($size[2], [IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP], true)) {
                throw ValidationException::withMessages(['image'=>'Choose a valid image below 24 megapixels and 12,000 pixels per side.']);
            }
            $result = $reader->read($image);
            return $this->json($result + $parser->parse($result['text']));
        } catch (ValidationException $exception) { return $this->invalid($exception); }
        catch (HttpException $exception) { return $this->json(['message'=>$exception->getMessage()], $exception->getStatusCode()); }
    }

    public function preview(Request $request, StudyLoadImportMatcher $matcher, StudyLoadOcrParser $parser): JsonResponse
    {
        $this->authorizeAdmin($request);
        $request->session()->forget(self::SESSION_KEY);
        try {
            $this->onlyKeys($request, ['student_user_id','fields','subjects','truncated','is_sample','review_confirmed','reader','raw_text']);
            $data = Validator::make($request->all(), [
                'student_user_id'=>['required','integer','exists:users,id'],
                'review_confirmed'=>['required','accepted'], 'is_sample'=>['required','boolean'], 'truncated'=>['required','boolean'],
                'fields.program'=>['required','string','max:30'], 'fields.year_level'=>['required','string','max:30'],
                'fields.section'=>['nullable','string','max:30'],
                'raw_text'=>['sometimes','nullable','string','max:40000'], 'reader'=>['sometimes','in:tesseract,trocr,unknown'],
            ])->validate();
            $student = User::findOrFail($data['student_user_id']);
            $input = $request->only(['fields','subjects','truncated','is_sample']);
            if (preg_match('/FICTIONAL SAMPLE|SAMPLE STUDY LOAD/i', $data['raw_text'] ?? '') === 1) $input['is_sample'] = true;
            if (!empty($data['raw_text']) && in_array('Only the first 40 subject rows are shown. The remaining text is kept for review.', $parser->parse($data['raw_text'])['warnings'], true)) $input['truncated'] = true;
            $preview = $matcher->preview($student, $input);
            $public = collect($preview)->except(['input','fingerprint'])->all();
            if ($preview['ready']) {
                $token = Str::random(64);
                $expires = now()->addMinutes(15);
                $stored = ['actor_id'=>$request->user()->id, 'session_hash'=>hash('sha256',$request->session()->getId()),
                    'token_hash'=>hash('sha256',$token), 'expires_at'=>$expires->timestamp, 'preview'=>$preview];
                // Only bounded corrected fields are retained, encrypted inside private session storage.
                $request->session()->put(self::SESSION_KEY, Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)));
                $public += ['preview_token'=>$token,'expires_at'=>$expires->toIso8601String()];
            }
            return $this->json($public);
        } catch (ValidationException $exception) { return $this->invalid($exception); }
    }

    public function commit(Request $request, AcademicEnrollmentService $enrollments, StudyLoadImportMatcher $matcher): JsonResponse
    {
        $this->authorizeAdmin($request);
        try {
            $this->onlyKeys($request, ['preview_token','program_name','source_reference','verified','restore_dropped_offering_ids']);
            $data = Validator::make($request->all(), [
                'preview_token'=>['required','string','size:64'], 'program_name'=>['required','string','max:255'],
                'source_reference'=>['required','string','max:255'], 'verified'=>['required','accepted'],
                'restore_dropped_offering_ids'=>['present','array','max:40'],
                'restore_dropped_offering_ids.*'=>['required','integer','distinct'],
            ])->validate();
        } catch (ValidationException $exception) { return $this->invalid($exception); }
        $stored = null;
        try {
            $encrypted = $request->session()->get(self::SESSION_KEY);
            if (is_string($encrypted)) $stored = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) { /* Missing, corrupt or rotated state requires a new preview. */ }
        if (!is_array($stored) || ($stored['actor_id'] ?? null) !== $request->user()->id
            || !hash_equals((string)($stored['session_hash'] ?? ''), hash('sha256',$request->session()->getId()))
            || !hash_equals((string)($stored['token_hash'] ?? ''), hash('sha256',$data['preview_token']))
            || ($stored['expires_at'] ?? 0) <= now()->timestamp || !is_array($stored['preview'] ?? null)) {
            $request->session()->forget(self::SESSION_KEY);
            return $this->json(['message'=>'This review has expired or changed. Review matches again.'],409);
        }
        $preview = $stored['preview'];
        $fields = $preview['input']['fields'];
        $load = StudyLoad::where('student_user_id',$preview['student_id'])->where('academic_term_id',$preview['academic_term_id'])->first() ?? new StudyLoad;
        try {
            $saved = $enrollments->save($load, [
                'student_user_id'=>$preview['student_id'], 'academic_term_id'=>$preview['academic_term_id'],
                'enrollment_revision'=>$preview['enrollment_revision'], 'class_offering_ids'=>$preview['class_offering_ids'],
                'program_code'=>$fields['program'], 'year_level'=>$fields['year_level'], 'section_code'=>$fields['section'],
                'program_name'=>$data['program_name'], 'source_reference'=>$data['source_reference'], 'verified'=>$data['verified'],
                'restore_dropped_offering_ids'=>$data['restore_dropped_offering_ids'],
            ], $request->user(), true, fn (array $context) => $matcher->recheck($preview,$context));
        } catch (ValidationException $exception) {
            // Missing restoration choices are correctable without changing the matched references.
            if (array_keys($exception->errors()) === ['restore_dropped_offering_ids']) return $this->invalid($exception);
            $request->session()->forget(self::SESSION_KEY);
            return $this->invalid($exception,409);
        }
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->flash('success','Verified enrollment saved.');
        return $this->json(['enrollment_id'=>$saved->id,'redirect_url'=>route('admin.academic.index',[
            'tab'=>'enrollments','term_id'=>$saved->academic_term_id,'edit'=>$saved->id,
        ])]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);
        $request->session()->forget(self::SESSION_KEY);
        return $this->json(['cancelled'=>true]);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin() && $request->user()->account_status === 'active',403);
    }
    private function onlyKeys(Request $request, array $keys): void
    {
        if (array_diff(array_keys($request->all()),$keys)) throw ValidationException::withMessages(['document'=>'The request contains unsupported fields.']);
    }
    private function invalid(ValidationException $exception, int $status=422): JsonResponse
    {
        return $this->json(['message'=>'Review the highlighted information and try again.','errors'=>$exception->errors()],$status);
    }
    private function json(array $data, int $status=200): JsonResponse
    {
        return response()->json($data,$status)->header('Cache-Control','no-store');
    }
}
