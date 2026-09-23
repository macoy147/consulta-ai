<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\{AcademicOfferingService, TeachingLoadImportMatcher, TeachingLoadOcrParser, TrOcrReader};
use Illuminate\Http\{JsonResponse, Request, Response};
use Illuminate\Support\Facades\{Crypt, Validator};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TeachingLoadImportController extends Controller
{
    private const SESSION_KEY = 'academic.teaching_load_import';

    public function index(Request $request, TrOcrReader $reader): Response
    {
        $this->authorizeAdmin($request);
        $request->session()->forget(self::SESSION_KEY);
        return response()->view('proposal.teaching-load-ocr', ['importMode' => true, 'draft' => null, 'trocrAvailable' => $reader->available(),
            'facultyMembers' => User::where('role', User::ROLE_FACULTY)->where('account_status', 'active')->orderBy('name')->get()])
            ->header('Cache-Control', 'no-store');
    }

    public function parse(Request $request, TeachingLoadOcrParser $parser): JsonResponse
    {
        $this->authorizeAdmin($request); $request->session()->forget(self::SESSION_KEY);
        try {
            $this->onlyKeys($request, ['raw_text']);
            $data = Validator::make($request->all(), ['raw_text' => ['required', 'string', 'max:40000']])->validate();
            return $this->json($parser->parse($data['raw_text']));
        } catch (ValidationException $error) { return $this->invalid($error); }
    }

    public function recognize(Request $request, TrOcrReader $reader, TeachingLoadOcrParser $parser): JsonResponse
    {
        $this->authorizeAdmin($request); $request->session()->forget(self::SESSION_KEY);
        try {
            $this->onlyKeys($request, ['image']);
            Validator::make($request->all(), ['image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192']])->validate();
            $image = $request->file('image'); $size = @getimagesize($image->getRealPath());
            if (!$size || $size[0] < 1 || $size[1] < 1 || $size[0] > 12000 || $size[1] > 12000 || $size[0] * $size[1] > 24000000
                || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                throw ValidationException::withMessages(['image' => 'Choose a valid image below 24 megapixels and 12,000 pixels per side.']);
            }
            $result = $reader->readTeachingLoad($image);
            return $this->json($result + $parser->parse($result['text']));
        } catch (ValidationException $error) { return $this->invalid($error); }
        catch (HttpException $error) { return $this->json(['message' => $error->getMessage()], $error->getStatusCode()); }
    }

    public function preview(Request $request, TeachingLoadImportMatcher $matcher, TeachingLoadOcrParser $parser): JsonResponse
    {
        $this->authorizeAdmin($request); $request->session()->forget(self::SESSION_KEY);
        try {
            $this->onlyKeys($request, ['faculty_user_id', 'fields', 'subjects', 'truncated', 'is_sample', 'review_confirmed', 'reader', 'raw_text']);
            $data = Validator::make($request->all(), ['faculty_user_id' => ['required', 'integer', 'exists:users,id'],
                'review_confirmed' => ['required', 'accepted'], 'is_sample' => ['required', 'boolean'], 'truncated' => ['required', 'boolean'],
                'raw_text' => ['sometimes', 'nullable', 'string', 'max:40000'], 'reader' => ['sometimes', 'in:tesseract,trocr,unknown']])->validate();
            $faculty = User::withTrashed()->findOrFail($data['faculty_user_id']);
            $input = $request->only(['fields', 'subjects', 'truncated', 'is_sample']);
            $raw = $data['raw_text'] ?? '';
            if (preg_match('/\b(?:FICTIONAL\s+SAMPLE|SAMPLE\s+(?:ONLY|DOCUMENT|TEACHING\s+LOAD)|NOT\s+AN\s+OFFICIAL|FOR\s+OCR\s+TESTING|DEMONSTRATION\s+DOCUMENT)\b/iu', $raw)) $input['is_sample'] = true;
            if ($raw !== '') {
                $parsed = $parser->parse($raw);
                if (in_array('Only the first 40 subject rows are shown. The remaining text is kept for review.', $parsed['warnings'], true)
                    || (is_array($input['subjects'] ?? null) && count($parsed['subjects']) > count($input['subjects']))) $input['truncated'] = true;
            }
            $preview = $matcher->preview($faculty, $input);
            $public = collect($preview)->except(['input', 'fingerprint'])->all();
            if ($preview['ready']) {
                $token = Str::random(64); $expires = now()->addMinutes(15);
                $stored = ['actor_id' => $request->user()->id, 'session_hash' => hash('sha256', $request->session()->getId()),
                    'token_hash' => hash('sha256', $token), 'expires_at' => $expires->timestamp, 'preview' => $preview];
                $request->session()->put(self::SESSION_KEY, Crypt::encryptString(json_encode($stored, JSON_THROW_ON_ERROR)));
                $public += ['preview_token' => $token, 'expires_at' => $expires->toIso8601String()];
            }
            return $this->json($public);
        } catch (ValidationException $error) { return $this->invalid($error); }
    }

    public function commit(Request $request, AcademicOfferingService $offerings, TeachingLoadImportMatcher $matcher): JsonResponse
    {
        $this->authorizeAdmin($request);
        try {
            $this->onlyKeys($request, ['preview_token', 'source_reference', 'verified', 'restore_offering_ids']);
            $data = Validator::make($request->all(), ['preview_token' => ['required', 'string', 'size:64'],
                'source_reference' => ['required', 'string', 'max:255'], 'verified' => ['required', 'accepted'],
                'restore_offering_ids' => ['present', 'array', 'max:40'], 'restore_offering_ids.*' => ['required', 'integer', 'min:1', 'distinct']])->validate();
        } catch (ValidationException $error) { return $this->invalid($error); }
        $stored = null;
        try {
            $encrypted = $request->session()->get(self::SESSION_KEY);
            if (is_string($encrypted)) $stored = json_decode(Crypt::decryptString($encrypted), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) { /* Invalid private state requires another review. */ }
        if (!is_array($stored) || ($stored['actor_id'] ?? null) !== $request->user()->id
            || !is_string($stored['session_hash'] ?? null) || !hash_equals($stored['session_hash'], hash('sha256', $request->session()->getId()))
            || !is_string($stored['token_hash'] ?? null) || !hash_equals($stored['token_hash'], hash('sha256', $data['preview_token']))
            || !is_int($stored['expires_at'] ?? null) || $stored['expires_at'] <= now()->timestamp || !is_array($stored['preview'] ?? null)
            || ($stored['preview']['ready'] ?? null) !== true || !is_int($stored['preview']['faculty_id'] ?? null)
            || !is_array($stored['preview']['reviewed_offerings'] ?? null)) return $this->expired($request);
        $preview = $stored['preview'];
        $faculty = User::withTrashed()->find($preview['faculty_id']);
        if (!$faculty) return $this->expired($request);
        try {
            $saved = $offerings->assignReviewedTeachingLoad($faculty, $preview['reviewed_offerings'],
                collect($data)->except('preview_token')->all(), $request->user(), fn (array $context) => $matcher->recheck($preview, $context));
        } catch (ValidationException $error) {
            if (array_keys($error->errors()) === ['restore_offering_ids']) return $this->invalid($error);
            $request->session()->forget(self::SESSION_KEY); return $this->invalid($error, 409);
        } catch (\Throwable $error) {
            $request->session()->forget(self::SESSION_KEY); throw $error;
        }
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->flash('success', 'Verified teaching assignments saved.');
        return $this->json(['assignment_count' => $saved->count(), 'class_offering_ids' => $saved->modelKeys(),
            'redirect_url' => route('admin.academic.index', ['tab' => 'offerings', 'term_id' => $saved->first()->academic_term_id, 'edit' => $saved->first()->id])]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request); $request->session()->forget(self::SESSION_KEY);
        return $this->json(['cancelled' => true]);
    }

    private function expired(Request $request): JsonResponse
    {
        $request->session()->forget(self::SESSION_KEY);
        return $this->json(['message' => 'This review has expired or changed. Review matches again.'], 409);
    }
    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->isAdmin() && $request->user()->account_status === 'active', 403);
    }
    private function onlyKeys(Request $request, array $keys): void
    {
        if (array_diff(array_keys($request->all()), $keys)) throw ValidationException::withMessages(['document' => 'The request contains unsupported fields.']);
    }
    private function invalid(ValidationException $error, int $status = 422): JsonResponse
    {
        return $this->json(['message' => 'Review the highlighted information and try again.', 'errors' => $error->errors()], $status);
    }
    private function json(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }
}
