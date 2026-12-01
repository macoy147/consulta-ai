<?php

namespace Tests\Feature;

use App\Models\CaseNote;
use App\Models\ConcernCategory;
use App\Models\ConsultationCase;
use App\Models\ConsultationRequest;
use App\Models\Referral;
use App\Models\User;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CaseAccessTest extends TestCase
{
    use RefreshDatabase;

    private User $student;
    private User $faculty;
    private User $dean;
    private User $guidance;
    private User $admin;
    private ConsultationCase $case;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        foreach (['student', 'faculty', 'dean', 'guidance', 'admin'] as $role) {
            $this->{$role} = User::where('email', $role.'@consulta.ai')->firstOrFail();
        }
        $this->case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($this->case->request);
    }

    public function test_student_sees_only_own_case_and_explicit_student_visible_notes(): void
    {
        $this->note($this->case, $this->faculty, 'student_visible', 'StudentSharedMarker');
        $this->note($this->case, $this->faculty, 'case_team', 'AcademicInternalMarker');
        $this->note($this->case, $this->faculty, 'restricted', 'PrivateFacultyMarker');
        $this->note($this->case, $this->guidance, 'case_team', 'CounselingInternalMarker');
        $this->referral($this->case, $this->faculty, $this->guidance);

        $this->actingAs($this->student)->get(route('student.cases.show', $this->case))
            ->assertOk()->assertSee('StudentSharedMarker')->assertDontSee('AcademicInternalMarker')
            ->assertDontSee('PrivateFacultyMarker')->assertDontSee('CounselingInternalMarker')
            ->assertDontSee('ReferralReasonMarker')->assertDontSee('SharedReferralSummaryMarker')
            ->assertDontSee('Save documentation')->assertDontSee('Update case');

        $other = User::where('email', 'student2@consulta.ai')->firstOrFail();
        $this->actingAs($other)->get(route('student.cases.index'))->assertOk()->assertDontSee($this->case->case_number);
        $this->get(route('student.cases.show', $this->case))->assertForbidden();
        $this->assertWritesForbidden($this->student, $this->case);
    }

    public function test_faculty_scope_excludes_other_assignments_and_welfare_even_when_legacy_assignment_is_wrong(): void
    {
        $otherFaculty = User::where('email', 'faculty2@consulta.ai')->firstOrFail();
        $otherCase = $this->makeCase($otherFaculty);
        $welfare = $this->makeCase($this->faculty, true);
        $this->actingAs($this->faculty)->get(route('faculty.cases.index'))->assertOk()
            ->assertSee($this->case->case_number)->assertDontSee($otherCase->case_number)->assertDontSee($welfare->case_number);
        $this->get(route('faculty.cases.show', $this->case))->assertOk()->assertSee('Save documentation');
        foreach ([$otherCase, $welfare] as $forbidden) {
            $this->get(route('faculty.cases.show', $forbidden))->assertForbidden();
            $this->assertWritesForbidden($this->faculty, $forbidden);
        }
    }

    public function test_dean_has_department_scoped_academic_access_without_private_or_counseling_notes(): void
    {
        $otherFaculty = User::where('email', 'faculty3@consulta.ai')->firstOrFail();
        $otherDepartment = $this->makeCase($otherFaculty);
        $counseling = $this->makeCase($this->guidance, true);
        $misclassified = $this->makeCase($this->faculty, true);
        $this->note($this->case, $this->faculty, 'case_team', 'AcademicTeamMarker');
        $this->note($this->case, $this->faculty, 'restricted', 'PrivateFacultyMarker');
        $this->note($this->case, $this->guidance, 'case_team', 'GuidanceTeamMarker');

        $this->actingAs($this->dean)->get(route('dean.cases.show', $this->case))->assertOk()
            ->assertSee('AcademicTeamMarker')->assertDontSee('PrivateFacultyMarker')->assertDontSee('GuidanceTeamMarker');
        $this->get(route('dean.cases.index'))->assertOk()->assertSee($this->case->case_number)
            ->assertDontSee($otherDepartment->case_number)->assertDontSee($counseling->case_number)->assertDontSee($misclassified->case_number);
        $this->get(route('dean.reports.index'))->assertOk()->assertDontSee($counseling->request->concern_title);
        foreach ([$otherDepartment, $counseling, $misclassified] as $forbidden) {
            $this->get(route('dean.cases.show', $forbidden))->assertForbidden();
            $this->assertWritesForbidden($this->dean, $forbidden);
        }
    }

    public function test_guidance_cannot_open_list_report_or_write_an_unrelated_case(): void
    {
        $otherGuidance = $this->staff(User::ROLE_GUIDANCE_SAO);
        $assigned = $this->makeCase($this->guidance, true);
        $unrelated = $this->makeCase($otherGuidance, true);
        $this->actingAs($this->guidance)->get(route('guidance.cases.show', $assigned))->assertOk();
        $this->get(route('guidance.cases.index'))->assertOk()->assertSee($assigned->case_number)
            ->assertDontSee($unrelated->case_number)->assertDontSee($this->case->case_number);
        $this->get(route('guidance.reports.index'))->assertOk()->assertDontSee($unrelated->request->concern_title);
        $this->get(route('guidance.cases.show', $unrelated))->assertForbidden();
        $this->get(route('guidance.cases.show', $this->case))->assertForbidden();
        $this->assertWritesForbidden($this->guidance, $unrelated);
    }

    public function test_counseling_referral_to_dean_shares_only_summary_and_not_the_original_case(): void
    {
        $counseling = $this->makeCase($this->guidance, true);
        $counseling->update(['resolution_summary' => 'ConfidentialResolutionMarker']);
        $this->note($counseling, $this->guidance, 'case_team', 'ConfidentialCounselingNoteMarker');
        $referral = $this->referral($counseling, $this->guidance, $this->dean);
        $this->actingAs($this->dean)->get(route('dean.cases.show', $counseling))->assertOk()
            ->assertSee('SharedReferralSummaryMarker')->assertSee('Referral context')
            ->assertDontSee($counseling->request->concern_title)->assertDontSee($counseling->request->concern_description)
            ->assertDontSee('ConfidentialCounselingNoteMarker')->assertDontSee('ConfidentialResolutionMarker')
            ->assertDontSee('Save documentation')->assertDontSee('Update case');
        $this->get(route('dean.cases.index'))->assertOk()->assertSee($counseling->case_number)->assertDontSee($counseling->request->concern_title);
        $this->get(route('dean.cases.index', ['search' => $counseling->request->concern_title]))->assertOk()->assertDontSee($counseling->case_number);
        $this->get(route('dean.reports.index'))->assertOk()->assertDontSee($counseling->request->concern_title);
        $this->postJson(route('workflow.cases.notes.store', $counseling), $this->notePayload())->assertForbidden();
        $this->patchJson(route('workflow.referrals.update', $referral), ['status' => 'accepted'])->assertRedirect();
        $this->postJson(route('workflow.cases.notes.store', $counseling), $this->notePayload())->assertRedirect();
        $this->patchJson(route('workflow.cases.update', $counseling), ['current_appointment_id' => $counseling->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $counseling->fresh()->appointment?->revision ?? 0, 'case_status' => 'resolved'])->assertForbidden();
        $this->assertSame('open', $counseling->fresh()->case_status);
    }

    public function test_named_referral_does_not_grant_access_to_another_person_with_the_same_role(): void
    {
        $otherGuidance = $this->staff(User::ROLE_GUIDANCE_SAO);
        $referral = $this->referral($this->case, $this->faculty, $this->guidance);
        $this->actingAs($otherGuidance)->get(route('guidance.referrals.index'))->assertOk()->assertDontSee($referral->referral_number);
        $this->get(route('guidance.cases.index'))->assertOk()->assertDontSee($this->case->case_number);
        $this->get(route('guidance.cases.show', $this->case))->assertForbidden();
        $this->patchJson(route('workflow.referrals.update', $referral), ['status' => 'accepted'])->assertForbidden();
        $this->assertWritesForbidden($otherGuidance, $this->case);
    }

    public function test_accepted_referral_notes_stay_with_their_office_and_restricted_notes_with_their_author(): void
    {
        $referral = $this->referral($this->case, $this->faculty, $this->guidance);
        $this->actingAs($this->guidance)->patchJson(route('workflow.referrals.update', $referral), ['status' => 'accepted'])->assertRedirect();
        $this->postJson(route('workflow.cases.notes.store', $this->case), $this->notePayload() + ['title' => 'SupportOfficeNote'])->assertRedirect();
        $this->note($this->case, $this->faculty, 'case_team', 'AcademicOnlyMarker');
        $this->note($this->case, $this->guidance, 'restricted', 'AuthorOnlyMarker');
        $this->note($this->case, $this->guidance, 'student_visible', 'SharedWithStudentMarker');
        $this->get(route('guidance.cases.show', $this->case))->assertOk()->assertSee('SupportOfficeNote')
            ->assertSee('AuthorOnlyMarker')->assertDontSee('AcademicOnlyMarker');
        $this->actingAs($this->faculty)->get(route('faculty.cases.show', $this->case))->assertOk()
            ->assertSee('AcademicOnlyMarker')->assertDontSee('SupportOfficeNote')->assertDontSee('AuthorOnlyMarker')->assertDontSee('SharedWithStudentMarker');
        $this->actingAs($this->student)->get(route('student.cases.show', $this->case))->assertOk()
            ->assertSee('SharedWithStudentMarker')->assertDontSee('SupportOfficeNote')->assertDontSee('AuthorOnlyMarker');
        $this->actingAs($this->guidance)->patchJson(route('workflow.cases.update', $this->case), ['current_appointment_id' => $this->case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $this->case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed'])->assertForbidden();
    }

    public function test_admin_receives_aggregate_reports_and_cannot_make_case_or_referral_decisions(): void
    {
        $referral = $this->referral($this->case, $this->faculty, $this->guidance);
        $this->actingAs($this->admin)->get(route('admin.reports.index'))->assertOk()
            ->assertSee('Consultation cases')->assertDontSee($this->case->case_number)
            ->assertDontSee($this->case->request->concern_title)->assertDontSee($this->student->name);
        $this->get(route('dean.cases.show', $this->case))->assertForbidden();
        $this->assertWritesForbidden($this->admin, $this->case);
        $this->patchJson(route('workflow.referrals.update', $referral), ['status' => 'accepted'])->assertForbidden();
    }

    public function test_accepting_a_limited_referral_never_exposes_another_recipients_notes(): void
    {
        $other = $this->staff(User::ROLE_GUIDANCE_SAO);
        foreach ([$this->guidance, $other] as $recipient) {
            $referral = $this->referral($this->case, $this->faculty, $recipient);
            $referral->update(['status' => 'accepted']);
        }
        $this->note($this->case, $other, 'case_team', 'AnotherRecipientPrivateContext');
        $this->actingAs($this->guidance)->get(route('guidance.cases.show', $this->case))->assertOk()->assertDontSee('AnotherRecipientPrivateContext');

        $outsideDean = $this->staff(User::ROLE_DEAN);
        $this->referral($this->case, $this->faculty, $outsideDean)->update(['status' => 'accepted']);
        $this->note($this->case, $this->faculty, 'case_team', 'OriginalDepartmentPrivateContext');
        $this->flushSession(); // A different recipient uses an independent authenticated session.
        $this->actingAs($outsideDean)->get(route('dean.cases.show', $this->case))->assertOk()->assertSee('SharedReferralSummaryMarker')->assertDontSee('OriginalDepartmentPrivateContext');
    }

    public function test_new_referrals_require_an_active_named_recipient_matching_the_target_role(): void
    {
        $url = route('workflow.cases.referrals.store', $this->case);
        $payload = $this->referralPayload();
        $this->actingAs($this->faculty)->postJson($url, array_diff_key($payload, ['target_user_id' => true]))->assertRedirect()->assertSessionHasErrors('target_user_id');
        $this->postJson($url, array_replace($payload, ['target_user_id' => $this->admin->id]))->assertRedirect()->assertSessionHasErrors();
        $this->postJson($url, array_replace($payload, ['target_role' => User::ROLE_GUIDANCE_SAO]))->assertRedirect()->assertSessionHasErrors();
        $this->dean->update(['account_status' => 'inactive']);
        $this->postJson($url, $payload)->assertRedirect()->assertSessionHasErrors();
        $this->dean->update(['account_status' => 'active']);
        $this->postJson($url, $payload)->assertRedirect();
        $this->assertDatabaseHas('referrals', ['consultation_case_id' => $this->case->id, 'target_user_id' => $this->dean->id, 'status' => 'pending']);
    }

    public function test_legacy_unassigned_referral_is_claimed_by_one_recipient_and_terminal_states_stay_closed(): void
    {
        $referral = $this->referral($this->case, $this->faculty, $this->guidance);
        $referral->update(['target_user_id' => null]);
        $otherGuidance = $this->staff(User::ROLE_GUIDANCE_SAO);
        $url = route('workflow.referrals.update', $referral);
        $this->actingAs($this->guidance)->patchJson($url, ['status' => 'resolved'])->assertRedirect()->assertSessionHasErrors();
        $this->assertNull($referral->fresh()->target_user_id);
        $this->patchJson($url, ['status' => 'accepted'])->assertRedirect();
        $this->assertSame($this->guidance->id, $referral->fresh()->target_user_id);
        $this->flushSession();
        $this->actingAs($otherGuidance)->patchJson($url, ['status' => 'in_progress'])->assertForbidden();
        $this->get(route('guidance.cases.show', $this->case))->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->guidance)->patchJson($url, ['status' => 'in_progress'])->assertRedirect();
        $this->patchJson($url, ['status' => 'resolved'])->assertRedirect();
        $this->patchJson($url, ['status' => 'pending'])->assertRedirect()->assertSessionHasErrors();
        $this->postJson(route('workflow.cases.notes.store', $this->case), $this->notePayload())->assertForbidden();
        $this->assertNotNull($referral->fresh()->resolved_at);
    }

    private function assertWritesForbidden(User $user, ConsultationCase $case): void
    {
        $this->actingAs($user)->postJson(route('workflow.cases.notes.store', $case), $this->notePayload())->assertForbidden();
        $this->patchJson(route('workflow.cases.update', $case), ['current_appointment_id' => $case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $case->fresh()->appointment?->revision ?? 0, 'case_status' => 'closed'])->assertForbidden();
        $this->postJson(route('workflow.cases.referrals.store', $case), $this->referralPayload())->assertForbidden();
    }

    private function notePayload(): array
    {
        return ['note_type' => 'consultation', 'visibility_scope' => 'case_team', 'content' => 'A private office follow-up note.'];
    }

    private function referralPayload(): array
    {
        return ['target_role' => User::ROLE_DEAN, 'target_user_id' => $this->dean->id, 'reason' => 'Academic policy assistance.', 'minimum_necessary_summary' => 'Student requests a policy review.'];
    }

    private function note(ConsultationCase $case, User $author, string $visibility, string $content): void
    {
        CaseNote::create(['consultation_case_id' => $case->id, 'author_user_id' => $author->id, 'note_type' => 'general', 'visibility_scope' => $visibility, 'content' => $content]);
    }

    private function referral(ConsultationCase $case, User $sender, User $recipient): Referral
    {
        return Referral::create(['referral_number' => 'RF-ACCESS-'.(++$this->sequence), 'consultation_case_id' => $case->id,
            'referred_by' => $sender->id, 'target_role' => $recipient->role, 'target_user_id' => $recipient->id,
            'reason' => 'ReferralReasonMarker', 'minimum_necessary_summary' => 'SharedReferralSummaryMarker', 'status' => 'pending', 'referred_at' => now()]);
    }

    private function staff(string $role): User
    {
        $id = ++$this->sequence;
        return User::create(['institutional_id' => 'ACCESS-'.$id, 'name' => 'Fictional Staff '.$id, 'email' => 'staff'.$id.'@example.test',
            'password' => 'test-password123', 'role' => $role, 'account_status' => 'active', 'department_name' => 'Other Department']);
    }

    private function makeCase(User $owner, bool $welfare = false): ConsultationCase
    {
        $id = ++$this->sequence;
        $request = ConsultationRequest::firstOrFail()->replicate();
        $request->forceFill(['request_number' => 'CR-ACCESS-'.$id, 'assigned_faculty_id' => $owner->isFaculty() ? $owner->id : null,
            'concern_category_id' => ConcernCategory::where('category_code', $welfare ? 'student_welfare' : 'academic_advising')->value('id'),
            'concern_title' => 'PrivateConcernTitleMarker'.$id, 'concern_description' => 'PrivateConcernDescriptionMarker'.$id])->save();

        return ConsultationCase::create(['case_number' => 'CASE-ACCESS-'.$id, 'consultation_request_id' => $request->id,
            'student_id' => $this->student->id, 'assigned_user_id' => $owner->id, 'assigned_role' => $owner->role,
            'case_status' => 'open', 'priority' => 'Normal', 'opened_at' => now()]);
    }
}
