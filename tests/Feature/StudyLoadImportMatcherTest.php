<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, ClassOffering, FacultyAssignment, StudyLoad, Subject, User};
use App\Services\{AcademicEnrollmentService, StudyLoadImportMatcher};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudyLoadImportMatcherTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $faculty;
    private AcademicTerm $term;
    private ClassOffering $offering;
    private StudyLoadImportMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-21 00:00:00', 'UTC'));
        $this->student = User::create(['name' => 'Sample, Alex B.', 'email' => 'matcher-student@example.test',
            'institutional_id' => '00123456', 'password' => 'password123', 'role' => 'student', 'account_status' => 'active']);
        $this->faculty = User::create(['name' => 'Avery Sample', 'email' => 'matcher-faculty@example.test',
            'institutional_id' => 'FAC-MATCHER', 'password' => 'password123', 'role' => 'faculty', 'account_status' => 'active']);
        $this->term = AcademicTerm::create(['term_name' => 'Fictional current term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->offering = $this->offering('00123');
        $this->matcher = app(StudyLoadImportMatcher::class);
    }

    private function offering(string $edp, ?AcademicTerm $term = null): ClassOffering
    {
        $subject = Subject::firstOrCreate(['subject_code' => 'IT-ELEC 3'], ['subject_title' => 'Fictional elective', 'units' => 3, 'is_active' => true]);
        $offering = ClassOffering::create(['academic_term_id' => ($term ?? $this->term)->id, 'subject_id' => $subject->id,
            'edp_code' => $edp, 'status' => 'active', 'day_of_week' => 'Monday', 'start_time' => '13:30:00',
            'end_time' => '14:30:00', 'schedule_revision' => 1, 'delivery_mode' => 'Face-to-face']);
        $this->blocks($offering, [['Monday', '13:30:00', '14:30:00'], ['Wednesday', '13:30:00', '14:30:00'], ['Friday', '13:30:00', '14:30:00']]);
        $offering->facultyAssignments()->create(['faculty_user_id' => $this->faculty->id, 'assignment_type' => 'instructor', 'is_active' => true]);
        return $offering;
    }

    private function blocks(ClassOffering $offering, array $blocks): void
    {
        $offering->meetings()->delete();
        foreach ($blocks as $index => [$day, $start, $end]) {
            $offering->meetings()->create(['position' => $index + 1, 'day_of_week' => $day, 'start_time' => $start,
                'end_time' => $end, 'room_or_link' => 'Fictional room', 'delivery_mode' => 'Face-to-face']);
        }
    }

    private function input(array $fieldChanges = [], array $rowChanges = []): array
    {
        return ['fields' => array_replace(['student_name' => 'Sample, Alex B.', 'student_id' => '00123456', 'program' => 'BSIT',
            'year_level' => '4', 'section' => 'Non-blocked', 'semester' => '1st Semester', 'school_year' => '2026 - 2027',
            'enrollment_status' => 'OFFICIALLY ENROLLED'], $fieldChanges), 'subjects' => [array_replace([
                'edp_code' => '00123', 'subject_code' => 'IT-ELEC 3', 'type' => '', 'units' => '2', 'days' => 'MWF',
                'time' => '1:30 PM - 2:30 PM', 'room' => 'Fictional room',
            ], $rowChanges)], 'truncated' => false, 'is_sample' => false];
    }

    private function context(): array
    {
        $student = $this->student->fresh();
        $term = $this->term->fresh();
        return ['student' => $student, 'term' => $term,
            'current_terms' => AcademicTerm::where('is_active', true)->whereDate('start_date', '<=', '2026-09-21')->whereDate('end_date', '>=', '2026-09-21')->get(),
            'identity_candidates' => collect([$student]),
            'enrollment' => StudyLoad::where('student_user_id', $student->id)->where('academic_term_id', $term->id)->with('items')->first(),
            'offerings' => ClassOffering::where('academic_term_id', $term->id)->with(['subject', 'meetings',
                'facultyAssignments' => fn ($query) => $query->where('is_active', true), 'facultyAssignments.faculty'])->get()];
    }

    private function enrollment(): StudyLoad
    {
        return StudyLoad::create(['student_user_id' => $this->student->id, 'academic_term_id' => $this->term->id,
            'program_code' => 'BSIT', 'program_name' => 'Fictional program', 'year_level' => '4', 'section_code' => 'A',
            'enrollment_status' => 'officially_enrolled', 'verified_at' => now(), 'source_reference' => 'Fictional registrar record', 'enrollment_revision' => 1]);
    }

    private function rejectRecheck(array $preview, array $context): void
    {
        try {
            $this->matcher->recheck($preview, $context);
            $this->fail('Changed or incomplete authority must require a fresh review.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('preview_token', $error->errors());
        }
    }

    private function snapshot(): array
    {
        $result = [];
        foreach (['users', 'subjects', 'academic_terms', 'class_offerings', 'class_offering_meetings', 'faculty_assignments', 'study_loads', 'study_load_items', 'audit_logs'] as $table) {
            $result[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $result;
    }

    public function test_exact_leading_zero_identity_and_all_mwf_blocks_match_without_writes(): void
    {
        $before = $this->snapshot();
        $preview = $this->matcher->preview($this->student, $this->input());
        $this->assertTrue($preview['ready']);
        $this->assertSame([], $preview['issues']);
        $this->assertSame([$this->offering->id], $preview['class_offering_ids']);
        $this->assertSame(0, $preview['enrollment_revision']);
        $this->assertSame('add', $preview['rows'][0]['change']);
        $this->assertSame($this->faculty->id, $preview['rows'][0]['instructor']['id']);
        $this->assertCount(3, $preview['rows'][0]['meetings']);
        $this->assertSame('2', $preview['rows'][0]['extracted']['units']);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_name_case_and_unicode_whitespace_normalize_without_reordering_or_repair(): void
    {
        $valid = $this->matcher->preview($this->student, $this->input(['student_name' => " sample,\u{00A0}alex\t b. ", 'student_id' => ' 00123456 ']));
        $this->assertTrue($valid['ready']);
        foreach (['Alex B. Sample', 'Sample Alex B.', 'Sample, Alex D.'] as $name) {
            $this->assertFalse($this->matcher->preview($this->student, $this->input(['student_name' => $name]))['ready']);
        }
    }

    #[DataProvider('invalidIdentity')]
    public function test_inexact_or_legacy_identity_is_never_guessed(string $id): void
    {
        $preview = $this->matcher->preview($this->student, $this->input(['student_id' => $id]));
        $this->assertFalse($preview['ready']);
        $this->assertContains('The student ID does not match the selected account.', $preview['issues']);
    }

    public static function invalidIdentity(): array
    {
        return [['123456'], ['00 123456'], ["00\u{00A0}123456"], ['００１２３４５６'], ['0012345O'], ['STU-00123456']];
    }

    public function test_selected_account_is_not_replaced_by_corrected_identity(): void
    {
        $other = User::create(['name' => 'Other Sample', 'email' => 'matcher-other@example.test', 'institutional_id' => '00123457',
            'password' => 'password123', 'role' => 'student', 'account_status' => 'active']);
        $preview = $this->matcher->preview($other, $this->input());
        $this->assertSame($other->id, $preview['student_id']);
        $this->assertFalse($preview['ready']);
        $this->assertNull($preview['fingerprint']);
    }

    public function test_inactive_deleted_wrong_role_and_legacy_id_accounts_block(): void
    {
        foreach ([['account_status' => 'inactive'], ['account_status' => 'active', 'role' => 'faculty'],
            ['role' => 'student', 'institutional_id' => 'LEGACY-ID'], ['institutional_id' => '00123456', 'deleted_at' => now()]] as $change) {
            $this->student->forceFill($change)->save();
            $this->assertFalse($this->matcher->preview($this->student, $this->input())['ready']);
        }
    }

    public function test_wrong_missing_or_overlapping_current_term_never_uses_latest(): void
    {
        foreach ([['semester' => '2nd Semester'], ['school_year' => '2025-2026'], ['semester' => 'Third Semester'], ['school_year' => '2026-2028']] as $change) {
            $this->assertFalse($this->matcher->preview($this->student, $this->input($change))['ready']);
        }
        $second = $this->term->replicate(); $second->term_name = 'Overlapping fictional term'; $second->save();
        $this->assertFalse($this->matcher->preview($this->student, $this->input())['ready']);
        $second->delete();
        $this->term->update(['is_active' => false]);
        $this->assertFalse($this->matcher->preview($this->student, $this->input())['ready']);
    }

    public function test_term_boundaries_use_the_philippine_date(): void
    {
        $this->term->update(['start_date' => '2026-09-21', 'end_date' => '2026-09-21']);
        $this->travelTo(Carbon::parse('2026-09-20 16:00:00', 'UTC'));
        $this->assertTrue($this->matcher->preview($this->student, $this->input())['ready']);
        $this->travelTo(Carbon::parse('2026-09-21 15:59:59', 'UTC'));
        $this->assertTrue($this->matcher->preview($this->student, $this->input())['ready']);
        $this->travelTo(Carbon::parse('2026-09-21 16:00:00', 'UTC'));
        $this->assertFalse($this->matcher->preview($this->student, $this->input())['ready']);
    }

    public function test_every_duplicate_and_unresolved_row_stays_visible(): void
    {
        $input = $this->input();
        $input['subjects'][] = $input['subjects'][0];
        $input['subjects'][] = array_replace($input['subjects'][0], ['edp_code' => '99999']);
        $preview = $this->matcher->preview($this->student, $input);
        $this->assertFalse($preview['ready']);
        $this->assertSame(['duplicate', 'duplicate', 'missing'], array_column($preview['rows'], 'status'));
        $this->assertSame([0, 1, 2], array_column($preview['rows'], 'index'));
        $this->assertSame([], $preview['class_offering_ids']);
    }

    public function test_missing_edp_never_falls_back_to_subject_or_other_term(): void
    {
        $other = $this->term->replicate(); $other->term_name = 'Historical fictional term'; $other->is_active = false; $other->save();
        $this->offering('99999', $other);
        foreach (['123', '99999', '0012O', '00 123', '００１２３'] as $edp) {
            $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['edp_code' => $edp]))['ready']);
        }
    }

    public function test_edp_ascii_case_is_supported_but_stored_whitespace_is_not_repaired(): void
    {
        $this->offering->update(['edp_code' => 'AbC-001']);
        $this->assertTrue($this->matcher->preview($this->student, $this->input([], ['edp_code' => ' abc-001 ']))['ready']);
        $this->offering->update(['edp_code' => ' ABC-001 ']);
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['edp_code' => 'ABC-001']))['ready']);
    }

    public function test_new_case_equivalent_edp_candidate_invalidates_locked_preview(): void
    {
        $this->offering->update(['edp_code' => 'ABC-001']);
        $preview = $this->matcher->preview($this->student, $this->input([], ['edp_code' => 'ABC-001']));
        $context = $this->context();
        // MariaDB's case-insensitive unique key forbids this row; SQLite can contain it.
        // Supply the same fully-loaded authority snapshot to exercise the common guard.
        $duplicate = clone $context['offerings']->first();
        $duplicate->id = 9001; $duplicate->edp_code = 'abc-001';
        $context['offerings']->push($duplicate);
        $this->rejectRecheck($preview, $context);
    }

    public function test_inactive_offering_subject_and_subject_mismatch_block(): void
    {
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['subject_code' => 'IT-ELEC 8']))['ready']);
        $this->offering->update(['status' => 'inactive']);
        $this->assertFalse($this->matcher->preview($this->student, $this->input())['ready']);
        $this->offering->update(['status' => 'active']);
        $this->offering->subject->update(['is_active' => false]);
        $this->assertFalse($this->matcher->preview($this->student, $this->input())['ready']);
    }

    public function test_instructor_missing_ambiguous_inactive_wrong_role_or_printed_mismatch_blocks(): void
    {
        $assignment = $this->offering->facultyAssignments()->sole();
        $assignment->update(['is_active' => false]);
        $this->assertSame('missing', $this->matcher->preview($this->student, $this->input())['rows'][0]['status']);
        $assignment->update(['is_active' => true]);
        $extra = $assignment->replicate(); $extra->faculty_user_id = $this->student->id; $extra->assignment_type = 'assistant'; $extra->save();
        $this->assertSame('ambiguous', $this->matcher->preview($this->student, $this->input())['rows'][0]['status']);
        $extra->delete();
        foreach ([['account_status' => 'inactive'], ['account_status' => 'active', 'role' => 'admin'], ['role' => 'faculty', 'deleted_at' => now()]] as $change) {
            $this->faculty->forceFill($change)->save();
            $this->assertFalse($this->matcher->preview($this->student, $this->input())['ready']);
        }
        $this->faculty->restore();
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['instructor' => 'Other Sample']))['ready']);
        $this->assertTrue($this->matcher->preview($this->student, $this->input([], ['instructor' => ' avery SAMPLE ']))['ready']);
    }

    #[DataProvider('acceptedSchedules')]
    public function test_bounded_day_aliases_and_explicit_clocks_match(array $blocks, string $days, string $time): void
    {
        $this->blocks($this->offering, $blocks);
        $this->assertTrue($this->matcher->preview($this->student, $this->input([], compact('days', 'time')))['ready']);
    }

    public static function acceptedSchedules(): array
    {
        return [
            [[['Tuesday','09:00:00','10:00:00'],['Thursday','09:00:00','10:00:00']], 'TTh', '9:00 AM – 10:00 AM'],
            [[['Saturday','12:00:00','13:00:00']], 'SAT', '12:00 PM - 1:00 PM'],
            [[['Sunday','00:00:00','01:00:00']], 'Sunday', '12AM - 1AM'],
            [[['Monday','13:30:15','14:30:15']], 'MON', '13:30:15 - 14:30:15'],
            [[['Monday','13:30:00','14:30:00'],['Wednesday','13:30:00','14:30:00'],['Friday','13:30:00','14:30:00']], 'Friday / Monday, Wednesday', '13:30-14:30'],
        ];
    }

    #[DataProvider('rejectedSchedules')]
    public function test_unknown_duplicate_partial_compound_or_implicit_schedule_blocks(string $days, string $time): void
    {
        $preview = $this->matcher->preview($this->student, $this->input([], compact('days', 'time')));
        $this->assertFalse($preview['ready']);
        $this->assertNotSame('matched', $preview['rows'][0]['status']);
    }

    public static function rejectedSchedules(): array
    {
        return [['MW', '1:30 PM - 2:30 PM'], ['Monday', '1:30 PM - 2:30 PM'], ['MWF Friday', '1:30 PM - 2:30 PM'],
            ['MWF XYZ', '1:30 PM - 2:30 PM'], ['Mon-Fri', '1:30 PM - 2:30 PM'], ['S', '1:30 PM - 2:30 PM'],
            ['MWF', '1:30 - 2:30 PM'], ['MWF', '1:30 PM - 2:30'], ['MWF', '13:30-14:30; 16:00-17:00'],
            ['MWF', '23:00-01:00'], ['MWF', '13:30-13:30'], ['MWF', '13:60-14:30'], ['MWF', '24:00-25:00'],
            ['MWF', '1-2'], ['MWF', '13:30:01-14:30:00']];
    }

    public function test_second_same_day_block_missing_or_malformed_authority_never_falls_back_to_projection(): void
    {
        $this->blocks($this->offering, [['Monday','13:30:00','14:30:00'],['Monday','16:00:00','17:00:00']]);
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['days' => 'Monday']))['ready']);
        $this->blocks($this->offering, []);
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['days' => 'Monday']))['ready']);
        $this->blocks($this->offering, [['Monday','13:30:00','13:30:00']]);
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['days' => 'Monday']))['ready']);
    }

    public function test_invalid_authoritative_positions_modes_and_overlaps_block(): void
    {
        $this->blocks($this->offering, [['Monday','13:30:00','14:30:00']]);
        $meeting = $this->offering->meetings()->sole();
        $meeting->update(['position' => 2]);
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['days' => 'Monday']))['ready']);
        $meeting->update(['position' => 1, 'delivery_mode' => 'Unknown']);
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['days' => 'Monday']))['ready']);
        $meeting->update(['delivery_mode' => 'Face-to-face']);
        $this->offering->meetings()->create(['position' => 2, 'day_of_week' => 'Monday', 'start_time' => '14:00:00',
            'end_time' => '15:00:00', 'room_or_link' => 'Other room', 'delivery_mode' => 'Face-to-face']);
        $this->assertFalse($this->matcher->preview($this->student, $this->input([], ['days' => 'Monday']))['ready']);
    }

    public function test_distinct_lecture_and_lab_edps_preserve_units_and_type_for_review_only(): void
    {
        $lab = $this->offering('00124');
        $this->blocks($lab, [['Saturday', '09:00:00', '12:00:00']]);
        $input = $this->input();
        $input['subjects'][] = array_replace($input['subjects'][0], ['edp_code' => '00124', 'days' => 'SAT', 'time' => '9AM - 12PM', 'type' => 'L', 'units' => '1']);
        $preview = $this->matcher->preview($this->student, $input);
        $this->assertTrue($preview['ready']);
        $this->assertSame([$this->offering->id, $lab->id], $preview['class_offering_ids']);
        $this->assertSame(['2', '1'], array_column(array_column($preview['rows'], 'extracted'), 'units'));
        $this->assertSame(3.0, (float) $this->offering->subject->units);
    }

    public function test_omissions_are_preserved_and_dropped_rows_require_explicit_restore(): void
    {
        $load = $this->enrollment();
        $omitted = $this->offering('00124');
        $load->items()->create(['class_offering_id' => $omitted->id, 'enrollment_status' => 'enrolled']);
        $item = $load->items()->create(['class_offering_id' => $this->offering->id, 'enrollment_status' => 'dropped']);
        $before = $this->snapshot();
        $preview = $this->matcher->preview($this->student, $this->input());
        $this->assertTrue($preview['ready']);
        $this->assertSame(1, $preview['enrollment_revision']);
        $this->assertSame('restore', $preview['rows'][0]['change']);
        $this->assertSame([$this->offering->id], $preview['restore_required_ids']);
        $this->assertSame([$omitted->id], $preview['preserved_omission_ids']);
        $this->assertSame($before, $this->snapshot());
        $item->update(['enrollment_status' => 'enrolled']);
        $this->assertSame('already_enrolled', $this->matcher->preview($this->student, $this->input())['rows'][0]['change']);
    }

    public function test_unverified_active_omissions_cannot_be_promoted_by_a_partial_page(): void
    {
        $load = $this->enrollment(); $load->update(['verified_at' => null]);
        $omitted = $this->offering('00124');
        $load->items()->create(['class_offering_id' => $omitted->id, 'enrollment_status' => 'enrolled']);
        $preview = $this->matcher->preview($this->student, $this->input());
        $this->assertFalse($preview['ready']);
        $this->assertContains('Review every active class before verifying this enrollment.', $preview['issues']);
        $this->assertSame([$omitted->id], $preview['preserved_omission_ids']);
        $input = $this->input(); $input['subjects'][] = array_replace($input['subjects'][0], ['edp_code' => '00124']);
        $this->assertTrue($this->matcher->preview($this->student, $input)['ready']);
        $this->assertNull($load->fresh()->verified_at);
    }

    public function test_final_union_is_bounded_and_omitted_rows_are_not_silently_dropped(): void
    {
        $load = $this->enrollment();
        for ($i = 0; $i < 40; $i++) {
            $offering = $this->offering((string) (20000 + $i));
            $load->items()->create(['class_offering_id' => $offering->id, 'enrollment_status' => 'enrolled']);
        }
        $preview = $this->matcher->preview($this->student, $this->input());
        $this->assertFalse($preview['ready']);
        $this->assertCount(40, $preview['preserved_omission_ids']);
        $this->assertContains('An enrollment can contain at most 40 active classes.', $preview['issues']);
        $this->assertSame(40, $load->items()->where('enrollment_status', 'enrolled')->count());
    }

    public function test_sample_truncated_and_authority_injection_cannot_produce_ready_preview(): void
    {
        foreach (['is_sample', 'truncated'] as $flag) {
            $input = $this->input(); $input[$flag] = true;
            $this->assertFalse($this->matcher->preview($this->student, $input)['ready']);
        }
        foreach (['verified', 'student_user_id', 'raw_text'] as $key) {
            try { $this->matcher->preview($this->student, $this->input() + [$key => 'forged']); $this->fail('Unsupported authority must be rejected.'); }
            catch (ValidationException $error) { $this->assertArrayHasKey('document', $error->errors()); }
        }
        $input = $this->input(); $input['subjects'][0]['offering_id'] = $this->offering->id;
        $this->expectException(ValidationException::class);
        $this->matcher->preview($this->student, $input);
    }

    public function test_row_and_string_bounds_reject_instead_of_truncating(): void
    {
        foreach ([[], array_fill(0, 41, $this->input()['subjects'][0])] as $subjects) {
            $input = $this->input(); $input['subjects'] = $subjects;
            try { $this->matcher->preview($this->student, $input); $this->fail('Invalid row count must be rejected.'); }
            catch (ValidationException $error) { $this->assertArrayHasKey('subjects', $error->errors()); }
        }
        $this->expectException(ValidationException::class);
        $this->matcher->preview($this->student, $this->input([], ['time' => str_repeat('x', 101)]));
    }

    public function test_recheck_is_query_free_and_missing_context_or_relations_fail_closed(): void
    {
        $preview = $this->matcher->preview($this->student, $this->input());
        $context = $this->context();
        DB::enableQueryLog(); DB::flushQueryLog();
        $this->assertSame($preview['fingerprint'], $this->matcher->recheck($preview, $context)['fingerprint']);
        $this->assertSame([], DB::getQueryLog());
        foreach (['identity_candidates', 'current_terms', 'offerings', 'enrollment'] as $key) {
            $incomplete = $context; unset($incomplete[$key]);
            $this->rejectRecheck($preview, $incomplete);
        }
        $context['offerings']->first()->unsetRelation('meetings');
        $this->rejectRecheck($preview, $context);
        $this->assertSame([], DB::getQueryLog()); DB::disableQueryLog();
    }

    public function test_missing_existing_items_or_nested_faculty_relation_never_lazy_loads(): void
    {
        $this->enrollment();
        $preview = $this->matcher->preview($this->student, $this->input());
        $context = $this->context();
        $withoutItems = $context; $withoutItems['enrollment'] = clone $context['enrollment'];
        $withoutItems['enrollment']->unsetRelation('items');
        $withoutFaculty = $context;
        $withoutFaculty['offerings']->first()->getRelation('facultyAssignments')->first()->unsetRelation('faculty');
        DB::enableQueryLog(); DB::flushQueryLog();
        $this->rejectRecheck($preview, $withoutItems);
        $this->rejectRecheck($preview, $withoutFaculty);
        $this->assertSame([], DB::getQueryLog()); DB::disableQueryLog();
    }

    public function test_changed_account_term_subject_meeting_room_instructor_or_revision_invalidates_preview(): void
    {
        $changes = [
            fn () => $this->student->update(['name' => 'Renamed Sample']),
            fn () => $this->term->update(['end_date' => '2026-12-30']),
            fn () => $this->offering->subject->update(['subject_title' => 'Updated elective title']),
            fn () => $this->offering->meetings()->first()->update(['room_or_link' => 'Changed room']),
            fn () => $this->offering->meetings()->first()->update(['delivery_mode' => 'Online']),
            fn () => $this->faculty->update(['name' => 'Renamed faculty']),
            fn () => $this->offering->increment('schedule_revision'),
        ];
        foreach ($changes as $change) {
            $input = $this->input(['student_name' => $this->student->fresh()->name]);
            $preview = $this->matcher->preview($this->student, $input);
            $this->assertTrue($preview['ready']);
            $change();
            $this->rejectRecheck($preview, $this->context());
        }
    }

    public function test_enrollment_creation_revision_or_item_changes_invalidate_preview(): void
    {
        $preview = $this->matcher->preview($this->student, $this->input());
        $load = $this->enrollment();
        $this->rejectRecheck($preview, $this->context());
        $preview = $this->matcher->preview($this->student, $this->input());
        $item = $load->items()->create(['class_offering_id' => $this->offering->id, 'enrollment_status' => 'enrolled']);
        $this->rejectRecheck($preview, $this->context());
        $preview = $this->matcher->preview($this->student, $this->input());
        $item->update(['enrollment_status' => 'dropped']);
        $this->rejectRecheck($preview, $this->context());
        $preview = $this->matcher->preview($this->student, $this->input());
        $load->increment('enrollment_revision');
        $this->rejectRecheck($preview, $this->context());
    }

    public function test_new_current_term_or_instructor_ambiguity_invalidates_preview(): void
    {
        $preview = $this->matcher->preview($this->student, $this->input());
        $other = $this->term->replicate(); $other->term_name = 'Another current term'; $other->save();
        $this->rejectRecheck($preview, $this->context()); $other->delete();
        $assignment = $this->offering->facultyAssignments()->sole()->replicate(); $assignment->faculty_user_id = $this->student->id; $assignment->assignment_type = 'assistant'; $assignment->save();
        $this->rejectRecheck($preview, $this->context());
    }

    public function test_changed_input_or_selected_student_cannot_reuse_a_preview_fingerprint(): void
    {
        $preview = $this->matcher->preview($this->student, $this->input());
        $changed = $preview; $changed['input']['subjects'][0]['units'] = '99';
        $this->rejectRecheck($changed, $this->context());
        $changed = $preview; $changed['student_id'] = $this->faculty->id;
        $this->rejectRecheck($changed, $this->context());
    }

    public function test_authoritative_enrollment_callback_matches_absent_then_existing_records(): void
    {
        $admin = User::create(['name' => 'Registrar Sample', 'email' => 'matcher-admin@example.test', 'institutional_id' => 'ADM-MATCHER',
            'password' => 'password123', 'role' => 'admin', 'account_status' => 'active']);
        $preview = $this->matcher->preview($this->student, $this->input());
        $payload = ['student_user_id' => $this->student->id, 'academic_term_id' => $this->term->id, 'enrollment_revision' => 0,
            'program_code' => 'BSIT', 'program_name' => 'Fictional program', 'year_level' => '4', 'section_code' => 'A',
            'source_reference' => 'Fictional registrar test source', 'verified' => true, 'class_offering_ids' => [$this->offering->id]];
        $service = app(AcademicEnrollmentService::class);
        $load = $service->save(new StudyLoad, $payload, $admin, true, function ($context) use ($preview) {
            $this->assertNull($context['enrollment']);
            $this->assertTrue($this->matcher->recheck($preview, $context)['ready']);
        });
        $this->assertSame(1, $load->enrollment_revision);
        $this->assertNotNull($load->verified_at);
        $itemId = $load->items()->sole()->id;
        $preview = $this->matcher->preview($this->student, $this->input());
        $payload['enrollment_revision'] = 1;
        $load = $service->save($load, $payload, $admin, true, function ($context) use ($preview) {
            $this->assertTrue($context['enrollment']->exists);
            $this->assertTrue($this->matcher->recheck($preview, $context)['ready']);
        });
        $this->assertSame(2, $load->enrollment_revision);
        $this->assertSame($itemId, $load->items()->sole()->id);
        $this->assertDatabaseCount('audit_logs', 2);
    }
}
