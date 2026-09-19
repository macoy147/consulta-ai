<?php

namespace App\Http\Controllers;

use App\Services\StudyLoadOcrParser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class StudyLoadOcrController extends Controller
{
    public function index(Request $request): View
    {
        $path = $this->draftPath($request);
        $stored = Storage::disk('local')->exists($path)
            ? json_decode(Storage::disk('local')->get($path), true)
            : null;
        $draft = is_array($stored) && isset($stored['fields'], $stored['subjects']) ? $stored : null;

        return view('proposal.study-load-ocr', compact('draft'));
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

        $draft = [
            'fields' => $fields,
            'subjects' => $subjects,
            'raw_text' => $validated['raw_text'],
            'is_sample' => (bool) $validated['is_sample'],
            'verified' => false,
            'saved_at' => now()->toIso8601String(),
        ];
        $saved = Storage::disk('local')->put($path, json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), ['visibility' => 'private']);
        if (! $saved) {
            return response()->json(['message' => 'The draft could not be saved. Please try again.'], 500);
        }

        return response()->json(['draft' => $draft]);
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
