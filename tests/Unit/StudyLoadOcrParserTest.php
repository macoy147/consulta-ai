<?php

namespace Tests\Unit;

use App\Services\StudyLoadOcrParser;
use PHPUnit\Framework\TestCase;

class StudyLoadOcrParserTest extends TestCase
{
    public function test_sample_document_extracts_identity_and_all_three_subjects(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse(file_get_contents(__DIR__.'/../Fixtures/study-load-sample.txt'));

        $this->assertSame('Alex Sample', $parsed['fields']['student_name']);
        $this->assertSame('20000001', $parsed['fields']['student_id']);
        $this->assertSame('BSIT', $parsed['fields']['program']);
        $this->assertSame('2026-2027', $parsed['fields']['school_year']);
        $this->assertSame('Sample only', $parsed['fields']['enrollment_status']);
        $this->assertCount(3, $parsed['subjects']);
        $this->assertSame([
            'edp_code' => 'EDP-311-A', 'subject_code' => 'IT311', 'type' => 'LEC',
            'units' => '3', 'days' => 'MWF', 'time' => '08:00-09:00', 'room' => 'LAB-1',
        ], $parsed['subjects'][0]);
    }

    public function test_numeric_edp_spaced_codes_inline_labels_and_am_pm_times_are_supported(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse("Student Name: Jane Example  Student ID: 12345678\nCourse: BSCS | Year Level: 2 | Section: A\n12345 | GE 107 | LEC | 3.0 | Monday Wednesday | 8:00 AM - 9:30 AM | Room 301");

        $this->assertSame('Jane Example', $parsed['fields']['student_name']);
        $this->assertSame('12345678', $parsed['fields']['student_id']);
        $this->assertSame('BSCS', $parsed['fields']['program']);
        $this->assertSame('2', $parsed['fields']['year_level']);
        $this->assertSame('A', $parsed['fields']['section']);
        $this->assertSame('12345', $parsed['subjects'][0]['edp_code']);
        $this->assertSame('GE 107', $parsed['subjects'][0]['subject_code']);
        $this->assertSame('Monday Wednesday', $parsed['subjects'][0]['days']);
        $this->assertSame('8:00 AM - 9:30 AM', $parsed['subjects'][0]['time']);
        $this->assertSame('Room 301', $parsed['subjects'][0]['room']);
    }

    public function test_noise_and_unknown_rows_warn_without_inventing_student_details(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse("unreadable image output\n12345 ??? ???\nEDP-900-A IT900");

        $this->assertSame(array_fill_keys(array_keys(StudyLoadOcrParser::FIELD_LIMITS), ''), $parsed['fields']);
        $this->assertCount(1, $parsed['subjects']);
        $this->assertSame('', $parsed['subjects'][0]['units']);
        $this->assertSame('', $parsed['subjects'][0]['time']);
        $this->assertStringContainsString('possible subject row', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('Student name or student ID', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('Some document lines', implode(' ', $parsed['warnings']));
    }

    public function test_empty_or_conflicting_documents_remain_reviewable(): void
    {
        $empty = (new StudyLoadOcrParser)->parse('');
        $this->assertSame([], $empty['subjects']);
        $this->assertNotEmpty($empty['warnings']);

        $conflict = (new StudyLoadOcrParser)->parse("Name: Jane Sample\nName: Other Student");
        $this->assertSame('Jane Sample', $conflict['fields']['student_name']);
        $this->assertStringContainsString('Conflicting values', implode(' ', $conflict['warnings']));
    }
}
