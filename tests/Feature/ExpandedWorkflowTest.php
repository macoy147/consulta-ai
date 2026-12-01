<?php

namespace Tests\Feature;

use App\Models\ConsultationCase;
use App\Models\Referral;
use App\Models\User;
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpandedWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
    }

    public function test_non_ai_case_workspaces_render_for_the_five_role_structure(): void
    {
        $student = User::where('email', 'student@consulta.ai')->firstOrFail();
        $faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        $dean = User::where('email', 'dean@consulta.ai')->firstOrFail();
        $guidance = User::where('email', 'guidance@consulta.ai')->firstOrFail();
        $admin = User::where('email', 'admin@consulta.ai')->firstOrFail();

        $this->actingAs($student)->get(route('student.cases.index'))->assertOk();
        $this->actingAs($faculty)->get(route('faculty.cases.index'))->assertOk();
        $this->actingAs($faculty)->get(route('faculty.referrals.index'))->assertOk();
        $this->actingAs($faculty)->get(route('faculty.reports.index'))->assertOk();
        $this->actingAs($dean)->get(route('dean.cases.index'))->assertOk();
        $this->actingAs($dean)->get(route('dean.referrals.index'))->assertOk();
        $this->actingAs($guidance)->get(route('guidance.cases.index'))->assertOk();
        $this->actingAs($guidance)->get(route('guidance.referrals.index'))->assertOk();
        $this->actingAs($admin)->get(route('admin.reports.index'))->assertOk();
    }

    public function test_authorized_roles_can_document_monitor_and_refer_a_case(): void
    {
        $student = User::where('email', 'student@consulta.ai')->firstOrFail();
        $faculty = User::where('email', 'faculty@consulta.ai')->firstOrFail();
        $dean = User::where('email', 'dean@consulta.ai')->firstOrFail();
        $case = ConsultationCase::where('case_number', 'CASE-DEMO-001')->firstOrFail();
        $this->approveIntakeFixture($case->request);

        $this->actingAs($faculty)->post(route('workflow.cases.notes.store', $case), [
            'note_type' => 'consultation',
            'visibility_scope' => 'case_team',
            'title' => 'Initial consultation',
            'content' => 'Faculty documented the consultation discussion and agreed follow-up steps.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('case_notes', ['consultation_case_id' => $case->id, 'note_type' => 'consultation']);

        $this->actingAs($faculty)->patch(route('workflow.cases.update', $case), [
            'current_appointment_id' => $case->fresh()->current_appointment_id ?? 0, 'appointment_revision' => $case->fresh()->appointment?->revision ?? 0,
            'case_status' => 'in_progress',
            'resolution_summary' => 'Follow-up is required after the consultation.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('in_progress', $case->fresh()->case_status);

        $this->actingAs($faculty)->post(route('workflow.cases.referrals.store', $case), [
            'target_role' => User::ROLE_DEAN,
            'target_user_id' => $dean->id,
            'target_office' => 'Computing Studies Dean\'s Office',
            'reason' => 'The case requires department-level academic intervention.',
            'minimum_necessary_summary' => 'Student needs authorized academic intervention related to the consultation concern.',
        ])->assertSessionHasNoErrors();
        $referral = Referral::where('consultation_case_id', $case->id)->firstOrFail();
        $this->assertSame('referred', $case->fresh()->case_status);

        $this->actingAs($dean)->patch(route('workflow.referrals.update', $referral), ['status' => 'accepted'])->assertSessionHasNoErrors();
        $this->assertSame('accepted', $referral->fresh()->status);
        $this->actingAs($student)->get(route('student.cases.show', $case))->assertOk();
    }
}
