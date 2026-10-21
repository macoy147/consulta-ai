<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use JsonException;

/** Reads an untrusted correction artifact; it never establishes academic authority. */
class ReviewedStudyLoadDraft
{
    public const MAX_BYTES = 262144;

    public function __construct(private readonly StudyLoadOcrParser $parser) {}

    public function decode(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) $this->invalid();
        try {
            $data = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            $this->invalid();
        }
        $allowed = ['fields', 'subjects', 'raw_text', 'reader', 'is_sample', 'verified', 'status',
            'exported_at', 'truncated', 'document_type'];
        if (! is_array($data) || array_is_list($data) || array_diff(array_keys($data), $allowed)
            || ($data['verified'] ?? null) !== false || ! is_bool($data['is_sample'] ?? null)
            || (array_key_exists('truncated', $data) && ! is_bool($data['truncated']))) {
            $this->invalid();
        }
        $rules = [
            'fields' => ['required', 'array:'.implode(',', array_keys(StudyLoadOcrParser::FIELD_LIMITS))],
            'subjects' => ['required', 'array', 'min:1', 'max:40'],
            'subjects.*' => ['required', 'array:'.implode(',', array_keys(StudyLoadOcrParser::SUBJECT_LIMITS))],
            'raw_text' => ['required', 'string', 'max:40000'],
            'reader' => ['required', 'string', 'in:tesseract,trocr,unknown'],
            'status' => ['required', 'string', 'in:unverified_review_draft'],
            'exported_at' => ['required', 'string', 'max:40', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'document_type' => ['sometimes', 'required', 'string', 'in:study_load'],
        ];
        foreach (StudyLoadOcrParser::FIELD_LIMITS as $name => $limit) {
            $rules['fields.'.$name] = [in_array($name, ['student_name', 'student_id'], true) ? 'required' : 'nullable', 'string', 'max:'.$limit];
        }
        foreach (StudyLoadOcrParser::SUBJECT_LIMITS as $name => $limit) {
            $rules['subjects.*.'.$name] = [in_array($name, ['edp_code', 'subject_code'], true) ? 'required' : 'nullable', 'string', 'max:'.$limit];
        }
        if (Validator::make($data, $rules)->fails() || ! array_is_list($data['subjects'] ?? [])) $this->invalid();
        $fields = [];
        foreach (StudyLoadOcrParser::FIELD_LIMITS as $name => $limit) $fields[$name] = $data['fields'][$name] ?? '';
        $subjects = [];
        foreach ($data['subjects'] as $row) {
            $subject = [];
            foreach (StudyLoadOcrParser::SUBJECT_LIMITS as $name => $limit) $subject[$name] = $row[$name] ?? '';
            $subjects[] = $subject;
        }
        $parsed = $this->parser->parse($data['raw_text']);
        $overflow = in_array('Only the first 40 subject rows are shown. The remaining text is kept for review.', $parsed['warnings'], true);

        return ['fields' => $fields, 'subjects' => $subjects, 'raw_text' => $data['raw_text'],
            'reader' => $data['reader'], 'is_sample' => $data['is_sample']
                || preg_match('/FICTIONAL SAMPLE|SAMPLE STUDY LOAD/i', $data['raw_text']) === 1,
            'truncated' => ($data['truncated'] ?? false) || $overflow, 'verified' => false,
            'status' => 'unverified_review_draft',
            'warnings' => $overflow ? ['Only the first 40 subject rows are shown. The remaining text is kept for review.'] : []];
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['draft' => 'Choose a valid unverified study-load draft, up to 256 KB.']);
    }
}
