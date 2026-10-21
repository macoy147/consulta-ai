<?php

namespace Tests\Feature;

use App\Services\{ReviewedStudyLoadDraft, StudyLoadOcrParser};
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReviewedStudyLoadDraftTest extends TestCase
{
    private static function exportedDraft(): array
    {
        // The shape emitted by the existing Student "Download draft" control.
        return [
            'fields' => ['student_name' => 'Example, Morgan A.', 'student_id' => '00123456',
                'program' => 'BSIT', 'year_level' => '4', 'section' => 'A', 'semester' => '1st Semester',
                'school_year' => '2026-2027', 'enrollment_status' => 'OFFICIALLY ENROLLED'],
            'subjects' => [['edp_code' => '00123', 'subject_code' => 'IT-TEST 4', 'type' => '', 'units' => '3',
                'days' => 'MWF', 'time' => '1:30 PM - 2:30 PM', 'room' => 'Example room']],
            'raw_text' => "Student Name: Example, Morgan A.\nStudent ID: 00123456\n00123 IT-TEST 4 3 MWF 1:30 PM - 2:30 PM Example room",
            'reader' => 'tesseract', 'is_sample' => false, 'verified' => false,
            'status' => 'unverified_review_draft', 'exported_at' => '2026-10-20T12:30:00.123Z',
        ];
    }

    public function test_legacy_browser_export_round_trips_without_becoming_verified_or_selecting_an_account(): void
    {
        $export = self::exportedDraft();
        $draft = app(ReviewedStudyLoadDraft::class)->decode(json_encode($export, JSON_THROW_ON_ERROR));

        foreach (['fields', 'subjects', 'raw_text', 'reader', 'is_sample', 'verified', 'status'] as $key) {
            $this->assertSame($export[$key], $draft[$key], $key);
        }
        $this->assertFalse($draft['truncated']);
        $this->assertSame([], $draft['warnings']);
        $this->assertArrayNotHasKey('student_user_id', $draft);
        $this->assertArrayNotHasKey('preview_token', $draft);
        $this->assertArrayNotHasKey('exported_at', $draft);
    }

    public function test_optional_values_are_canonical_strings_and_untrusted_text_is_preserved_as_data(): void
    {
        $export = self::exportedDraft();
        $export['document_type'] = 'study_load';
        $export['truncated'] = false;
        $export['fields']['section'] = null;
        unset($export['fields']['program'], $export['subjects'][0]['room']);
        $export['subjects'][0]['type'] = null;
        $export['fields']['student_name'] = '<img src=x onerror=alert(1)>';
        $export['raw_text'] = "</script><script>alert('untrusted')</script>\n  literal \u{00F1} text  ";

        $draft = app(ReviewedStudyLoadDraft::class)->decode(json_encode($export, JSON_THROW_ON_ERROR));

        $this->assertSame('', $draft['fields']['section']);
        $this->assertSame('', $draft['fields']['program']);
        $this->assertSame('', $draft['subjects'][0]['type']);
        $this->assertSame('', $draft['subjects'][0]['room']);
        $this->assertSame($export['fields']['student_name'], $draft['fields']['student_name']);
        $this->assertSame($export['raw_text'], $draft['raw_text']);
        $this->assertSame(array_keys(StudyLoadOcrParser::FIELD_LIMITS), array_keys($draft['fields']));
        $this->assertSame(array_keys(StudyLoadOcrParser::SUBJECT_LIMITS), array_keys($draft['subjects'][0]));
        $this->assertFalse($draft['verified']);
    }

    public function test_sample_and_truncation_flags_survive_the_handoff_and_cannot_be_hidden_in_original_text(): void
    {
        $reader = app(ReviewedStudyLoadDraft::class);
        foreach (['is_sample', 'truncated'] as $flag) {
            $export = self::exportedDraft();
            $export[$flag] = true;
            $this->assertTrue($reader->decode(json_encode($export, JSON_THROW_ON_ERROR))[$flag]);
        }
        $export = self::exportedDraft();
        $export['raw_text'] = "FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD\n".$export['raw_text'];
        $this->assertTrue($reader->decode(json_encode($export, JSON_THROW_ON_ERROR))['is_sample']);

        $export = self::exportedDraft();
        $export['truncated'] = false;
        $export['raw_text'] = "Student Name: Example, Morgan A.\nStudent ID: 00123456\n";
        for ($i = 0; $i < 41; $i++) {
            $export['raw_text'] .= 'EDP-'.(100 + $i)." IT101 LEC 3 MWF 13:30-14:30 R-1\n";
        }
        $draft = $reader->decode(json_encode($export, JSON_THROW_ON_ERROR));
        $this->assertTrue($draft['truncated']);
        $this->assertNotEmpty($draft['warnings']);
        $this->assertCount(1, $draft['subjects']); // Never silently replace corrected rows with OCR guesses.
    }

    #[DataProvider('invalidFiles')]
    public function test_invalid_files_are_rejected_without_echoing_file_contents(string $json): void
    {
        try {
            app(ReviewedStudyLoadDraft::class)->decode($json);
            $this->fail('The untrusted draft should have been rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(['draft' => ['Choose a valid unverified study-load draft, up to 256 KB.']], $exception->errors());
        }
    }

    public static function invalidFiles(): iterable
    {
        yield 'invalid JSON' => ['{"fields":PRIVATE-DATA'];
        yield 'invalid UTF-8' => ["{\"fields\":\"\xB1\x31\"}"];
        yield 'scalar root' => ['"PRIVATE-DATA"'];
        yield 'list root' => ['[]'];
        yield 'null root' => ['null'];
        yield 'excessive depth' => [str_repeat('{"x":', 18).'null'.str_repeat('}', 18)];
        yield 'byte bound' => [str_repeat(' ', ReviewedStudyLoadDraft::MAX_BYTES + 1)];
        $changes = [
            'verified true' => ['verified', true],
            'verified integer false' => ['verified', 0],
            'sample string false' => ['is_sample', 'false'],
            'truncated integer' => ['truncated', 0],
            'other document type' => ['document_type', 'teaching_load'],
            'other status' => ['status', 'verified'],
            'reader array' => ['reader', ['tesseract']],
            'unknown reader' => ['reader', 'trusted-school-registry'],
            'timestamp executable' => ['exported_at', '<script>PRIVATE-DATA</script>'],
            'timestamp type' => ['exported_at', 1792499400],
            'unknown root authority' => ['student_user_id', 1],
            'path injection' => ['draft_path', '../ocr/study-load/1/draft.json'],
            'raw text array' => ['raw_text', ['PRIVATE-DATA']],
            'overlong raw text' => ['raw_text', str_repeat('x', 40001)],
            'fields list' => ['fields', ['PRIVATE-DATA']],
            'empty subjects' => ['subjects', []],
        ];
        foreach ($changes as $label => [$key, $value]) {
            $export = self::exportedDraft(); $export[$key] = $value;
            yield $label => [json_encode($export, JSON_THROW_ON_ERROR)];
        }
        foreach (['verified', 'is_sample', 'exported_at', 'reader', 'raw_text'] as $key) {
            $export = self::exportedDraft(); unset($export[$key]);
            yield 'missing '.$key => [json_encode($export, JSON_THROW_ON_ERROR)];
        }
        $export = self::exportedDraft(); $export['fields']['student_name'] = ['PRIVATE-DATA'];
        yield 'nested identity' => [json_encode($export, JSON_THROW_ON_ERROR)];
        $export = self::exportedDraft(); $export['fields']['student_name'] = str_repeat('x', StudyLoadOcrParser::FIELD_LIMITS['student_name'] + 1);
        yield 'overlong identity' => [json_encode($export, JSON_THROW_ON_ERROR)];
        $export = self::exportedDraft(); $export['fields']['role'] = 'admin';
        yield 'unknown field authority' => [json_encode($export, JSON_THROW_ON_ERROR)];
        $export = self::exportedDraft(); $export['subjects'][0]['class_offering_id'] = 1;
        yield 'unknown subject authority' => [json_encode($export, JSON_THROW_ON_ERROR)];
        $export = self::exportedDraft(); $export['subjects'][0]['room'] = ['PRIVATE-DATA'];
        yield 'nested subject' => [json_encode($export, JSON_THROW_ON_ERROR)];
        $export = self::exportedDraft(); $export['subjects'][0]['room'] = str_repeat('x', StudyLoadOcrParser::SUBJECT_LIMITS['room'] + 1);
        yield 'overlong subject' => [json_encode($export, JSON_THROW_ON_ERROR)];
        $export = self::exportedDraft(); $export['subjects'] = array_fill(0, 41, $export['subjects'][0]);
        yield 'too many rows' => [json_encode($export, JSON_THROW_ON_ERROR)];
        $export = self::exportedDraft(); $export['subjects'] = ['row' => $export['subjects'][0]];
        yield 'associative rows' => [json_encode($export, JSON_THROW_ON_ERROR)];
    }
}
