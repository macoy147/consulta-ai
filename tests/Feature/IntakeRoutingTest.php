<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\IntakeRoute;
use App\Models\StudyLoadItem;
use App\Models\User;
use App\Services\ConsultationRoutingService;
use App\Services\IntakeRoutingService;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

class IntakeRoutingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
    }

    private function admin(): User { return User::where('role', User::ROLE_ADMIN)->firstOrFail(); }
    private function student(): User { return User::where('email', 'student@consulta.ai')->firstOrFail(); }
    private function slot(string $code = 'faculty_adviser'): IntakeRoute { return IntakeRoute::where('route_code', $code)->firstOrFail(); }
    private function faculty(): User { return User::where('email', 'faculty2@consulta.ai')->firstOrFail(); }

    private function payload(string $code = 'faculty_adviser'): array
    {
        return [
            'concern_title' => match ($code) { 'dean' => 'Policy exception review', 'guidance_sao' => 'Personal support request', default => 'General consultation' },
            'concern_description' => match ($code) { 'dean' => 'I would like a policy exception reviewed by the dean.', 'guidance_sao' => 'I need personal support for a difficult family problem.', default => 'I would like to arrange a general consultation with my adviser.' },
            'preferred_mode' => 'Either', 'privacy_acknowledgment' => '1',
        ];
    }

    private function assign(IntakeRoute $slot, User $user): void
    {
        $this->actingAs($this->admin())->put(route('admin.intake.update', $slot), [
            'mode' => 'assigned', 'recipient_user_id' => $user->id, 'revision' => $slot->fresh()->revision,
        ])->assertRedirect(route('admin.intake.index'))->assertSessionHasNoErrors();
    }

    public function test_default_modes_preserve_existing_single_recipient_routing(): void
    {
        $this->assertDatabaseCount('intake_routes', 3);
        foreach (IntakeRoute::SLOTS as $code => $slot) {
            $this->assertSame('single_eligible', $this->slot($code)->mode);
            $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload($code))->assertSessionHasNoErrors();
            $request = ConsultationRequest::latest('id')->firstOrFail();
            $expected = app(IntakeRoutingService::class)->eligibleQuery($code, true)->sole();
            $this->assertSame($expected->id, $request->assigned_faculty_id);
            $this->assertSame($expected->id, $request->consultationCase->assigned_user_id);
        }
    }

    public function test_admin_can_view_configure_and_audit_an_explicit_adviser(): void
    {
        $slot = $this->slot();
        $faculty = $this->faculty();
        $this->actingAs($this->admin())->get(route('admin.academic.index'))->assertOk()->assertSee(route('admin.intake.index'));
        $this->get(route('admin.intake.index'))->assertOk()->assertSee('Intake recipients')->assertSee($faculty->name)->assertDontSee('concern_description');
        $this->assign($slot, $faculty);
        $this->assertSame('assigned', $slot->fresh()->mode);
        $this->assertSame($faculty->id, $slot->fresh()->recipient_user_id);
        $this->assertSame(1, $slot->fresh()->revision);
        $log = AuditLog::where('action', 'academic.intake_updated')->sole();
        $this->assertSame('intake_route', $log->subject_type);
        $this->assertSame($slot->id, $log->subject_id);
        $this->assertSame($faculty->id, $log->facts['assigned_user_id']);
        $this->assertSame('assigned', $log->facts['intake_mode']);
        $this->get(route('admin.intake.index'))->assertOk()->assertSee('Updated by');
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame($faculty->id, ConsultationRequest::latest('id')->firstOrFail()->assigned_faculty_id);
    }

    public static function staffSlots(): array
    {
        return [['faculty_adviser'], ['dean'], ['guidance_sao']];
    }

    #[DataProvider('staffSlots')]
    public function test_ambiguous_defaults_fail_and_designated_recipient_resolves_only_that_slot(string $code): void
    {
        $original = app(IntakeRoutingService::class)->eligibleQuery($code, true)->sole();
        $second = $original->replicate();
        $second->fill(['email' => $code.'-second@example.test', 'institutional_id' => strtoupper($code).'-SECOND'])->save();
        $before = ConsultationRequest::count();
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload($code))->assertSessionHasErrors('concern_description');
        $this->assertSame($before, ConsultationRequest::count());
        $this->assign($this->slot($code), $second);
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload($code))->assertSessionHasNoErrors();
        $created = ConsultationRequest::latest('id')->firstOrFail();
        $this->assertSame($second->id, $created->assigned_faculty_id);
        $this->assertSame($second->id, $created->consultationCase->assigned_user_id);
        $this->assertSame($second->id, $created->routingDecisions->sole()->target_user_id);
        $this->assertSame($original->role, $created->consultationCase->assigned_role);
        $otherCode = $code === 'dean' ? 'guidance_sao' : 'dean';
        $this->assertSame('single_eligible', $this->slot($otherCode)->mode);
    }

    public function test_intake_override_does_not_replace_verified_subject_instructor_or_existing_cases(): void
    {
        $item = StudyLoadItem::whereHas('studyLoad', fn ($query) => $query->where('student_user_id', $this->student()->id))->firstOrFail();
        $instructor = $item->classOffering->activeFacultyAssignment->faculty;
        $before = ConsultationCase::orderBy('id')->pluck('assigned_user_id', 'id')->all();
        $this->assign($this->slot(), $this->faculty());
        $this->assertSame($before, ConsultationCase::orderBy('id')->pluck('assigned_user_id', 'id')->all());
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload() + ['study_load_item_id' => $item->id])->assertSessionHasNoErrors();
        $this->assertSame($instructor->id, ConsultationRequest::latest('id')->firstOrFail()->assigned_faculty_id);
    }

    public static function unavailableRecipients(): array
    {
        return [['inactive'], ['deleted'], ['wrong_role'], ['hard_deleted']];
    }

    #[DataProvider('unavailableRecipients')]
    public function test_an_unavailable_designated_recipient_cannot_fall_back_to_the_remaining_adviser(string $reason): void
    {
        $faculty = $this->faculty()->replicate();
        $faculty->fill(['email' => 'designated-only@example.test', 'institutional_id' => 'DESIGNATED-ONLY'])->save();
        $slot = $this->slot();
        $this->assign($slot, $faculty);
        match ($reason) {
            'inactive' => $faculty->update(['account_status' => 'inactive']),
            'deleted' => $faculty->delete(),
            'wrong_role' => $faculty->update(['role' => User::ROLE_STUDENT]),
            'hard_deleted' => $faculty->forceDelete(),
        };
        $this->assertSame(1, app(IntakeRoutingService::class)->eligibleQuery('faculty_adviser', true)->count());
        $this->assertSame('assigned', $slot->fresh()->mode);
        $before = ConsultationRequest::count();
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload())->assertSessionHasErrors('concern_description');
        $this->assertSame($before, ConsultationRequest::count());
        $this->actingAs($this->admin())->get(route('admin.intake.index'))->assertOk()->assertSee('Assignment required')->assertSee('Unavailable');
    }

    public function test_assignment_rejects_wrong_role_inactive_deleted_and_missing_recipients(): void
    {
        $inactive = $this->faculty();
        $inactive->update(['account_status' => 'inactive']);
        $deleted = $inactive->replicate();
        $deleted->fill(['email' => 'deleted-designation@example.test', 'institutional_id' => 'DELETED-DESIGNATION', 'account_status' => 'active'])->save();
        $deleted->delete();
        foreach ([$this->student()->id, $this->admin()->id, $inactive->id, $deleted->id, 999999] as $id) {
            $this->actingAs($this->admin())->put(route('admin.intake.update', $this->slot()), [
                'mode' => 'assigned', 'recipient_user_id' => $id, 'revision' => 0,
            ])->assertSessionHasErrors('recipient_user_id');
        }
        $this->assertSame(0, $this->slot()->revision);
        $this->assertSame(0, AuditLog::where('action', 'academic.intake_updated')->count());
    }

    public function test_non_admins_cannot_read_or_change_intake_configuration(): void
    {
        foreach ([User::ROLE_STUDENT, User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO] as $role) {
            $user = User::where('role', $role)->firstOrFail();
            $this->actingAs($user)->get(route('admin.intake.index'))->assertForbidden();
            $this->put(route('admin.intake.update', $this->slot()), ['mode' => 'disabled', 'revision' => 0])->assertForbidden();
        }
        $this->assertSame(0, $this->slot()->revision);
    }

    public function test_stale_updates_and_missing_revisions_cannot_overwrite_an_assignment(): void
    {
        $slot = $this->slot();
        $this->assign($slot, $this->faculty());
        $this->put(route('admin.intake.update', $slot), ['mode' => 'disabled', 'revision' => 0])->assertSessionHasErrors('revision');
        $this->put(route('admin.intake.update', $slot), ['mode' => 'disabled'])->assertSessionHasErrors('revision');
        $this->assertSame('assigned', $slot->fresh()->mode);
        $this->assertSame(1, $slot->fresh()->revision);
        $this->assertSame(1, AuditLog::where('action', 'academic.intake_updated')->count());
    }

    public function test_disabled_intake_blocks_submission_until_admin_deliberately_restores_default(): void
    {
        $slot = $this->slot();
        $this->actingAs($this->admin())->put(route('admin.intake.update', $slot), ['mode' => 'disabled', 'revision' => 0])->assertSessionHasNoErrors();
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload())->assertSessionHasErrors('concern_description');
        $this->actingAs($this->admin())->put(route('admin.intake.update', $slot), ['mode' => 'single_eligible', 'revision' => 1, 'recipient_user_id' => $this->student()->id])->assertSessionHasNoErrors();
        $this->assertNull($slot->fresh()->recipient_user_id);
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload())->assertSessionHasNoErrors();
    }

    public function test_missing_configuration_fails_closed_and_forged_extra_fields_are_ignored(): void
    {
        $slot = $this->slot();
        $this->actingAs($this->admin())->put(route('admin.intake.update', $slot), [
            'mode' => 'disabled', 'revision' => 0, 'route_code' => 'dean', 'updated_by' => $this->student()->id,
        ])->assertSessionHasNoErrors();
        $this->assertSame('faculty_adviser', $slot->fresh()->route_code);
        $this->assertSame($this->admin()->id, $slot->fresh()->updated_by);
        $slot->delete();
        $this->actingAs($this->student())->post(route('student.requests.store'), $this->payload())->assertSessionHasErrors('concern_description');
    }

    public function test_legacy_resolver_uses_designated_intake_instead_of_client_selected_or_first_account(): void
    {
        $designated = $this->faculty();
        $this->assign($this->slot(), $designated);
        $request = new ConsultationRequest(['request_type' => 'general', 'student_id' => $this->student()->id, 'academic_term_id' => \App\Models\AcademicTerm::active()->sole()->id]);
        $request->setAttribute('student_selected_recipient_id', $this->admin()->id);
        $method = new ReflectionMethod(ConsultationRoutingService::class, 'resolveTarget');
        $result = $method->invoke(app(ConsultationRoutingService::class), $request);
        $this->assertSame($designated->id, $result['user']->id);
        $this->slot()->update(['mode' => 'disabled']);
        $this->expectException(ValidationException::class);
        $method->invoke(app(ConsultationRoutingService::class), $request);
    }
}
