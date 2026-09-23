<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, AuditLog, StudentAdviserAssignment, User};
use Database\Seeders\ConsultaDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class StudentAdviserHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ConsultaDemoSeeder::class);
        $this->withCookie(config('session.cookie'), Str::random(40));
    }

    private function student(): User { return User::where('email', 'student@consulta.ai')->sole(); }
    private function admin(): User { return User::where('role', User::ROLE_ADMIN)->firstOrFail(); }
    private function faculty(): User { return User::where('email', 'faculty2@consulta.ai')->sole(); }
    private function term(): AcademicTerm { return AcademicTerm::where('is_active', true)->sole(); }
    private function url(): string { return route('admin.advisers.index', ['student_id' => $this->student()->id, 'term_id' => $this->term()->id]); }
    private function saveUrl(): string { return route('admin.advisers.save', ['student' => $this->student()->id, 'term' => $this->term()->id]); }
    private function payload(int $revision = 0): array { return ['mode' => 'assigned', 'faculty_user_id' => $this->faculty()->id, 'revision' => $revision]; }

    public function test_admin_can_navigate_assign_and_clear_without_changing_existing_consultations(): void
    {
        $before = [];
        foreach (['consultation_requests', 'consultation_cases', 'appointments', 'routing_decisions', 'study_loads', 'study_load_items'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        $this->actingAs($this->admin())->get(route('admin.academic.index'))->assertOk()->assertSee(route('admin.advisers.index'));
        $this->get(route('admin.intake.index'))->assertOk()->assertSee(route('admin.advisers.index'));
        $response = $this->get($this->url())->assertOk()->assertSee('student-adviser-form')->assertSee($this->student()->name);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->post($this->saveUrl(), $this->payload())->assertRedirect($this->url())->assertSessionHasNoErrors();
        $assignment = StudentAdviserAssignment::sole();
        $this->assertSame($this->faculty()->id, $assignment->faculty_user_id);
        $this->assertSame(1, $assignment->revision);
        $this->get($this->url())->assertOk()->assertSee('Updated by');
        $this->post($this->saveUrl(), ['mode' => 'global_default', 'revision' => 1, 'faculty_user_id' => $this->faculty()->id])
            ->assertRedirect($this->url())->assertSessionHasNoErrors();
        $this->assertNull($assignment->fresh()->faculty_user_id);
        $this->assertSame('global_default', $assignment->fresh()->mode);
        $this->assertSame(2, AuditLog::where('action', 'academic.adviser_updated')->count());
        foreach ($before as $table => $rows) $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table);
    }

    public function test_all_other_roles_and_guests_cannot_read_or_save_adviser_records(): void
    {
        $this->get($this->url())->assertRedirect(route('login'));
        foreach ([User::ROLE_STUDENT, User::ROLE_FACULTY, User::ROLE_DEAN, User::ROLE_GUIDANCE_SAO] as $role) {
            $this->actingAs(User::where('role', $role)->firstOrFail())->get($this->url())->assertForbidden();
            $this->post($this->saveUrl(), $this->payload())->assertForbidden();
        }
        $this->assertDatabaseCount('student_adviser_assignments', 0);
    }

    public function test_stale_form_cannot_replace_a_saved_assignment(): void
    {
        $this->actingAs($this->admin())->post($this->saveUrl(), $this->payload())->assertSessionHasNoErrors();
        $this->from($this->url())->post($this->saveUrl(), ['mode' => 'global_default', 'revision' => 0])->assertSessionHasErrors('revision');
        $this->assertSame('assigned', StudentAdviserAssignment::sole()->mode);
        $this->assertSame(1, AuditLog::where('action', 'academic.adviser_updated')->count());
    }

    public function test_historical_assignment_is_visible_but_cannot_be_rewritten(): void
    {
        $old = AcademicTerm::create(['term_name' => 'Historical fictional term', 'academic_year' => '2020-2021', 'semester' => 'First Semester',
            'start_date' => '2020-06-01', 'end_date' => '2020-10-01', 'is_active' => false]);
        $assignment = StudentAdviserAssignment::create(['student_user_id' => $this->student()->id, 'academic_term_id' => $old->id,
            'mode' => 'assigned', 'faculty_user_id' => $this->faculty()->id, 'revision' => 1]);
        $url = route('admin.advisers.index', ['student_id' => $this->student()->id, 'term_id' => $old->id]);
        $this->actingAs($this->admin())->get($url)->assertOk()->assertSee('Historical fictional term')->assertSee('<fieldset disabled', false);
        $this->from($url)->post(route('admin.advisers.save', ['student' => $this->student()->id, 'term' => $old->id]),
            ['mode' => 'global_default', 'revision' => 1])->assertSessionHasErrors('academic_term_id');
        $this->assertSame('assigned', $assignment->fresh()->mode);
    }

    public function test_unavailable_former_student_assignment_can_be_explicitly_cleared(): void
    {
        $this->actingAs($this->admin())->post($this->saveUrl(), $this->payload())->assertSessionHasNoErrors();
        $student = $this->student();
        $student->update(['account_status' => 'inactive']);
        $student->delete();
        $url = route('admin.advisers.index', ['student_id' => $student->id, 'term_id' => $this->term()->id]);
        $this->get($url)->assertOk()->assertSee('This student is unavailable.');
        $this->post(route('admin.advisers.save', ['student' => $student->id, 'term' => $this->term()->id]),
            ['mode' => 'global_default', 'revision' => 1])->assertSessionHasNoErrors();
        $this->assertSame('global_default', StudentAdviserAssignment::sole()->mode);
    }

    public function test_forged_identity_and_malformed_old_input_redisplay_without_writes(): void
    {
        $this->actingAs($this->admin());
        foreach (['student_user_id', 'academic_term_id', 'updated_by'] as $key) {
            $this->from($this->url())->post($this->saveUrl(), $this->payload() + [$key => 999])->assertSessionHasErrors($key);
        }
        $this->from($this->url())->post($this->saveUrl(), ['mode' => ['assigned'], 'revision' => ['wrong'], 'faculty_user_id' => ['wrong']])
            ->assertRedirect($this->url())->assertSessionHasErrors(['mode', 'revision']);
        $this->get($this->url())->assertOk()->assertSee('Please check:');
        $this->assertDatabaseCount('student_adviser_assignments', 0);
        $this->assertSame(0, AuditLog::where('action', 'academic.adviser_updated')->count());
    }

    public function test_disabled_intake_allows_roster_configuration_but_displays_channel_status(): void
    {
        DB::table('intake_routes')->where('route_code', 'faculty_adviser')->update(['mode' => 'disabled']);
        $this->actingAs($this->admin())->get($this->url())->assertOk()->assertSee('Faculty intake is unavailable.');
        $this->post($this->saveUrl(), $this->payload())->assertSessionHasNoErrors();
        $this->assertDatabaseCount('student_adviser_assignments', 1);
    }

    public function test_filtering_and_missing_records_do_not_open_unrelated_account_editor(): void
    {
        $this->actingAs($this->admin())->get(route('admin.advisers.index', ['student_id' => $this->faculty()->id]))->assertNotFound();
        $this->get(route('admin.advisers.index', ['term_id' => 999999]))->assertNotFound();
        $this->getJson(route('admin.advisers.index', ['student_id' => ['bad']]))->assertUnprocessable();
        $this->get(route('admin.advisers.index', ['search' => '<script>unsafe</script>']))->assertOk()
            ->assertDontSee('<script>unsafe</script>', false)->assertSee('&lt;script&gt;unsafe&lt;/script&gt;', false);
    }
}
