<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, ClassOffering, FacultyAssignment, Subject, User};
use App\Services\{AcademicOfferingService, TeachingLoadImportMatcher};
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TeachingLoadImportMatcherTest extends TestCase
{
    use RefreshDatabase;
    private User $faculty;
    private AcademicTerm $term;
    private ClassOffering $offering;
    private TeachingLoadImportMatcher $matcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-09-24 00:00:00', 'UTC'));
        $this->faculty = User::create(['name' => 'Sample, Avery B.', 'email' => 'teaching-matcher@example.test',
            'institutional_id' => '000Fac-01', 'department_name' => 'Fictional Computing', 'password' => 'password123', 'role' => 'faculty', 'account_status' => 'active']);
        $this->term = AcademicTerm::create(['term_name' => 'Fictional teaching term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->offering = $this->offering('00123');
        $this->matcher = app(TeachingLoadImportMatcher::class);
    }

    private function offering(string $edp, ?array $blocks = null): ClassOffering
    {
        $subject = Subject::firstOrCreate(['subject_code' => 'IT-ELEC 3'], ['subject_title' => 'Fictional elective', 'units' => 3, 'is_active' => true]);
        $offering = ClassOffering::create(['academic_term_id' => $this->term->id, 'subject_id' => $subject->id,
            'edp_code' => $edp, 'section_code' => '4A', 'status' => 'active', 'day_of_week' => 'Monday', 'start_time' => '13:30:00',
            'end_time' => '14:30:00', 'schedule_revision' => 1, 'delivery_mode' => 'Face-to-face']);
        $this->blocks($offering, $blocks ?? [['Monday', '13:30:00', '14:30:00', 'Room A'], ['Wednesday', '13:30:00', '14:30:00', 'Room A'], ['Friday', '13:30:00', '14:30:00', 'Room A']]);
        return $offering;
    }

    private function blocks(ClassOffering $offering, array $blocks): void
    {
        $offering->meetings()->delete();
        foreach ($blocks as $index => [$day, $start, $end, $room]) $offering->meetings()->create(['position' => $index + 1, 'day_of_week' => $day,
            'start_time' => $start, 'end_time' => $end, 'room_or_link' => $room, 'delivery_mode' => 'Face-to-face']);
    }

    private function input(array $fieldChanges = [], array $rowChanges = []): array
    {
        return ['fields' => array_replace(['faculty_name' => 'Sample, Avery B.', 'faculty_id' => '000Fac-01', 'department' => 'Fictional Computing',
            'semester' => '1st Semester', 'school_year' => '2026 - 2027'], $fieldChanges), 'subjects' => [array_replace([
                'edp_code' => '00123', 'subject_code' => 'IT-ELEC 3', 'type' => 'LEC', 'units' => '3', 'section' => '4A', 'days' => 'MWF',
                'time' => '1:30 PM - 2:30 PM', 'room' => 'Room A'], $rowChanges)], 'truncated' => false, 'is_sample' => false];
    }

    private function context(?array $ids = null): array
    {
        $profile = DB::table('staff_profiles')->where('user_id', $this->faculty->id)->first();
        $offerings = ClassOffering::whereKey($ids ?? [$this->offering->id])->with(['subject', 'meetings', 'facultyAssignments.faculty'])->orderBy('id')->get();
        return ['faculty' => $this->faculty->fresh(), 'faculty_profile' => $profile ? (array) $profile : null, 'term' => $this->term->fresh(),
            'current_terms' => AcademicTerm::where('is_active', true)->whereDate('start_date', '<=', '2026-09-24')->whereDate('end_date', '>=', '2026-09-24')->get(),
            'offerings' => $offerings, 'omitted_active_offering_ids' => FacultyAssignment::where('faculty_user_id', $this->faculty->id)->where('is_active', true)
                ->whereNotIn('class_offering_id', $offerings->modelKeys())->whereHas('classOffering', fn ($q) => $q->where('academic_term_id', $this->term->id))
                ->orderBy('class_offering_id')->pluck('class_offering_id')->map(fn ($id) => (int) $id)->all()];
    }

    private function assign(ClassOffering $offering, bool $active = true, ?User $faculty = null): FacultyAssignment
    {
        return FacultyAssignment::create(['class_offering_id' => $offering->id, 'faculty_user_id' => ($faculty ?? $this->faculty)->id, 'assignment_type' => 'instructor', 'is_active' => $active]);
    }

    private function rejectRecheck(array $preview, array $context): void
    {
        try { $this->matcher->recheck($preview, $context); $this->fail('Expected stale authority.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('preview_token', $error->errors()); }
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['users', 'staff_profiles', 'academic_terms', 'subjects', 'class_offerings', 'class_offering_meetings', 'faculty_assignments', 'audit_logs'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    public function test_exact_alphanumeric_identity_and_complete_mwf_schedule_match_without_writes(): void
    {
        $before = $this->snapshot(); $preview = $this->matcher->preview($this->faculty, $this->input());
        $this->assertTrue($preview['ready']); $this->assertSame([], $preview['issues']);
        $this->assertSame([['offering_id' => $this->offering->id, 'schedule_revision' => 1]], $preview['reviewed_offerings']);
        $this->assertSame('add', $preview['groups'][0]['change']); $this->assertSame([0], $preview['groups'][0]['source_row_indices']);
        $this->assertCount(3, $preview['groups'][0]['meetings']); $this->assertSame(1, $preview['source_row_count']);
        $this->assertSame('3', $preview['rows'][0]['extracted']['units']); $this->assertSame($before, $this->snapshot());
        $this->assertSame($preview['fingerprint'], $this->matcher->recheck($preview, $this->context())['fingerprint']);
    }

    public function test_name_unicode_whitespace_case_and_outer_id_trim_are_bounded(): void
    {
        $this->assertTrue($this->matcher->preview($this->faculty, $this->input(['faculty_name' => " sample,\u{00A0}avery\t b. ", 'faculty_id' => ' 000Fac-01 ']))['ready']);
        foreach (['Avery B. Sample', 'Sample Avery B.', 'Sample, Avery C.'] as $name) $this->assertFalse($this->matcher->preview($this->faculty, $this->input(['faculty_name' => $name]))['ready']);
        foreach (['000FAC-01', '000Fac-O1', 'Fac-01', '000 Fac-01', '０００Fac-01'] as $id) $this->assertFalse($this->matcher->preview($this->faculty, $this->input(['faculty_id' => $id]))['ready']);
    }

    public function test_selected_account_is_not_switched_and_current_role_status_deletion_are_authoritative(): void
    {
        $other = $this->faculty->replicate(); $other->email = 'other-teaching@example.test'; $other->institutional_id = '000Fac-02'; $other->save();
        $preview = $this->matcher->preview($other, $this->input()); $this->assertFalse($preview['ready']); $this->assertSame($other->id, $preview['faculty_id']);
        foreach ([['role' => 'student'], ['role' => 'faculty', 'account_status' => 'inactive'], ['account_status' => 'active', 'deleted_at' => now()]] as $change) {
            $this->faculty->forceFill($change)->save(); $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
        }
    }

    public function test_profile_identifier_and_configured_department_disagreements_block(): void
    {
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input(['department' => 'Other department']))['ready']);
        DB::table('staff_profiles')->insert(['user_id' => $this->faculty->id, 'employee_number' => '000Fac-02', 'department_name' => 'Fictional Computing', 'created_at' => now(), 'updated_at' => now()]);
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
        DB::table('staff_profiles')->where('user_id', $this->faculty->id)->update(['employee_number' => '000Fac-01']);
        $preview = $this->matcher->preview($this->faculty, $this->input()); $this->assertTrue($preview['ready']);
        $this->assertSame($preview['fingerprint'], $this->matcher->recheck($preview, $this->context())['fingerprint']);
        DB::table('staff_profiles')->where('user_id', $this->faculty->id)->update(['department_name' => 'Different department']);
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
    }

    public function test_unique_current_term_semester_year_and_philippine_boundary_are_required(): void
    {
        foreach ([['semester' => 'Third Semester'], ['semester' => '2nd Semester'], ['school_year' => '2026-2028'], ['school_year' => '2025-2026']] as $change) {
            $this->assertFalse($this->matcher->preview($this->faculty, $this->input($change))['ready']);
        }
        $other = $this->term->replicate(); $other->term_name = 'Ambiguous current term'; $other->save();
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']); $other->delete();
        $this->term->update(['start_date' => '2026-09-24', 'end_date' => '2026-09-24']);
        $this->travelTo(Carbon::parse('2026-09-23 16:00:00', 'UTC')); $this->assertTrue($this->matcher->preview($this->faculty, $this->input())['ready']);
        $this->travelTo(Carbon::parse('2026-09-24 15:59:59', 'UTC')); $this->assertTrue($this->matcher->preview($this->faculty, $this->input())['ready']);
        $this->travelTo(Carbon::parse('2026-09-24 16:00:00', 'UTC')); $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
    }

    public function test_repeated_edp_rows_group_all_distinct_meetings_and_keep_row_identity(): void
    {
        $this->blocks($this->offering, [['Monday', '09:00:00', '10:00:00', 'Lecture Room'], ['Thursday', '14:00:00', '16:00:00', 'Lab A']]);
        $input = $this->input([], ['days' => 'MON', 'time' => '9 AM - 10 AM', 'room' => 'Lecture Room']);
        $input['subjects'][] = array_replace($input['subjects'][0], ['days' => 'Thursday', 'time' => '14:00 - 16:00', 'room' => 'Lab A', 'type' => 'L', 'units' => '3']);
        $preview = $this->matcher->preview($this->faculty, $input);
        $this->assertTrue($preview['ready']); $this->assertCount(1, $preview['groups']); $this->assertCount(2, $preview['rows']);
        $this->assertSame([0, 1], $preview['groups'][0]['source_row_indices']); $this->assertSame([0, 0], array_column($preview['rows'], 'group_index'));
        $this->assertSame([$this->offering->id], $preview['class_offering_ids']); $this->assertSame(['3', '3'], array_column(array_column($preview['rows'], 'extracted'), 'units'));
    }

    public function test_every_invalid_row_is_retained_and_no_good_first_row_hides_missing_or_blank_rows(): void
    {
        $input = $this->input(); $input['subjects'][] = array_replace($input['subjects'][0], ['edp_code' => '99999']);
        $input['subjects'][] = array_fill_keys(array_keys($input['subjects'][0]), '');
        $preview = $this->matcher->preview($this->faculty, $input);
        $this->assertFalse($preview['ready']); $this->assertSame(3, $preview['source_row_count']);
        $this->assertSame([0, 1, 2], array_column($preview['rows'], 'index')); $this->assertSame(['matched', 'missing', 'unsupported'], array_column($preview['rows'], 'status'));
        $this->assertNull($preview['fingerprint']);
    }

    public function test_units_compare_per_row_without_summing_and_type_has_no_invented_catalog_authority(): void
    {
        foreach (['', 'rn', '-3', '3 credits'] as $units) {
            $this->assertFalse($this->matcher->preview($this->faculty, $this->input([], ['units' => $units]))['ready']);
        }
        $preview = $this->matcher->preview($this->faculty, $this->input([], ['units' => '3.00', 'type' => 'LAB']));
        $this->assertTrue($preview['ready']); $this->assertSame('institutional_source', $preview['groups'][0]['type_review']);
        $this->assertSame('institutional_source', $preview['groups'][0]['units_review']);
        $this->assertSame('LAB', $preview['rows'][0]['extracted']['type']);
        $this->assertSame('Face-to-face', $preview['groups'][0]['meetings'][0]['delivery_mode']);
        $component = $this->matcher->preview($this->faculty, $this->input([], ['units' => '2']));
        $this->assertTrue($component['ready']); $this->assertTrue($component['groups'][0]['unit_catalog_difference']);
        $this->assertSame('2', $component['groups'][0]['source_units']);
        $this->blocks($this->offering, [['Monday', '09:00:00', '10:00:00', 'Room A'], ['Tuesday', '09:00:00', '10:00:00', 'Room A']]);
        $input = $this->input([], ['days' => 'M', 'time' => '9 AM-10 AM', 'units' => '2']);
        $input['subjects'][] = array_replace($input['subjects'][0], ['days' => 'T', 'units' => '1']);
        $this->assertFalse($this->matcher->preview($this->faculty, $input)['ready']);
        $input['subjects'][0]['units'] = $input['subjects'][1]['units'] = '3';
        $this->assertTrue($this->matcher->preview($this->faculty, $input)['ready']);
    }

    public function test_separate_lecture_and_lab_edps_can_have_component_units_under_one_subject(): void
    {
        $lab = $this->offering('00124', [['Tuesday', '09:00:00', '11:00:00', 'Lab A']]);
        $input = $this->input([], ['units' => '2', 'type' => 'LEC']);
        $input['subjects'][] = array_replace($input['subjects'][0], ['edp_code' => '00124', 'days' => 'Tuesday', 'time' => '9 AM-11 AM', 'room' => 'Lab A', 'units' => '1', 'type' => 'L']);
        $preview = $this->matcher->preview($this->faculty, $input);
        $this->assertTrue($preview['ready']); $this->assertSame([$this->offering->id, $lab->id], $preview['class_offering_ids']);
        $this->assertSame(['2', '1'], array_column($preview['groups'], 'source_units'));
        $this->assertSame([true, true], array_column($preview['groups'], 'unit_catalog_difference'));
        $this->assertSame(['institutional_source', 'institutional_source'], array_column($preview['groups'], 'units_review'));
    }

    public function test_duplicate_overlapping_missing_extra_or_inconsistent_repeated_rows_block(): void
    {
        $input = $this->input(); $input['subjects'][] = $input['subjects'][0];
        $this->assertFalse($this->matcher->preview($this->faculty, $input)['ready']);
        foreach ([['days' => 'Monday'], ['days' => 'MWF SAT'], ['room' => 'Room B'], ['section' => '4B'], ['subject_code' => 'IT-ELEC 8']] as $change) {
            $this->assertFalse($this->matcher->preview($this->faculty, $this->input([], $change))['ready']);
        }
        $this->blocks($this->offering, [['Monday', '09:00:00', '10:00:00', 'Room A'], ['Tuesday', '09:00:00', '10:00:00', 'Room A']]);
        $input = $this->input([], ['days' => 'M', 'time' => '9 AM - 10 AM']);
        $input['subjects'][] = array_replace($input['subjects'][0], ['days' => 'T', 'section' => '4B']);
        $this->assertFalse($this->matcher->preview($this->faculty, $input)['ready']);
        $input['subjects'][1] = array_replace($input['subjects'][1], ['section' => '4A', 'days' => 'M', 'time' => '9:30 AM - 10:30 AM']);
        $this->assertFalse($this->matcher->preview($this->faculty, $input)['ready']);
    }

    #[DataProvider('invalidSchedules')]
    public function test_ambiguous_chained_or_invalid_source_schedule_is_never_guessed(string $days, string $time): void
    {
        $preview = $this->matcher->preview($this->faculty, $this->input([], ['days' => $days, 'time' => $time]));
        $this->assertFalse($preview['ready']); $this->assertSame('unsupported', $preview['groups'][0]['status']);
    }

    public static function invalidSchedules(): array
    {
        return [['S', '1:30 PM - 2:30 PM'], ['M-F', '1:30 PM - 2:30 PM'], ['MWF Monday', '1:30 PM - 2:30 PM'],
            ['MWF', '1:30-2:30 PM'], ['MWF', '1:30 PM - 2:30 PM - 3:30 PM'], ['MWF', '13:30 PM - 14:30 PM'],
            ['MWF', '23:30-00:30'], ['MWF', '13:60-14:30'], ['MWF', '13:30-13:30'], ['MWF', '13:30-14:30 / 15:30-16:30']];
    }

    public function test_tth_explicit_days_seconds_and_twelve_noon_are_supported(): void
    {
        $this->blocks($this->offering, [['Tuesday', '12:00:30', '13:00:45', 'Room A'], ['Thursday', '12:00:30', '13:00:45', 'Room A']]);
        foreach (['TTh', 'Tuesday & Thursday', 'TUE/THU'] as $days) {
            $this->assertTrue($this->matcher->preview($this->faculty, $this->input([], ['days' => $days, 'time' => '12:00:30 PM to 1:00:45 PM']))['ready']);
        }
        $this->assertTrue($this->matcher->preview($this->faculty, $this->input([], ['days' => 'TTh', 'time' => '12:00:30–13:00:45']))['ready']);
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input([], ['days' => 'TTh', 'time' => '12 PM-1 PM']))['ready']);
    }

    public function test_blank_room_and_section_match_only_blank_authority_and_do_not_infer_mode(): void
    {
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input([], ['room' => '', 'section' => '']))['ready']);
        $this->offering->update(['section_code' => null]); $this->offering->meetings()->update(['room_or_link' => null, 'delivery_mode' => 'Online']);
        $preview = $this->matcher->preview($this->faculty, $this->input([], ['room' => '', 'section' => '']));
        $this->assertTrue($preview['ready']); $this->assertSame('Online', $preview['groups'][0]['meetings'][0]['delivery_mode']);
    }

    public function test_exact_edp_and_subject_rules_do_not_guess_or_repair_catalog_whitespace(): void
    {
        foreach (['123', '0012O', '00 123', '００１２３'] as $edp) $this->assertFalse($this->matcher->preview($this->faculty, $this->input([], ['edp_code' => $edp]))['ready']);
        $this->offering->update(['edp_code' => 'AbC-001']);
        $this->assertTrue($this->matcher->preview($this->faculty, $this->input([], ['edp_code' => ' abc-001 ', 'subject_code' => "it-elec\u{00A0}3"]))['ready']);
        $this->offering->update(['edp_code' => ' ABC-001 ']);
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input([], ['edp_code' => 'ABC-001']))['ready']);
    }

    public function test_add_retain_restore_and_omission_states_preserve_historical_pairs(): void
    {
        $assignment = $this->assign($this->offering, false); $omitted = $this->offering('00999'); $this->assign($omitted);
        $preview = $this->matcher->preview($this->faculty, $this->input());
        $this->assertTrue($preview['ready']); $this->assertSame('restore', $preview['groups'][0]['change']);
        $this->assertSame([$this->offering->id], $preview['restore_required_ids']); $this->assertSame([$omitted->id], $preview['preserved_omission_ids']);
        $assignment->update(['is_active' => true]); $preview = $this->matcher->preview($this->faculty, $this->input());
        $this->assertTrue($preview['ready']); $this->assertSame('retain', $preview['groups'][0]['change']); $this->assertSame([], $preview['restore_required_ids']);
        $this->assertSame($this->faculty->id, $preview['groups'][0]['instructor']['id']);
    }

    public function test_other_multiple_or_wrong_type_current_instructor_is_never_replaced(): void
    {
        $other = $this->faculty->replicate(); $other->email = 'other-instructor@example.test'; $other->institutional_id = 'OTHER-FAC'; $other->save();
        $assignment = $this->assign($this->offering, faculty: $other);
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
        $target = $this->assign($this->offering); $this->assertSame('ambiguous', $this->matcher->preview($this->faculty, $this->input())['groups'][0]['status']);
        $assignment->update(['is_active' => false]); $target->update(['assignment_type' => 'adviser']);
        $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
        $target->update(['assignment_type' => 'instructor']); $this->assertTrue($this->matcher->preview($this->faculty, $this->input())['ready']);
    }

    public function test_incomplete_or_invalid_authoritative_meetings_block(): void
    {
        $original = $this->offering->meetings()->first();
        foreach ([['start_time' => '1:30:00'], ['start_time' => '13:30:00', 'delivery_mode' => 'Unknown'], ['delivery_mode' => 'Face-to-face', 'position' => 8]] as $changes) {
            $original->forceFill($changes)->save(); $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
        }
        $this->offering->meetings()->delete(); $this->assertFalse($this->matcher->preview($this->faculty, $this->input())['ready']);
    }

    public function test_sample_markers_truncation_and_row_limits_fail_closed(): void
    {
        foreach (['is_sample', 'truncated'] as $field) { $input = $this->input(); $input[$field] = true; $this->assertFalse($this->matcher->preview($this->faculty, $input)['ready']); }
        $input = $this->input(['department' => 'SAMPLE DOCUMENT']);
        $preview = $this->matcher->preview($this->faculty, $input); $this->assertTrue($preview['input']['is_sample']); $this->assertFalse($preview['ready']);
        $input = $this->input(); $input['subjects'] = array_fill(0, 41, $input['subjects'][0]);
        try { $this->matcher->preview($this->faculty, $input); $this->fail('Rows silently truncated.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('subjects', $error->errors()); }
        $input['subjects'] = array_fill(0, 29, $input['subjects'][0]);
        $preview = $this->matcher->preview($this->faculty, $input); $this->assertFalse($preview['ready']); $this->assertCount(29, $preview['rows']);
    }

    public function test_source_payload_cannot_supply_assignment_identity_or_verification_fields(): void
    {
        foreach (['faculty_user_id', 'academic_term_id', 'verified_by', 'source_reference'] as $field) {
            $input = $this->input(); $input[$field] = 'forged';
            try { $this->matcher->preview($this->faculty, $input); $this->fail('Unexpected field accepted.'); }
            catch (ValidationException $error) { $this->assertArrayHasKey('document', $error->errors()); }
        }
        $input = $this->input(); $input['subjects'][0]['offering_id'] = 99;
        try { $this->matcher->preview($this->faculty, $input); $this->fail('Row supplied authority.'); }
        catch (ValidationException $error) { $this->assertArrayHasKey('subjects.0', $error->errors()); }
    }

    public function test_locked_recheck_uses_no_queries_and_rejects_unloaded_authority(): void
    {
        $preview = $this->matcher->preview($this->faculty, $this->input()); $context = $this->context();
        DB::flushQueryLog(); DB::enableQueryLog(); $this->matcher->recheck($preview, $context);
        $this->assertSame([], DB::getQueryLog()); DB::disableQueryLog();
        $context['offerings']->first()->unsetRelation('meetings'); $this->rejectRecheck($preview, $context);
    }

    #[DataProvider('changedAuthority')]
    public function test_fingerprint_invalidates_material_authority_changes(string $change): void
    {
        $this->assign($this->offering); $preview = $this->matcher->preview($this->faculty, $this->input()); $context = $this->context();
        $offering = $context['offerings']->first();
        match ($change) {
            'name' => $context['faculty']->name = 'Changed name',
            'department' => $context['faculty']->department_name = 'Other department',
            'term' => $context['term']->end_date = '2026-12-30',
            'revision' => $offering->schedule_revision = 2,
            'section' => $offering->section_code = '4B',
            'subject_title' => $offering->getRelation('subject')->subject_title = 'Changed title',
            'subject_units' => $offering->getRelation('subject')->units = 4,
            'room' => $offering->getRelation('meetings')->first()->room_or_link = 'Room B',
            'mode' => $offering->getRelation('meetings')->first()->delivery_mode = 'Online',
            'assignment' => $offering->getRelation('facultyAssignments')->first()->is_active = false,
            'source' => $offering->getRelation('facultyAssignments')->first()->source_reference = 'Changed receipt',
            'omission' => $context['omitted_active_offering_ids'][] = 999,
        };
        $this->rejectRecheck($preview, $context);
    }

    public static function changedAuthority(): array
    {
        return array_map(fn ($value) => [$value], ['name', 'department', 'term', 'revision', 'section', 'subject_title', 'subject_units', 'room', 'mode', 'assignment', 'source', 'omission']);
    }

    public function test_new_case_equivalent_candidate_and_altered_preview_ids_invalidate_commit(): void
    {
        $this->offering->update(['edp_code' => 'ABC-001']);
        $preview = $this->matcher->preview($this->faculty, $this->input([], ['edp_code' => 'ABC-001'])); $context = $this->context();
        $duplicate = clone $context['offerings']->first(); $duplicate->id = 999; $duplicate->edp_code = 'abc-001';
        $context['offerings']->push($duplicate); $this->rejectRecheck($preview, $context);
        $preview['reviewed_offerings'][0]['schedule_revision'] = 2; $this->rejectRecheck($preview, $this->context());
    }

    public function test_real_batch_supplies_same_locked_fingerprint_and_imports_all_grouped_meetings(): void
    {
        $this->blocks($this->offering, [['Monday', '09:00:00', '10:00:00', 'Room A'], ['Tuesday', '11:00:00', '12:00:00', 'Room B']]);
        $input = $this->input([], ['days' => 'M', 'time' => '9 AM-10 AM']);
        $input['subjects'][] = array_replace($input['subjects'][0], ['days' => 'T', 'time' => '11 AM-12 PM', 'room' => 'Room B']);
        $preview = $this->matcher->preview($this->faculty, $input); $this->assertTrue($preview['ready']);
        $admin = User::create(['name' => 'Fictional admin', 'email' => 'teaching-admin@example.test', 'institutional_id' => 'FIC-ADMIN', 'password' => 'password123', 'role' => 'admin', 'account_status' => 'active']);
        $result = app(AcademicOfferingService::class)->assignReviewedTeachingLoad($this->faculty, $preview['reviewed_offerings'],
            ['source_reference' => 'Fictional registrar reference', 'verified' => true, 'restore_offering_ids' => []], $admin,
            fn ($context) => $this->matcher->recheck($preview, $context));
        $this->assertCount(1, $result); $this->assertSame(2, $result->sole()->schedule_revision);
        $this->assertSame($admin->id, $result->sole()->facultyAssignments()->sole()->verified_by);
        $this->assertCount(2, $result->sole()->meetings);
    }
}
