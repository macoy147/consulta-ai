<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AiTriageLog, AuditLog, ConsultationCase, ConsultationRequest, FacultyAssignment, IntakeRoute, RoutingDecision, StudentAdviserAssignment, StudyLoadItem, SystemNotification, User};
use App\Services\{AuditService, ConsultationRequestService, ConsultationRoutingService, IntakeRoutingService, NotificationService};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class StudentAdviserRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(ConsultaDemoSeeder::class); }
    private function user(string $email = 'student@consulta.ai'): User { return User::where('email', $email)->firstOrFail(); }
    private function term(): AcademicTerm { return AcademicTerm::active()->sole(); }
    private function slot(): IntakeRoute { return IntakeRoute::where('route_code', 'faculty_adviser')->sole(); }
    private function item(): StudyLoadItem { return StudyLoadItem::whereHas('studyLoad', fn ($q) => $q->where('student_user_id', $this->user()->id))->firstOrFail(); }
    private function payload(array $changes = []): array
    {
        return array_replace(['concern_title' => 'General consultation', 'concern_description' => 'I would like to arrange a general consultation with my adviser.',
            'preferred_mode' => 'Either', 'privacy_acknowledgment' => '1'], $changes);
    }
    private function assign(?User $student = null, ?User $faculty = null, ?AcademicTerm $term = null, string $mode = 'assigned'): StudentAdviserAssignment
    {
        return StudentAdviserAssignment::create(['student_user_id' => ($student ?? $this->user())->id,
            'academic_term_id' => ($term ?? $this->term())->id, 'faculty_user_id' => $mode === 'assigned' ? ($faculty ?? $this->user('faculty2@consulta.ai'))->id : null,
            'mode' => $mode, 'revision' => 1, 'updated_by' => $this->user('admin@consulta.ai')->id]);
    }
    private function submit(?User $student = null, array $changes = []): ConsultationRequest
    {
        return app(ConsultationRequestService::class)->submit($student ?? $this->user(), $this->payload($changes));
    }
    private function counts(): array
    {
        return collect([ConsultationRequest::class, ConsultationCase::class, RoutingDecision::class, AiTriageLog::class, AuditLog::class, SystemNotification::class])
            ->mapWithKeys(fn ($model) => [$model => $model::count()])->all();
    }
    private function rejected(string $field = 'concern_description', array $changes = []): void
    {
        $before = $this->counts();
        $this->actingAs($this->user())->post(route('student.requests.store'), $this->payload($changes))->assertSessionHasErrors($field);
        $this->assertSame($before, $this->counts());
    }
    private function beforeRequestTransaction(callable $change): void
    {
        $armed = true;
        DB::connection()->beforeStartingTransaction(function () use (&$armed, $change) { if ($armed) { $armed = false; $change(); } });
    }

    public function test_two_students_route_only_their_new_general_and_advising_requests_to_their_designated_advisers(): void
    {
        $first = $this->user(); $second = $this->user('student2@consulta.ai');
        $one = $this->user('faculty2@consulta.ai'); $two = $this->user('faculty3@consulta.ai');
        $this->assign($first, $one); $this->assign($second, $two);
        foreach ([[$first, $one, 'General consultation'], [$second, $two, 'Academic advising request']] as [$student, $faculty, $title]) {
            $created = $this->submit($student, ['concern_title' => $title]);
            $this->assertSame($faculty->id, $created->assigned_faculty_id);
            $this->assertSame($faculty->id, $created->consultationCase->assigned_user_id);
            $this->assertSame($faculty->id, $created->routingDecisions->sole()->target_user_id);
            $this->assertStringContainsString('designated adviser', $created->routingDecisions->sole()->routing_reason);
            $this->assertSame([$student->id, $faculty->id], SystemNotification::where('consultation_case_id', $created->consultationCase->id)->orderBy('id')->pluck('user_id')->all());
        }
    }

    public function test_absent_or_deliberate_default_preserves_global_intake_and_ambiguity(): void
    {
        $this->assertSame($this->user('faculty@consulta.ai')->id, $this->submit()->assigned_faculty_id);
        $this->assign(mode: 'global_default');
        $this->assertSame($this->user('faculty@consulta.ai')->id, $this->submit()->assigned_faculty_id);
        $this->user('faculty2@consulta.ai')->update(['position_title' => 'Faculty Adviser']);
        $this->rejected();
    }

    public function test_individual_assignment_can_resolve_an_enabled_ambiguous_or_unavailable_global_recipient(): void
    {
        $faculty = $this->user('faculty2@consulta.ai'); $this->assign(faculty: $faculty);
        $faculty->update(['position_title' => 'Faculty Adviser']);
        $this->assertSame($faculty->id, $this->submit()->assigned_faculty_id);
        $this->slot()->update(['mode' => 'assigned', 'recipient_user_id' => $this->user('faculty@consulta.ai')->id]);
        $this->user('faculty@consulta.ai')->update(['account_status' => 'inactive']);
        $this->assertSame($faculty->id, $this->submit()->assigned_faculty_id);
        $this->slot()->update(['recipient_user_id' => null]);
        $this->assertSame($faculty->id, $this->submit()->assigned_faculty_id);
    }

    public static function closedChannels(): array { return [['disabled'], ['missing'], ['invalid_mode'], ['invalid_default']]; }
    #[DataProvider('closedChannels')]
    public function test_global_gate_always_applies_to_an_individual_assignment(string $state): void
    {
        $this->assign();
        match ($state) {
            'missing' => $this->slot()->delete(),
            'disabled' => $this->slot()->update(['mode' => 'disabled']),
            'invalid_mode' => $this->slot()->update(['mode' => 'unknown']),
            'invalid_default' => $this->slot()->update(['recipient_user_id' => $this->user('faculty2@consulta.ai')->id]),
        };
        $this->rejected();
    }

    public static function unavailableAdvisers(): array { return [['inactive'], ['soft_deleted'], ['hard_deleted'], ['wrong_role']]; }
    #[DataProvider('unavailableAdvisers')]
    public function test_unavailable_individual_never_falls_back(string $state): void
    {
        $faculty = $this->user('faculty2@consulta.ai')->replicate();
        $faculty->fill(['institutional_id' => 'FAC-ONLY', 'email' => 'only@example.test'])->save();
        $assignment = $this->assign(faculty: $faculty);
        match ($state) { 'inactive' => $faculty->update(['account_status' => 'inactive']), 'soft_deleted' => $faculty->delete(),
            'hard_deleted' => $faculty->forceDelete(), 'wrong_role' => $faculty->update(['role' => User::ROLE_DEAN]) };
        $this->rejected();
        $this->assertSame('assigned', $assignment->fresh()->mode);
    }

    public function test_historical_or_future_rosters_do_not_carry_into_the_current_term(): void
    {
        foreach ([-1, 1] as $offset) {
            $date = today()->addYears($offset);
            $term = AcademicTerm::create(['term_name' => 'Other '.$offset, 'academic_year' => $date->year.'-'.($date->year + 1),
                'semester' => 'First Semester', 'start_date' => $date->copy()->startOfYear(), 'end_date' => $date->copy()->endOfYear(), 'is_active' => false]);
            $this->assign(term: $term);
        }
        $this->assertSame($this->user('faculty@consulta.ai')->id, $this->submit()->assigned_faculty_id);
    }

    public function test_verified_subject_instructor_and_office_routing_keep_precedence(): void
    {
        $this->assign(faculty: $this->user('faculty5@consulta.ai'));
        $item = $this->item();
        $teacher = $item->classOffering->activeFacultyAssignment->faculty;
        $created = $this->submit(changes: ['study_load_item_id' => $item->id]);
        $this->assertSame($teacher->id, $created->assigned_faculty_id);
        foreach (['Personal support request' => 'guidance@consulta.ai', 'Policy exception review' => 'dean@consulta.ai'] as $title => $email) {
            $created = $this->submit(changes: ['study_load_item_id' => $item->id, 'concern_title' => $title]);
            $this->assertSame($this->user($email)->id, $created->assigned_faculty_id);
        }
    }

    public function test_unlinked_subject_text_keeps_global_intake_instead_of_individual_adviser(): void
    {
        $this->assign();
        $created = $this->submit(changes: ['concern_title' => 'Review my class project']);
        $this->assertSame('subject', $created->request_type);
        $this->assertSame($this->user('faculty@consulta.ai')->id, $created->assigned_faculty_id);
    }

    public function test_reassignment_preserves_historical_case_owner_access_and_notifications(): void
    {
        $assignment = $this->assign();
        $old = $this->submit(); $oldCase = $old->consultationCase;
        $before = $old->fresh()->getRawOriginal(); $caseBefore = $oldCase->fresh()->getRawOriginal();
        $notifications = SystemNotification::where('consultation_case_id', $oldCase->id)->get()->map->getRawOriginal()->all();
        $assignment->update(['faculty_user_id' => $this->user('faculty3@consulta.ai')->id, 'revision' => 2]);
        $new = $this->submit();
        $this->assertSame($this->user('faculty3@consulta.ai')->id, $new->assigned_faculty_id);
        $this->assertSame($before, $old->fresh()->getRawOriginal());
        $this->assertSame($caseBefore, $oldCase->fresh()->getRawOriginal());
        $this->assertSame($notifications, SystemNotification::where('consultation_case_id', $oldCase->id)->get()->map->getRawOriginal()->all());
        $this->actingAs($new->faculty)->get(route('faculty.requests.show', $old))->assertForbidden();
        $this->actingAs($old->faculty)->get(route('faculty.requests.show', $old))->assertOk();
        $this->get(route('faculty.requests.show', $new))->assertForbidden();
    }

    public static function changedIntake(): array { return [['assignment'], ['generation'], ['disabled'], ['term']]; }
    #[DataProvider('changedIntake')]
    public function test_configuration_changed_after_snapshot_cannot_create_partial_records(string $change): void
    {
        $assignment = $this->assign();
        $this->beforeRequestTransaction(function () use ($change, $assignment) {
            match ($change) {
                'assignment' => $assignment->update(['faculty_user_id' => $this->user('faculty3@consulta.ai')->id, 'revision' => 2]),
                'generation' => $this->slot()->increment('revision'),
                'disabled' => $this->slot()->update(['mode' => 'disabled', 'revision' => 1]),
                'term' => $this->term()->update(['is_active' => false]),
            };
        });
        $this->rejected($change === 'term' ? 'study_load_item_id' : 'concern_description');
    }

    public static function changedAcademics(): array { return [['dropped'], ['unverified'], ['teacher'], ['assignment_type'], ['inactive_subject'], ['ambiguous_term']]; }
    #[DataProvider('changedAcademics')]
    public function test_subject_authority_is_rechecked_inside_request_transaction(string $change): void
    {
        $item = $this->item();
        $this->beforeRequestTransaction(function () use ($change, $item) {
            match ($change) {
                'dropped' => $item->update(['enrollment_status' => 'dropped']),
                'unverified' => $item->studyLoad->update(['verified_at' => null]),
                'teacher' => $item->classOffering->activeFacultyAssignment->update(['faculty_user_id' => $this->user('faculty5@consulta.ai')->id]),
                'assignment_type' => $item->classOffering->activeFacultyAssignment->update(['assignment_type' => 'assistant']),
                'inactive_subject' => $item->classOffering->subject->update(['is_active' => false]),
                'ambiguous_term' => AcademicTerm::create(['term_name' => 'Conflicting term', 'academic_year' => '2027-2028', 'semester' => 'Second Semester',
                    'start_date' => today()->subDay(), 'end_date' => today()->addMonth(), 'is_active' => true]),
            };
        });
        $this->rejected('study_load_item_id', ['study_load_item_id' => $item->id]);
    }

    public function test_revoked_student_after_snapshot_is_forbidden_and_creates_nothing(): void
    {
        $before = $this->counts();
        $this->beforeRequestTransaction(fn () => $this->user()->update(['account_status' => 'inactive']));
        $this->actingAs($this->user())->post(route('student.requests.store'), $this->payload())->assertForbidden();
        $this->assertSame($before, $this->counts());
    }

    public static function failedDependencies(): array { return [[AuditService::class, 'log'], [NotificationService::class, 'requestSubmitted']]; }
    #[DataProvider('failedDependencies')]
    public function test_failed_audit_or_notification_rolls_back_the_complete_request(string $service, string $method): void
    {
        $this->assign(); $before = $this->counts();
        $this->mock($service)->shouldReceive($method)->once()->andThrow(new RuntimeException('Simulated dependency outage.'));
        try { $this->submit(); $this->fail('Failure should roll back.'); } catch (RuntimeException $e) { $this->assertSame('Simulated dependency outage.', $e->getMessage()); }
        $this->assertSame($before, $this->counts());
    }

    public function test_references_use_actual_inserted_id_and_are_final_before_audit_and_notifications(): void
    {
        $created = $this->submit();
        $this->assertStringEndsWith('-'.str_pad((string) $created->id, 4, '0', STR_PAD_LEFT), $created->request_number);
        $this->assertSame('CASE-'.substr($created->request_number, 3), $created->consultationCase->case_number);
        $this->assertSame(0, ConsultationRequest::where('request_number', 'like', 'PENDING-%')->count());
        $this->assertSame($created->id, AuditLog::where('action', 'request.created')->latest('id')->firstOrFail()->subject_id);
    }

    public function test_global_configuration_rechecks_revoked_admin_and_eligibility_generation_revision(): void
    {
        $admin = $this->user('admin@consulta.ai'); $slot = $this->slot();
        $slot->increment('revision');
        $this->actingAs($admin)->put(route('admin.intake.update', $slot), ['mode' => 'disabled', 'revision' => 0])->assertSessionHasErrors('revision');
        $this->beforeRequestTransaction(fn () => $admin->update(['account_status' => 'inactive']));
        $this->put(route('admin.intake.update', $slot), ['mode' => 'disabled', 'revision' => 1])->assertForbidden();
        $this->assertSame('single_eligible', $slot->fresh()->mode);
    }

    public function test_retired_submit_cannot_be_revived_and_contextless_resolver_is_rejected(): void
    {
        $before = $this->counts(); $legacy = app(ConsultationRoutingService::class);
        try { $legacy->submit(ConsultationRequest::firstOrFail(), $this->user()); $this->fail(); } catch (\LogicException $e) { $this->assertStringContainsString('retired', $e->getMessage()); }
        $method = new ReflectionMethod($legacy, 'resolveTarget');
        try { $method->invoke($legacy, new ConsultationRequest(['request_type' => 'general'])); $this->fail(); } catch (ValidationException $e) { $this->assertArrayHasKey('concern_description', $e->errors()); }
        $this->assertSame($before, $this->counts());
        $route = app('router')->getRoutes()->getByName('student.requests.store');
        $this->assertSame('App\\Http\\Controllers\\ProposalDemoController@storeRequest', $route->getActionName());
    }
}
