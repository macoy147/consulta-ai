<?php

namespace Tests\Unit;

use App\Services\TeachingLoadOcrParser;
use PHPUnit\Framework\TestCase;

class TeachingLoadOcrParserTest extends TestCase
{
    public function test_fictional_load_extracts_identity_and_preserves_every_meeting(): void
    {
        $parsed = (new TeachingLoadOcrParser)->parse("FICTIONAL SAMPLE - NOT AN OFFICIAL SCHOOL RECORD\nTeaching Load\nFaculty name: Jordan Example\nFaculty ID: SAMPLE-FAC-01\nDepartment: Sample Computing Department\nSemester: First Semester | School year: 2026-2027\nEDP CODE SUBJECT TYPE UNITS SECTION DAYS TIME ROOM\nEDP-401-A IT401 LEC 3 4A MWF 08:00-09:00 R-401\nEDP-402-A IT402 LAB 1 4B Tuesday 10:00-12:00 Computer Lab 2\nEDP-402-A IT402 LAB 1 4B Thursday 10:00-12:00 Computer Lab 2");

        $this->assertSame(['faculty_name' => 'Jordan Example', 'faculty_id' => 'SAMPLE-FAC-01', 'department' => 'Sample Computing Department', 'semester' => 'First Semester', 'school_year' => '2026-2027'], $parsed['fields']);
        $this->assertCount(3, $parsed['subjects']);
        $this->assertSame(['edp_code' => 'EDP-401-A', 'subject_code' => 'IT401', 'type' => 'LEC', 'units' => '3', 'section' => '4A', 'days' => 'MWF', 'time' => '08:00-09:00', 'room' => 'R-401'], $parsed['subjects'][0]);
        $this->assertSame('EDP-402-A', $parsed['subjects'][2]['edp_code']);
        $this->assertSame('Thursday', $parsed['subjects'][2]['days']);
        $this->assertSame('Computer Lab 2', $parsed['subjects'][1]['room']);
        $this->assertSame([], $parsed['warnings']);
    }

    public function test_portal_labels_and_spaced_codes_keep_leading_zero_ids_and_blank_types(): void
    {
        $parsed = (new TeachingLoadOcrParser)->parse("Name SAMPLE, JORDAN Q. (00001234)\nDepartment Computing\n1st Semester S.Y. 2026 - 2027\nEDP CODE SUBJECT TYPE UNITS SECTION DAYS TIME ROOM\n08036 IT-ELEC 3 2 4A SAT 4:30 PM - 6:31 PM ELEM COMP LAB\n08028 IT-FREE EL 4 L 1 4A MWF 1:30 PM - 4:30 PM R-2");
        $this->assertSame('SAMPLE, JORDAN Q.', $parsed['fields']['faculty_name']);
        $this->assertSame('00001234', $parsed['fields']['faculty_id']);
        $this->assertSame('1st Semester', $parsed['fields']['semester']);
        $this->assertSame('2026-2027', $parsed['fields']['school_year']);
        $this->assertSame('08036', $parsed['subjects'][0]['edp_code']);
        $this->assertSame('IT-ELEC 3', $parsed['subjects'][0]['subject_code']);
        $this->assertSame('', $parsed['subjects'][0]['type']);
        $this->assertSame('2', $parsed['subjects'][0]['units']);
        $this->assertSame('IT-FREE EL 4', $parsed['subjects'][1]['subject_code']);
        $this->assertSame('L', $parsed['subjects'][1]['type']);
        $this->assertSame('4:30 PM - 6:31 PM', $parsed['subjects'][0]['time']);
    }

    public function test_pipe_headers_preserve_blank_cells_and_allow_reordered_columns(): void
    {
        $parsed = (new TeachingLoadOcrParser)->parse("Faculty name | Jordan Example\nEmployee ID 001234\nEDP CODE | SUBJECT | TYPE | UNITS | SECTION | DAYS | ROOM | TIME\n00123 | GE 107 | | 3.0 | BSIT 4A | Monday Wednesday | Room 301 | 8:00 AM - 9:30 AM\n00124 | GE 108 | LEC | 3 | BSIT 4A | Friday | | 08:00-09:00");
        $this->assertSame('001234', $parsed['fields']['faculty_id']);
        $this->assertSame('BSIT 4A', $parsed['subjects'][0]['section']);
        $this->assertSame('', $parsed['subjects'][0]['type']);
        $this->assertSame('3.0', $parsed['subjects'][0]['units']);
        $this->assertSame('Room 301', $parsed['subjects'][0]['room']);
        $this->assertSame('', $parsed['subjects'][1]['room']);
        $this->assertSame('08:00-09:00', $parsed['subjects'][1]['time']);
    }

