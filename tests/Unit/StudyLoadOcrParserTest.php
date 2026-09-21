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

    public function test_portal_layout_extracts_identity_term_and_five_distinct_subject_rows(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse(file_get_contents(__DIR__.'/../Fixtures/study-load-portal-sample.txt'));

        $this->assertSame([
            'student_name' => 'SAMPLE, ALEX Q.', 'student_id' => '20000099', 'program' => 'BSIT',
            'year_level' => '4', 'section' => 'Non-blocked', 'semester' => '1st Semester',
            'school_year' => '2026-2027', 'enrollment_status' => 'OFFICIALLY ENROLLED',
        ], $parsed['fields']);
        $this->assertSame([
            ['edp_code' => '08020', 'subject_code' => 'IT-CPSTONE40', 'type' => '', 'units' => '3', 'days' => 'MWF', 'time' => '6:31 PM - 7:31 PM', 'room' => '208'],
            ['edp_code' => '08036', 'subject_code' => 'IT-ELEC 3', 'type' => '', 'units' => '2', 'days' => 'SAT', 'time' => '4:30 PM - 6:31 PM', 'room' => 'ELEM COMP LAB'],
            ['edp_code' => '08028', 'subject_code' => 'IT-ELEC 3', 'type' => 'L', 'units' => '1', 'days' => 'SAT', 'time' => '1:30 PM - 4:30 PM', 'room' => 'ELEM COMP LAB'],
            ['edp_code' => '08012', 'subject_code' => 'IT-FREE EL 4', 'type' => '', 'units' => '3', 'days' => 'MWF', 'time' => '2:30 PM - 3:30 PM', 'room' => 'A31'],
            ['edp_code' => '08004', 'subject_code' => 'LIT 11', 'type' => '', 'units' => '3', 'days' => 'MWF', 'time' => '1:30 PM - 2:30 PM', 'room' => 'A2-306'],
        ], $parsed['subjects']);
        $this->assertSame([], $parsed['warnings']);
    }

    public function test_collapsed_subject_codes_and_uncertain_days_remain_as_read_for_review(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse("08036 IT-ELEC3 2 SAT 4:30 PM - 6:31 PM ELEM COMP LAB\n08012 IT-FREEEL4 3 MWEF 2:30 PM - 3:30 PM A31\n08004 LT11 3 MWF 1:30 PM - 2:30 PM A2-306");

        $this->assertSame(['IT-ELEC3', 'IT-FREEEL4', 'LT11'], array_column($parsed['subjects'], 'subject_code'));
        $this->assertSame(['2', '3', '3'], array_column($parsed['subjects'], 'units'));
        $this->assertSame('MWEF', $parsed['subjects'][1]['days']);
        $this->assertStringContainsString('days for 08012 were not recognized', implode(' ', $parsed['warnings']));
    }

    public function test_pipe_columns_and_multiple_spaces_preserve_blank_and_lab_types(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse("Name | SAMPLE, JORDAN A. (00000123)\nCourse | BSCS\nYear Level    2\nSection | B\nEDP Code | Subject | Type | Units | Days | Time | Room | Course | Status\n00123 | CS-ELECT 2 | | 2.5 | Monday Wednesday | 8:00 AM - 9:30 AM | Room 301 | BSCS | ENROLLED\n00124 | CS-ELECT 2 | L | 1 | TTH | 10:00-11:00 | Computer Lab 2 | BSCS |");

        $this->assertSame('00000123', $parsed['fields']['student_id']);
        $this->assertSame('SAMPLE, JORDAN A.', $parsed['fields']['student_name']);
        $this->assertSame('BSCS', $parsed['fields']['program']);
        $this->assertSame('2', $parsed['fields']['year_level']);
        $this->assertSame('B', $parsed['fields']['section']);
        $this->assertCount(2, $parsed['subjects']);
        $this->assertSame('', $parsed['subjects'][0]['type']);
        $this->assertSame('2.5', $parsed['subjects'][0]['units']);
        $this->assertSame('L', $parsed['subjects'][1]['type']);
        $this->assertSame(['Room 301', 'Computer Lab 2'], array_column($parsed['subjects'], 'room'));
        $this->assertSame([], $parsed['warnings']);
    }

    public function test_room_suffix_is_only_separated_with_matching_program_and_course_header(): void
    {
        $row = '00123 CS-ELECT 2 3 MWF 08:00-09:00 Lab BSCS';
        $withoutHeader = (new StudyLoadOcrParser)->parse("Course BSCS\n".$row);
        $mismatchedProgram = (new StudyLoadOcrParser)->parse("Course BSIT\nEDP Code Subject Type Units Days Time Room Course Status\n".$row);

        $this->assertSame('Lab BSCS', $withoutHeader['subjects'][0]['room']);
        $this->assertSame('Lab BSCS', $mismatchedProgram['subjects'][0]['room']);
        $this->assertStringContainsString('room and course columns for 00123 could not be separated', implode(' ', $mismatchedProgram['warnings']));
    }

    public function test_incomplete_and_ambiguous_rows_are_flagged_without_guessing_missing_values(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse("08036 IT-ELEC3 2 SAT 430PM - 6:31\n08012 IT-FREE EL 4 3\n08004 ??? 3 MWF 08:00-09:00 A2-306");

        $this->assertCount(1, $parsed['subjects']);
        $this->assertSame('IT-ELEC3', $parsed['subjects'][0]['subject_code']);
        $this->assertSame('2', $parsed['subjects'][0]['units']);
        $this->assertSame('SAT', $parsed['subjects'][0]['days']);
        $this->assertSame('', $parsed['subjects'][0]['time']);
        $this->assertSame('', $parsed['subjects'][0]['room']);
        $this->assertStringContainsString('Some details for 08036', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('possible subject row could not be recognized: 08012', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('possible subject row could not be recognized: 08004', implode(' ', $parsed['warnings']));
    }

    public function test_table_headers_and_unlabeled_text_do_not_invent_identity_or_program(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse("EDP Code Subject Type Units Days Time Room Course Status\nAn example name SAMPLE STUDENT\nCollege COLLEGE OF COMPUTING\n20000099\n00123 CS101 3 MWF 08:00-09:00 Lab 1 BSCS");

        $this->assertSame(array_fill_keys(array_keys(StudyLoadOcrParser::FIELD_LIMITS), ''), $parsed['fields']);
        $this->assertSame('Lab 1 BSCS', $parsed['subjects'][0]['room']);
        $this->assertStringContainsString('Student name or student ID', implode(' ', $parsed['warnings']));
        $this->assertStringContainsString('Some document lines', implode(' ', $parsed['warnings']));
    }

    public function test_malformed_clock_tokens_are_not_silently_truncated_into_valid_times(): void
    {
        foreach (['8:00 AM - 9:300 AM', '8:00 AM - 9:30:00 AM', '8:00 AM - 9:30 AM7', '8:00 AM - 9:30PMX', '128:00 AM - 9:30 AM'] as $time) {
            $parsed = (new StudyLoadOcrParser)->parse('00123 CS101 3 MWF '.$time.' Lab');

            $this->assertCount(1, $parsed['subjects'], $time);
            $this->assertSame([
                'edp_code' => '00123', 'subject_code' => 'CS101', 'type' => '',
                'units' => '3', 'days' => 'MWF', 'time' => '', 'room' => '',
            ], $parsed['subjects'][0], $time);
            $this->assertStringContainsString('Some details for 00123', implode(' ', $parsed['warnings']), $time);
        }
    }

    public function test_compact_unrecognized_clock_keeps_the_subject_for_manual_correction(): void
    {
        $parsed = (new StudyLoadOcrParser)->parse("Course BSIT\nEDP Code Subject Type Units Days Time Room Course Status\n08036 IT-ELEC 3 2 SAT 415PM-6:15 PM COMPUTER LAB B BSIT");

        $this->assertSame([[
            'edp_code' => '08036', 'subject_code' => 'IT-ELEC 3', 'type' => '',
            'units' => '2', 'days' => 'SAT', 'time' => '', 'room' => '',
        ]], $parsed['subjects']);
        $this->assertStringContainsString('Some details for 08036', implode(' ', $parsed['warnings']));
    }

    public function test_chained_or_multiple_clock_ranges_preserve_the_subject_without_selecting_a_partial_schedule(): void
    {
        foreach (['08:00-09:00-10:00', '08:00-09:00 / 10:00-11:00', '8 AM-9 AM and 10 AM-11 AM', '08:00-09:00-29:99'] as $time) {
            $parsed = (new StudyLoadOcrParser)->parse('00123 IT401 LEC 3 MWF '.$time.' R-401');
            $this->assertCount(1, $parsed['subjects'], $time);
            $this->assertSame(['edp_code' => '00123', 'subject_code' => 'IT401', 'type' => 'LEC', 'units' => '3', 'days' => 'MWF', 'time' => '', 'room' => ''], $parsed['subjects'][0], $time);
            $this->assertStringContainsString('more than one range or an extra clock', implode(' ', $parsed['warnings']), $time);
        }
    }

    public function test_parenthetical_name_note_is_not_an_id_and_conflicting_ids_require_review(): void
    {
        $note = (new StudyLoadOcrParser)->parse('Name SAMPLE, ALEX (Junior)');
        $conflict = (new StudyLoadOcrParser)->parse("Student ID: 00000555\nName: SAMPLE, ALEX (00000123)");

        $this->assertSame('SAMPLE, ALEX (Junior)', $note['fields']['student_name']);
        $this->assertSame('', $note['fields']['student_id']);
        $this->assertSame('00000555', $conflict['fields']['student_id']);
        $this->assertSame('SAMPLE, ALEX', $conflict['fields']['student_name']);
        $this->assertStringContainsString('Conflicting values were found for student id', implode(' ', $conflict['warnings']));
    }
}
