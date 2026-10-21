<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AppointmentSchedule, ClassOffering, ConcernCategory, ConsultationCase, ConsultationRequest, FacultyAssignment, FacultyAvailability, IntakeRoute, StudyLoad, StudyLoadItem, Subject, User};
use App\Support\SchoolTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\{Auth, DB, Schema};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentSlotPreferenceHttpTest extends TestCase
{
    private User $student;
    private User $otherStudent;
    private User $faculty;
    private User $otherFaculty;
    private AcademicTerm $term;
    private StudyLoadItem $item;
    private FacultyAvailability $window;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(0, DB::transactionLevel());
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-09-28 00:00:00', 'UTC'));
        config(['authentication.require_verified_email' => false, 'authentication.email_enabled' => false,
            'mail.default' => 'array', 'cache.default' => 'array', 'session.driver' => 'array', 'session_transcription.enabled' => false]);
        $this->student = $this->account('student', 'A');
        $this->otherStudent = $this->account('student', 'B');
        $this->faculty = $this->account('faculty', 'A');
        $this->otherFaculty = $this->account('faculty', 'B');
        $this->term = AcademicTerm::create(['term_name' => 'Fictional slot term', 'academic_year' => '2026-2027',
            'semester' => 'First Semester', 'start_date' => '2026-09-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        foreach (['subject_consultation', 'academic_advising', 'general_consultation', 'policy_exception', 'student_welfare'] as $code) {
            ConcernCategory::create(['category_code' => $code, 'category_name' => 'Fictional '.$code,
                'description' => 'Fictional fixture category', 'default_priority' => 'Normal', 'is_active' => true]);
        }
        $class = $this->offering($this->faculty, [['Monday', '09:00', '10:00'], ['Tuesday', '10:00', '10:30']]);
        $this->item = $this->enroll($this->student, $class);
        $this->window = $this->availability('2026-09-29', '09:00', '12:00');
    }

    private function account(string $role, string $suffix): User
    {
        return User::forceCreate(['institutional_id' => 'SLOT-'.strtoupper($role).'-'.$suffix,
            'name' => 'Fictional '.$role.' '.$suffix, 'email' => 'slot.'.$role.'.'.strtolower($suffix).'@example.test',
            'password' => 'FictionalPassword123!', 'role' => $role, 'account_status' => 'active', 'email_verified_at' => now()]);
    }

    private function asAccount(User $user): static
    {
        // A new actor has a new browser session; retain the actual auth.session middleware.
        $this->app['session']->flush();
        Auth::forgetGuards();
        return parent::actingAs($user);
    }

    private function offering(User $faculty, array $blocks, ?AcademicTerm $term = null): ClassOffering
    {
        $number = ++$this->sequence;
        $subject = Subject::create(['subject_code' => 'SLOT'.$number, 'subject_title' => 'Fictional private class '.$number,
            'units' => 3, 'is_active' => true]);
        $class = ClassOffering::create(['academic_term_id' => ($term ?? $this->term)->id, 'subject_id' => $subject->id,
            'edp_code' => 'SLOT-EDP-'.$number, 'program_code' => 'BSIT', 'section_code' => 'F1', 'status' => 'active',
            'day_of_week' => $blocks[0][0], 'start_time' => $blocks[0][1], 'end_time' => $blocks[0][2],
            'room_or_link' => 'PRIVATE-CLASS-LOCATION', 'delivery_mode' => 'Face-to-face', 'schedule_revision' => 1]);
        foreach ($blocks as $index => [$day, $start, $end]) {
            $class->meetings()->create(['position' => $index + 1, 'day_of_week' => $day, 'start_time' => $start,
                'end_time' => $end, 'room_or_link' => 'PRIVATE-CLASS-LOCATION', 'delivery_mode' => 'Face-to-face']);
        }
        FacultyAssignment::create(['class_offering_id' => $class->id, 'faculty_user_id' => $faculty->id,
            'assignment_type' => 'instructor', 'is_active' => true]);
        return $class;
    }

    private function enroll(User $student, ClassOffering $class): StudyLoadItem
    {
        $load = StudyLoad::firstOrCreate(['student_user_id' => $student->id, 'academic_term_id' => $class->academic_term_id],
            ['program_code' => 'BSIT', 'program_name' => 'Fictional program', 'year_level' => '3', 'section_code' => 'F1',
                'enrollment_status' => 'officially_enrolled', 'source_reference' => 'FICTIONAL-SLOT-LOAD',
                'verified_at' => now(), 'enrollment_revision' => 1]);
        return StudyLoadItem::create(['study_load_id' => $load->id, 'class_offering_id' => $class->id, 'enrollment_status' => 'enrolled']);
    }

    private function availability(string $date, string $start, string $end, int $duration = 30, string $mode = 'Face-to-face'): FacultyAvailability
    {
        return FacultyAvailability::create(['staff_user_id' => $this->faculty->id, 'availability_type' => 'specific_date',
            'available_date' => $date, 'start_time' => $start, 'end_time' => $end, 'slot_duration_minutes' => $duration,
            'mode' => $mode, 'location_or_link' => 'https://private.example.test/never-return-this', 'is_active' => true]);
    }

    private function previewUrl(array $override = []): string
    {
        return route('student.requests.open-times', array_replace(['study_load_item_id' => $this->item->id,
            'date' => '2026-09-29', 'mode' => 'Either'], $override));
    }

    private function booking(User $student, User $faculty, string $start, string $end, string $status): AppointmentSchedule
    {
        $number = ++$this->sequence;
        $record = ConsultationRequest::create(['request_number' => 'CR-SLOT-BUSY-'.$number, 'student_id' => $student->id,
            'academic_term_id' => $this->term->id, 'assigned_faculty_id' => $faculty->id, 'request_type' => 'subject',
            'concern_title' => 'PRIVATE-OTHER-CONCERN', 'concern_description' => 'PRIVATE-OTHER-CONCERN-CONTENT',
            'preferred_mode' => 'Either', 'request_status' => 'schedule_proposed', 'submitted_at' => now()]);
        $case = ConsultationCase::create(['case_number' => 'CASE-SLOT-BUSY-'.$number, 'consultation_request_id' => $record->id,
            'student_id' => $student->id, 'assigned_user_id' => $faculty->id, 'assigned_role' => 'faculty',
            'case_status' => 'scheduled', 'priority' => 'Normal', 'opened_at' => now()]);
        $appointment = AppointmentSchedule::create(['consultation_case_id' => $case->id, 'student_id' => $student->id,
            'provider_user_id' => $faculty->id, 'proposed_by' => $faculty->id, 'meeting_number' => 1, 'revision' => 1,
            'scheduled_start' => SchoolTime::utc(SchoolTime::at('2026-09-29', $start)),
            'scheduled_end' => SchoolTime::utc(SchoolTime::at('2026-09-29', $end)),
            'mode' => 'Online', 'location_or_link' => 'PRIVATE-BOOKING-LOCATION', 'status' => $status]);
        $case->update(['current_appointment_id' => $appointment->id]);
        return $appointment;
    }

    private function slot(array $override = [], ?User $actor = null): array
    {
        $response = $this->asAccount($actor ?? $this->student)->get($this->previewUrl($override))->assertOk();
        $this->assertNotEmpty($response->json('slots'));
        return $response->json('slots.0');
    }

    private function payload(?array $slot = null, array $override = []): array
    {
        $base = ['study_load_item_id' => $this->item->id, 'concern_title' => 'Help with the academic project',
            'concern_description' => 'I would like to review the required project documentation together.',
            'preferred_date' => null, 'preferred_time' => null, 'preferred_mode' => 'Either', 'privacy_acknowledgment' => '1'];
        if ($slot) $base = array_replace($base, ['preferred_date' => substr($slot['start'], 0, 10),
            'preferred_time' => substr($slot['start'], 11, 5), 'preferred_mode' => $slot['mode'],
            'preferred_slot_selection' => $slot['selection']]);
        return array_replace($base, $override);
    }

    private function snapshot(): array
    {
        $state = [];
        foreach (Schema::getTableListing() as $table) {
            if (str_starts_with($table, 'sqlite_')) continue;
            $rows = DB::table($table)->get()->map(fn ($row) => json_encode((array) $row, JSON_THROW_ON_ERROR))->all();
            sort($rows, SORT_STRING);
            $state[$table] = $rows;
        }
        ksort($state);
        return $state;
    }

    private function assertNoStore($response): void
    {
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
    }

    private function refuse(array $payload): void
    {
        $before = $this->snapshot();
        $response = $this->asAccount($this->student)->from(route('student.requests.create'))
            ->post(route('student.requests.store'), $payload);
        $response->assertRedirect(route('student.requests.create'))->assertSessionHasErrors('preferred_slot_selection');
        $response->assertSessionMissing('_old_input.preferred_slot_selection');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_preview_uses_production_static_route_and_minimal_private_read_only_projection(): void
    {
        $before = $this->snapshot();
        $response = $this->asAccount($this->student)->get($this->previewUrl())->assertOk();
        $this->assertNoStore($response);
        $data = $response->json(); $keys = array_keys($data); sort($keys);
        $this->assertSame(['date', 'slots', 'timezone', 'truncated'], $keys);
        $this->assertSame('2026-09-29', $data['date']);
        $this->assertSame('Asia/Manila', $data['timezone']);
        $this->assertFalse($data['truncated']);
        $this->assertSame(['2026-09-29T09:00', '2026-09-29T09:30', '2026-09-29T10:30', '2026-09-29T11:00', '2026-09-29T11:30'], array_column($data['slots'], 'start'));
        foreach ($data['slots'] as $slot) {
            $keys = array_keys($slot); sort($keys);
            $this->assertSame(['end', 'mode', 'selection', 'start'], $keys);
            $this->assertIsString($slot['selection']); $this->assertNotSame('', $slot['selection']);
        }
        foreach (['PRIVATE-CLASS-LOCATION', 'private.example.test', $this->otherStudent->email, 'Fictional private class'] as $secret) {
            $response->assertDontSee($secret);
        }
        $this->assertSame($before, $this->snapshot());
    }

    public function test_preview_has_real_thirty_per_minute_throttle_without_durable_writes(): void
    {
        $before = $this->snapshot(); $this->asAccount($this->student);
        for ($attempt = 0; $attempt < 30; $attempt++) $this->get($this->previewUrl())->assertOk();
        $response = $this->get($this->previewUrl())->assertStatus(429);
        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        $this->assertSame($before, $this->snapshot());
    }

    public function test_guests_roles_inactive_accounts_and_configured_verification_keep_existing_gates(): void
    {
        $this->get($this->previewUrl())->assertRedirect(route('login'));
        foreach (['faculty', 'admin', 'dean', 'guidance_sao'] as $role) {
            $actor = $role === 'faculty' ? $this->faculty : $this->account($role, 'GATE');
            $this->asAccount($actor)->get($this->previewUrl())->assertForbidden();
        }
        $this->student->update(['account_status' => 'inactive']);
        $this->asAccount($this->student->fresh())->get($this->previewUrl())->assertRedirect(route('login'));
        $this->student->forceFill(['account_status' => 'active', 'email_verified_at' => null])->save();
        $this->assertNull($this->student->fresh()->email_verified_at);
        config(['authentication.require_verified_email' => true]);
        $this->asAccount($this->student->fresh())->get($this->previewUrl())->assertRedirect(route('verification.notice'));
    }

    public function test_foreign_item_even_in_same_class_and_missing_item_have_generic_private_errors(): void
    {
        $foreign = $this->enroll($this->otherStudent, ClassOffering::findOrFail($this->item->class_offering_id));
        $before = $this->snapshot();
        $foreignResponse = $this->asAccount($this->student)->get($this->previewUrl(['study_load_item_id' => $foreign->id]))->assertUnprocessable();
        $missingResponse = $this->get($this->previewUrl(['study_load_item_id' => 99999999]))->assertUnprocessable();
        $this->assertNoStore($foreignResponse); $this->assertNoStore($missingResponse);
        $this->assertSame($missingResponse->json(), $foreignResponse->json());
        $this->assertArrayNotHasKey('slots', $foreignResponse->json());
        $foreignResponse->assertDontSee($this->otherStudent->name)->assertDontSee($this->faculty->name);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_missing_or_ambiguous_instructor_never_falls_back_to_another_calendar(): void
    {
        $assignment = FacultyAssignment::where('class_offering_id', $this->item->class_offering_id)->sole();
        $assignment->update(['is_active' => false]);
        $before = $this->snapshot();
        $response = $this->asAccount($this->student)->get($this->previewUrl())->assertUnprocessable();
        $this->assertNoStore($response); $this->assertArrayNotHasKey('slots', $response->json());
        $this->assertSame($before, $this->snapshot());
        $assignment->update(['is_active' => true]);
        FacultyAssignment::create(['class_offering_id' => $this->item->class_offering_id,
            'faculty_user_id' => $this->otherFaculty->id, 'assignment_type' => 'instructor', 'is_active' => true]);
        $before = $this->snapshot();
        $response = $this->get($this->previewUrl())->assertUnprocessable();
        $this->assertArrayNotHasKey('slots', $response->json());
        $this->assertSame($before, $this->snapshot());
    }

    #[DataProvider('malformedQueries')]
    public function test_preview_invalid_inputs_are_json_errors_without_redirect_or_writes(array $query): void
    {
        $before = $this->snapshot();
        $response = $this->asAccount($this->student)->get($this->previewUrl($query))->assertUnprocessable();
        $this->assertNoStore($response); $this->assertIsArray($response->json('errors'));
        $this->assertSame($before, $this->snapshot());
    }

    public static function malformedQueries(): array
    {
        return ['impossible' => [['date' => '2026-02-30']], 'noncanonical' => [['date' => '2026-9-29']],
            'past' => [['date' => '2026-09-27']], 'beyond-horizon' => [['date' => '2026-10-27']],
            'array' => [['date' => ['2026-09-29']]], 'mode' => [['mode' => 'Office']],
            'injected-recipient' => [['faculty_id' => 999]], 'array-item' => [['study_load_item_id' => [1]]]];
    }

    public function test_both_participants_repeated_class_blocks_filter_without_revealing_blocked_rows(): void
    {
        $this->enroll($this->student, $this->offering($this->otherFaculty, [['Monday', '14:00', '15:00'], ['Tuesday', '11:00', '11:30']]));
        $this->offering($this->faculty, [['Monday', '15:00', '16:00'], ['Tuesday', '09:30', '10:00']]);
        $response = $this->asAccount($this->student)->get($this->previewUrl())->assertOk();
        $this->assertSame(['2026-09-29T09:00', '2026-09-29T10:30', '2026-09-29T11:30'], array_column($response->json('slots'), 'start'));
        $response->assertDontSee('Fictional private class')->assertDontSee('PRIVATE-CLASS-LOCATION');
    }

    public function test_actual_utc_bookings_for_both_people_hide_overlap_but_allow_adjacency(): void
    {
        $this->booking($this->student, $this->otherFaculty, '09:00', '09:30', 'pending_student_confirmation');
        $this->booking($this->otherStudent, $this->faculty, '10:30', '11:00', 'reschedule_requested');
        $before = $this->snapshot();
        $response = $this->asAccount($this->student)->get($this->previewUrl())->assertOk();
        $this->assertSame(['2026-09-29T09:30', '2026-09-29T11:00', '2026-09-29T11:30'], array_column($response->json('slots'), 'start'));
        $response->assertDontSee('PRIVATE-OTHER-CONCERN')->assertDontSee('PRIVATE-BOOKING-LOCATION');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_new_booking_after_preview_rejects_selected_request_and_preserves_that_booking(): void
    {
        $slot = $this->slot();
        $booking = $this->booking($this->otherStudent, $this->faculty, '09:00', '09:30', 'confirmed');
        $before = $booking->fresh()->getRawOriginal();
        $this->refuse($this->payload($slot));
        $this->assertSame($before, $booking->fresh()->getRawOriginal());
    }

    public function test_future_term_busy_class_is_considered_without_requiring_the_selected_term_cover_future_day(): void
    {
        $this->term->update(['end_date' => '2026-09-29']);
        $future = AcademicTerm::create(['term_name' => 'Fictional next term', 'academic_year' => '2026-2027',
            'semester' => 'Second Semester', 'start_date' => '2026-09-30', 'end_date' => '2027-01-31', 'is_active' => true]);
        $this->enroll($this->student, $this->offering($this->otherFaculty, [['Wednesday', '09:00', '10:00']], $future));
        $this->availability('2026-09-30', '09:00', '10:30');
        $response = $this->asAccount($this->student)->get($this->previewUrl(['date' => '2026-09-30']))->assertOk();
        $this->assertSame(['2026-09-30T10:00'], array_column($response->json('slots'), 'start'));
    }

    public function test_empty_date_twenty_minute_windows_and_exact_last_horizon_day_are_supported(): void
    {
        $response = $this->asAccount($this->student)->get($this->previewUrl(['date' => '2026-09-30']))->assertOk();
        $this->assertSame([], $response->json('slots')); $this->assertFalse($response->json('truncated'));
        $this->availability('2026-10-26', '13:00', '14:00', 20, 'Online');
        $response = $this->get($this->previewUrl(['date' => '2026-10-26', 'mode' => 'Online']))->assertOk();
        $this->assertSame(['2026-10-26T13:00', '2026-10-26T13:20', '2026-10-26T13:40'], array_column($response->json('slots'), 'start'));
        $this->assertSame([], $this->get($this->previewUrl(['date' => '2026-10-26', 'mode' => 'Face-to-face']))->assertOk()->json('slots'));
    }

    public function test_selected_submission_creates_only_ordinary_intake_and_does_not_reserve_time(): void
    {
        $slot = $this->slot(); $windowBefore = $this->window->fresh()->getRawOriginal();
        $response = $this->post(route('student.requests.store'), $this->payload($slot))->assertSessionHasNoErrors();
        $record = ConsultationRequest::sole();
        $response->assertRedirect(route('student.requests.show', $record));
        $this->assertSame($this->faculty->id, $record->assigned_faculty_id);
        $this->assertSame('2026-09-29', $record->preferred_date->format('Y-m-d'));
        $this->assertStringStartsWith('09:00', $record->preferred_time);
        $this->assertSame('Face-to-face', $record->preferred_mode);
        $this->assertSame('submitted', $record->request_status); $this->assertNull($record->reviewed_at);
        $this->assertDatabaseCount('appointments', 0); $this->assertDatabaseCount('consultation_cases', 1);
        $this->assertDatabaseCount('routing_decisions', 1); $this->assertDatabaseCount('ai_assessments', 1);
        $this->assertSame($windowBefore, $this->window->fresh()->getRawOriginal());
        $this->assertStringNotContainsString($slot['selection'], json_encode($this->snapshot(), JSON_THROW_ON_ERROR));
        $this->get(route('student.requests.show', $record))->assertOk()->assertDontSee($slot['selection'], false);
        $this->assertSame($slot['start'], $this->slot()['start']);
    }

    public function test_two_students_can_submit_the_same_still_open_preference(): void
    {
        $otherItem = $this->enroll($this->otherStudent, ClassOffering::findOrFail($this->item->class_offering_id));
        $a = $this->slot();
        $b = $this->slot(['study_load_item_id' => $otherItem->id], $this->otherStudent);
        $this->assertSame($a['start'], $b['start']);
        $this->asAccount($this->student)->post(route('student.requests.store'), $this->payload($a))->assertSessionHasNoErrors();
        $this->asAccount($this->otherStudent)->post(route('student.requests.store'), $this->payload($b, ['study_load_item_id' => $otherItem->id]))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('consultation_requests', 2); $this->assertDatabaseCount('appointments', 0);
    }

    public function test_stale_window_and_forged_manual_preference_refuse_without_partial_intake_or_token_flash(): void
    {
        $slot = $this->slot();
        $this->refuse($this->payload($slot, ['preferred_time' => '09:30']));
        $this->refuse($this->payload($slot, ['preferred_slot_selection' => $slot['selection'].'tampered']));
        $this->window->update(['mode' => 'Online']);
        $this->refuse($this->payload($slot));
    }

    public function test_changed_instructor_and_policy_revision_invalidate_the_displayed_selection(): void
    {
        $slot = $this->slot();
        DB::table('scheduling_policies')->where('id', 1)->increment('revision');
        $this->refuse($this->payload($slot));
        $slot = $this->slot();
        FacultyAssignment::where('class_offering_id', $this->item->class_offering_id)->update(['faculty_user_id' => $this->otherFaculty->id]);
        ClassOffering::whereKey($this->item->class_offering_id)->increment('schedule_revision');
        $this->refuse($this->payload($slot));
    }

    public function test_verified_student_can_select_active_instructor_without_invented_recipient_verification_gate(): void
    {
        config(['authentication.require_verified_email' => true]);
        $this->faculty->forceFill(['email_verified_at' => null])->save();
        $this->assertNull($this->faculty->fresh()->email_verified_at);
        $slot = $this->slot();
        $this->post(route('student.requests.store'), $this->payload($slot))->assertSessionHasNoErrors();
        $this->assertSame($this->faculty->id, ConsultationRequest::sole()->assigned_faculty_id);
    }

    public function test_exact_token_expiry_and_start_no_longer_future_refuse_without_writes(): void
    {
        $slot = $this->slot();
        $this->travel(15)->minutes();
        $this->refuse($this->payload($slot));
        $this->travelBack();
        $this->travelTo(Carbon::parse('2026-09-28 00:00:00', 'UTC'));
        $this->availability('2026-09-28', '08:10', '08:40');
        $soon = $this->slot(['date' => '2026-09-28']);
        $this->travel(10)->minutes();
        $this->refuse($this->payload($soon));
    }

    public function test_office_triage_invalidates_selected_faculty_time_but_explicit_manual_retry_keeps_routing(): void
    {
        $dean = $this->account('dean', 'OFFICE');
        IntakeRoute::where('route_code', 'dean')->update(['mode' => 'assigned', 'recipient_user_id' => $dean->id]);
        $slot = $this->slot();
        $payload = $this->payload($slot, ['concern_title' => 'Academic policy appeal',
            'concern_description' => 'I need a policy exception and an appeal reviewed by the dean.']);
        $this->refuse($payload);
        unset($payload['preferred_slot_selection']);
        $this->post(route('student.requests.store'), $payload)->assertSessionHasNoErrors();
        $record = ConsultationRequest::sole();
        $this->assertSame($dean->id, $record->assigned_faculty_id); $this->assertSame('policy', $record->request_type);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_early_request_validation_retains_editable_fields_but_never_flashes_selection(): void
    {
        $slot = $this->slot(); $payload = $this->payload($slot, ['concern_title' => 'x']);
        $response = $this->from(route('student.requests.create'))->post(route('student.requests.store'), $payload);
        $response->assertRedirect(route('student.requests.create'))->assertSessionHasErrors('concern_title')
            ->assertSessionMissing('_old_input.preferred_slot_selection');
        foreach (['study_load_item_id', 'concern_title', 'concern_description', 'preferred_date', 'preferred_time', 'preferred_mode'] as $field) {
            $response->assertSessionHas('_old_input.'.$field, $payload[$field]);
        }
        $this->assertDatabaseCount('consultation_requests', 0);
        $page = $this->get(route('student.requests.create'))->assertOk()->assertDontSee($slot['selection'], false);
        $page->assertSee('id="preferred_slot_selection"', false)->assertSee('value="2026-09-29"', false)->assertSee('value="09:00"', false);
    }

    public function test_final_web_post_keeps_validation_redirect_even_when_accept_header_requests_json(): void
    {
        $slot = $this->slot(); $before = $this->snapshot();
        $this->from(route('student.requests.create'))->withHeader('Accept', 'application/json')
            ->post(route('student.requests.store'), $this->payload($slot, ['preferred_slot_selection' => 'malformed-token']))
            ->assertRedirect(route('student.requests.create'))->assertSessionHasErrors('preferred_slot_selection')
            ->assertSessionMissing('_old_input.preferred_slot_selection');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_unrelated_validation_also_cannot_flash_a_submitted_slot_token(): void
    {
        $slot = $this->slot(); Auth::logout();
        $this->from(route('login'))->post(route('login.submit'), ['email' => 'invalid', 'password' => '',
            'preferred_slot_selection' => $slot['selection']])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email')->assertSessionMissing('_old_input.preferred_slot_selection');
        $this->get(route('login'))->assertOk()->assertDontSee($slot['selection'], false);
    }

    public function test_form_keeps_manual_controls_and_never_restores_a_hidden_token_from_old_input(): void
    {
        $slot = $this->slot();
        $page = $this->withSession(['_old_input' => $this->payload($slot)])->get(route('student.requests.create'))->assertOk();
        foreach (['study_load_item_id', 'preferred_date', 'preferred_time', 'preferred_mode', 'preferred_slot_selection'] as $id) {
            $page->assertSee('id="'.$id.'"', false);
        }
        $page->assertSee('data-student-slot-picker', false)->assertDontSee($slot['selection'], false);
        $this->post(route('student.requests.store'), $this->payload(null, ['preferred_time' => '16:15']))->assertSessionHasNoErrors();
        $record = ConsultationRequest::sole();
        $this->assertNull($record->preferred_date); $this->assertStringStartsWith('16:15', $record->preferred_time);
        $this->assertSame('Either', $record->preferred_mode); $this->assertDatabaseCount('appointments', 0);
    }
}
