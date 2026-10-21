<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\StudyLoadOcrParser;
use App\Services\TrOcrReader;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StudyLoadOcrController extends Controller
{
    public function index(Request $request, TrOcrReader $reader): View
    {
        $path = $this->draftPath($request);
        $stored = Storage::disk('local')->exists($path)
            ? json_decode(Storage::disk('local')->get($path), true)
            : null;
        $draft = is_array($stored) && isset($stored['fields'], $stored['subjects']) ? $stored : null;

        $trocrAvailable = $reader->available();

        return view('proposal.study-load-ocr', compact('draft', 'trocrAvailable'));
    }

    public function recognize(Request $request, TrOcrReader $reader, StudyLoadOcrParser $parser): JsonResponse
    {
        $this->draftPath($request);
        $validator = Validator::make($request->all(), [
            'image' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:8192'],
        ]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }
        $image = $request->file('image');
        $size = @getimagesize($image->getRealPath());
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] > 12000 || $size[1] > 12000
            || $size[0] * $size[1] > 24000000 || ! in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return $this->validationError(['image' => ['Choose a valid image below 24 megapixels and 12,000 pixels per side.']]);
        }
        try {
            $recognized = $reader->read($image);

            return response()->json($recognized + $parser->parse($recognized['text']))->header('Cache-Control', 'no-store');
        } catch (HttpException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->getStatusCode(), $exception->getHeaders())
                ->header('Cache-Control', 'no-store');
        }
    }

    public function parse(Request $request, StudyLoadOcrParser $parser): JsonResponse
    {
        $this->draftPath($request);
        $validator = Validator::make($this->inputForValidation($request), ['raw_text' => ['required', 'string', 'max:40000']]);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        return response()->json($parser->parse($validator->validated()['raw_text']));
    }

    public function saveDraft(Request $request): JsonResponse
    {
        $path = $this->draftPath($request);
        $rules = [
            'fields' => ['required', 'array:'.implode(',', array_keys(StudyLoadOcrParser::FIELD_LIMITS))],
            'subjects' => ['required', 'array', 'min:1', 'max:40'],
            'subjects.*' => ['required', 'array:'.implode(',', array_keys(StudyLoadOcrParser::SUBJECT_LIMITS))],
            'raw_text' => ['required', 'string', 'max:40000'],
            'is_sample' => ['required', 'boolean'],
            'truncated' => ['sometimes', 'boolean'],
            'reader' => ['sometimes', 'string', 'in:tesseract,trocr,unknown'],
            'review_confirmed' => ['required', 'boolean', 'accepted'],
        ];
        foreach (StudyLoadOcrParser::FIELD_LIMITS as $field => $limit) {
            $rules['fields.'.$field] = [in_array($field, ['student_name', 'student_id'], true) ? 'required' : 'nullable', 'string', 'max:'.$limit];
        }
        foreach (StudyLoadOcrParser::SUBJECT_LIMITS as $field => $limit) {
            $rules['subjects.*.'.$field] = [in_array($field, ['edp_code', 'subject_code'], true) ? 'required' : 'nullable', 'string', 'max:'.$limit];
        }
        $validator = Validator::make($this->inputForValidation($request), $rules);
        if ($validator->fails()) {
            return $this->validationError($validator->errors()->toArray());
        }

        $validated = $validator->validated();
        $fields = [];
        foreach (StudyLoadOcrParser::FIELD_LIMITS as $field => $limit) {
            $fields[$field] = $validated['fields'][$field] ?? '';
        }
        $subjects = array_map(function (array $row): array {
            $subject = [];
            foreach (StudyLoadOcrParser::SUBJECT_LIMITS as $field => $limit) {
                $subject[$field] = $row[$field] ?? '';
            }

            return $subject;
        }, array_values($validated['subjects']));

        $parsed = app(StudyLoadOcrParser::class)->parse($validated['raw_text']);
        $overflow = collect($parsed['warnings'] ?? [])->contains(fn ($warning) => str_starts_with($warning, 'Only the first 40 subject rows'));
        $draft = [
            'fields' => $fields,
            'subjects' => $subjects,
            'raw_text' => $validated['raw_text'],
            'is_sample' => (bool) $validated['is_sample'] || (bool) preg_match('/FICTIONAL SAMPLE|SAMPLE STUDY LOAD/i', $validated['raw_text']),
            'truncated' => (bool) ($validated['truncated'] ?? false) || $overflow,
            'reader' => $validated['reader'] ?? 'unknown',
            'verified' => false,
            'saved_at' => now()->toIso8601String(),
        ];
        $saved = DB::transaction(function () use ($request, $path, $draft): bool {
            $student = User::whereKey($request->user()->getKey())->lockForUpdate()->first();
            abort_unless($student && $student->isStudent() && $student->account_status === 'active', 403);

            return Storage::disk('local')->put($path, json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ['visibility' => 'private']);
        });
        if (! $saved) {
            return response()->json(['message' => 'The draft could not be saved. Please try again.'], 500);
        }

        return response()->json(['draft' => $draft])->header('Cache-Control', 'no-store');
    }

    private function draftPath(Request $request): string
    {
        abort_unless($request->user()?->isStudent() && $request->user()->account_status === 'active', 403);

        return 'ocr/study-load/'.$request->user()->getKey().'/draft.json';
    }

    private function validationError(array $errors): JsonResponse
    {
        return response()->json(['message' => 'Review the highlighted information and try again.', 'errors' => $errors], 422);
    }

    private function inputForValidation(Request $request): array
    {
        $input = $request->all();
        // Laravel trims normal form values. Preserve the original OCR text,
        // including line breaks, while still validating its type and length.
        if ($request->isJson()) {
            $original = json_decode($request->getContent(), true);
            if (is_array($original) && array_key_exists('raw_text', $original)) {
                $input['raw_text'] = $original['raw_text'];
            }
        }

        return $input;
    }
}