    public function test_explicit_start_end_headers_preserve_meetings_and_do_not_invent_units(): void
    {
        $parsed = (new TeachingLoadOcrParser)->parse("Faculty identifier: SAMPLE-FAC-01\nEDP CODE | SUBJECT | TYPE | SECTION | DAY | START | END | ROOM\nEDP-311-A | IT311 | LEC | 3B | Monday | 08:00 | 09:00 | LAB-1\nEDP-311-A | IT311 | LEC | 3B | Wednesday | 08:00 | 09:00 | LAB-1");
        $this->assertCount(2, $parsed['subjects']);
        $this->assertSame('SAMPLE-FAC-01', $parsed['fields']['faculty_id']);
        $this->assertSame('08:00-09:00', $parsed['subjects'][0]['time']);
        $this->assertSame('', $parsed['subjects'][0]['units']);
        $this->assertSame('Wednesday', $parsed['subjects'][1]['days']);
        $this->assertStringContainsString('Some details', implode(' ', $parsed['warnings']));
    }

    public function test_damaged_times_are_never_silently_truncated_into_valid_clocks(): void
    {
        foreach (['8:70 AM - 9:30 AM', '08:00-29:00', '13:00 PM - 14:00 PM', '08:00-09:001'] as $time) {
            $parsed = (new TeachingLoadOcrParser)->parse('00123 IT401 LEC 3 4A MWF '.$time.' R-401');
            $this->assertCount(1, $parsed['subjects'], $time);
            $this->assertSame('', $parsed['subjects'][0]['time'], $time);
            $this->assertSame('', $parsed['subjects'][0]['room'], $time);
            $this->assertNotEmpty($parsed['warnings']);
        }
    }

    public function test_unknown_rows_missing_identity_and_conflicting_values_warn_without_guessing(): void
    {
        $parsed = (new TeachingLoadOcrParser)->parse("Faculty name: Jordan Example\nFaculty name: Other Example\n00123 ??? ???\n00124 IT402\nunreadable line");
        $this->assertSame('Jordan Example', $parsed['fields']['faculty_name']);
        $this->assertSame('', $parsed['fields']['faculty_id']);
        $this->assertCount(1, $parsed['subjects']);
        $this->assertSame('', $parsed['subjects'][0]['section']);
        $this->assertStringContainsString('Conflicting values', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('possible subject row', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('Some document lines', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('Faculty name or faculty ID', implode(' ', $parsed['warnings']));
    }

    public function test_chained_or_multiple_clock_ranges_preserve_the_class_without_selecting_a_partial_schedule(): void
    {
        foreach (['08:00-09:00-10:00', '08:00-09:00 / 10:00-11:00', '8 AM-9 AM and 10 AM-11 AM', '08:00-09:00-29:99'] as $time) {
            $parsed = (new TeachingLoadOcrParser)->parse('00123 IT401 LEC 3 4A MWF '.$time.' R-401');
            $this->assertCount(1, $parsed['subjects'], $time);
            $this->assertSame(['edp_code' => '00123', 'subject_code' => 'IT401', 'type' => 'LEC', 'units' => '3', 'section' => '4A', 'days' => 'MWF', 'time' => '', 'room' => ''], $parsed['subjects'][0], $time);
            $this->assertStringContainsString('more than one range or an extra clock', implode(' ', $parsed['warnings']), $time);
        }
    }

    public function test_row_cap_and_oversized_fields_warn_without_losing_original_values(): void
    {
        $name = str_repeat('x', 151);
        $parsed = (new TeachingLoadOcrParser)->parse('Faculty name: '.$name."\n".str_repeat("00123 IT401 LEC 3 4A MWF 08:00-09:00 R-401\n", 41));
        $this->assertCount(40, $parsed['subjects']);
        $this->assertSame($name, $parsed['fields']['faculty_name']);
        $this->assertStringContainsString('first 40', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('unusually long', implode(' ', $parsed['warnings']));
    }

    public function test_unknown_pipe_columns_and_missing_row_boundaries_are_not_guessed(): void
    {
        $parsed = (new TeachingLoadOcrParser)->parse("EDP CODE | SUBJECT | HOURS | SECTION | DAYS | TIME | ROOM\n00123 | IT401 | 3 | 4A | MWF | 08:00-09:00 | R-401\n00124 IT402 3 4A 8AM");
        $this->assertSame([], $parsed['subjects']);
        $this->assertNotEmpty($parsed['warnings']);
    }

    public function test_ocr_digit_leading_codes_keep_all_identifiable_rows_and_warn_without_correction(): void
    {
        $parsed = (new TeachingLoadOcrParser)->parse("EDP CODE SUBJECT TYPE UNITS SECTION DAYS TIME ROOM\nEDP-401-A 1T401 LEC 3 4A MWF 08:00-09:00 R-401\nEDP-402-B 1T402 LAB 1 4B TTH 09:00-10:30 LAB-2\nEDP-403-C GE403 LEC 3 4C FRI 13:00-14:00 R-303");
        $this->assertCount(3, $parsed['subjects']);
        $this->assertSame(['1T401', '1T402', 'GE403'], array_column($parsed['subjects'], 'subject_code'));
        $this->assertSame('MWF', $parsed['subjects'][0]['days']);
        $this->assertSame('09:00-10:30', $parsed['subjects'][1]['time']);
        $this->assertSame('LAB-2', $parsed['subjects'][1]['room']);
        $this->assertStringContainsString('subject code for EDP-401-A', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('subject code for EDP-402-B', implode(' ', $parsed['warnings']));
        $this->assertStringNotContainsString('subject code for EDP-403-C', implode(' ', $parsed['warnings']));
    }
}
