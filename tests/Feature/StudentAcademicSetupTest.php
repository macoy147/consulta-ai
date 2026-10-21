<?php

namespace Tests\Feature;

use App\Models\{AcademicTerm, StudyLoad, User};
use Carbon\Carbon;
use Illuminate\Support\Facades\{DB, Storage};
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class StudentAcademicSetupTest extends TestCase
{
    private User $student;
    private AcademicTerm $term;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('', DB::selectOne('PRAGMA database_list')->file);
        $this->artisan('migrate:fresh', ['--force' => true])->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-10-20 00:00:00', 'UTC'));
        config(['authentication.require_verified_email' => true, 'authentication.email_enabled' => false]);
        Storage::fake('local');
        $this->student = $this->user('student', '00123456');
        $this->term = AcademicTerm::create(['term_name' => 'Current fictional academic term',
            'academic_year' => '2026-2027', 'semester' => 'First Semester', 'start_date' => '2026-09-01',
            'end_date' => '2026-12-31', 'is_active' => true]);
        $this->actingAs($this->student);
    }

    private function user(string $role, string $id): User
    {
        $user = User::create(['name' => 'Example '.$id, 'email' => strtolower($id).'@example.test',
            'institutional_id' => $id, 'password' => 'password123', 'role' => $role,
            'account_status' => 'active']);
        $user->forceFill(['email_verified_at' => now()])->save();
        return $user;
    }

    private function load(?User $student = null, array $attributes = []): StudyLoad
    {
        return StudyLoad::create(array_replace(['student_user_id' => ($student ?? $this->student)->id,
            'academic_term_id' => $this->term->id, 'program_code' => 'BSIT', 'program_name' => 'Verified fictional program',
            'year_level' => '4', 'section_code' => 'Verified section A', 'enrollment_status' => 'officially_enrolled',
            'source_reference' => 'Private institutional source', 'verified_at' => now(), 'enrollment_revision' => 1], $attributes));
    }

    private function assertMissingAcademicLoad(): void
    {
        foreach (['student.dashboard', 'profile.edit'] as $route) {
            $this->get(route($route))->assertOk()->assertViewHas('academicStudyLoad', null)
                ->assertSee('Academic records')->assertSee('No verified study load')
                ->assertSee('href="'.route('student.study-load.ocr').'"', false)
                ->assertDontSee('View verified study load');
        }
        $this->get(route('verification.notice'))->assertOk()->assertViewHas('academicStudyLoad', null)
            ->assertSee('Upload study load')->assertDontSee('View verified study load');
    }

    public function test_verified_student_without_academic_records_can_continue_setup_and_use_general_request_form(): void
    {
        $this->assertMissingAcademicLoad();
        $this->get(route('student.requests.create'))->assertOk()->assertViewHas('studyLoad', null)
            ->assertSee('New consultation request')->assertSee('No specific subject');
        $this->assertDatabaseCount('study_loads', 0);
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_own_current_verified_load_supplies_academic_details_and_next_action(): void
    {
        $load = $this->load();
        $before = $load->fresh()->getAttributes();
        foreach (['student.dashboard', 'profile.edit'] as $route) {
            $this->get(route($route))->assertOk()
                ->assertViewHas('academicStudyLoad', fn ($value) => $value instanceof StudyLoad
                    && $value->id === $load->id && $value->student_user_id === $this->student->id
                    && $value->relationLoaded('term') && $value->term->id === $this->term->id)
                ->assertSee('Academic records')->assertSee('Current study load')
                ->assertSee($this->term->term_name)->assertSee($load->program_name)->assertSee($load->section_code)
                ->assertSee('Year level')->assertSee('View verified study load')->assertSee('Upload study load')
                ->assertDontSee('No verified study load')->assertDontSee($load->source_reference);
        }
        $this->get(route('verification.notice'))->assertOk()->assertViewHas('academicStudyLoad', fn ($value) => $value?->id === $load->id)
            ->assertSee('href="'.route('student.study-load').'"', false)->assertSee('View verified study load')
            ->assertDontSee('Upload study load');
        $this->assertSame($before, $load->fresh()->getAttributes());
        $this->assertDatabaseCount('student_profiles', 0);
    }

    public function test_another_students_verified_load_never_supplies_own_setup_state(): void
    {
        $other = $this->user('student', '00987654');
        $load = $this->load($other, ['program_name' => 'Other student private program', 'section_code' => 'Other section']);
        $this->assertMissingAcademicLoad();
        foreach (['student.dashboard', 'profile.edit', 'verification.notice'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee($load->program_name)->assertDontSee($other->email);
        }
    }

    public function test_profile_snapshot_and_private_ocr_draft_do_not_establish_verified_academic_state(): void
    {
        DB::table('student_profiles')->insert(['user_id' => $this->student->id, 'program_code' => 'OLD',
            'program_name' => 'Unverified snapshot marker', 'year_level' => '1', 'section_code' => 'Snapshot section',
            'student_status' => 'enrolled', 'created_at' => now(), 'updated_at' => now()]);
        $path = 'ocr/study-load/'.$this->student->id.'/draft.json';
        $contents = '{"fields":{"program":"PRIVATE-DRAFT-MARKER"},"verified":true}';
        Storage::disk('local')->put($path, $contents);
        $profile = (array) DB::table('student_profiles')->sole();
        $this->assertMissingAcademicLoad();
        foreach (['student.dashboard', 'profile.edit'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('Unverified snapshot marker')->assertDontSee('PRIVATE-DRAFT-MARKER');
        }
        $this->assertSame($profile, (array) DB::table('student_profiles')->sole());
        $this->assertSame($contents, Storage::disk('local')->get($path));
        $this->assertDatabaseCount('study_loads', 0);
    }

    #[DataProvider('ineligibleLoads')]
    public function test_noncurrent_or_unverified_loads_do_not_complete_setup(string $reason): void
    {
        $attributes = [];
        match ($reason) {
            'inactive_term' => $this->term->update(['is_active' => false]),
            'expired_term' => $this->term->update(['end_date' => '2026-10-19']),
            'future_term' => $this->term->update(['start_date' => '2026-10-21']),
            'unverified' => $attributes['verified_at'] = null,
            'not_enrolled' => $attributes['enrollment_status'] = 'pending',
        };
        $load = $this->load(attributes: $attributes);
        $before = $load->fresh()->getAttributes();
        $this->assertMissingAcademicLoad();
        $this->assertSame($before, $load->fresh()->getAttributes());
    }

    public static function ineligibleLoads(): array
    {
        return array_map(fn ($reason) => [$reason], ['inactive_term', 'expired_term', 'future_term', 'unverified', 'not_enrolled']);
    }

    public function test_overlapping_active_terms_do_not_claim_completed_setup_even_with_one_own_load(): void
    {
        $load = $this->load();
        AcademicTerm::create(['term_name' => 'Conflicting fictional term', 'academic_year' => '2026-2027',
            'semester' => 'Second Semester', 'start_date' => '2026-10-01', 'end_date' => '2026-12-31', 'is_active' => true]);
        $this->assertMissingAcademicLoad();
        $this->assertDatabaseCount('study_loads', 1);
        $this->assertNotNull($load->fresh()->verified_at);
    }

    #[DataProvider('otherRoles')]
    public function test_nonstudents_never_receive_student_academic_actions(string $role): void
    {
        $this->load();
        $other = $this->user($role, 'OTHER-'.$role);
        $this->actingAs($other);
        $dashboard = match ($role) {
            'faculty' => 'faculty.dashboard', 'dean' => 'dean.dashboard',
            'guidance_sao' => 'guidance.dashboard', 'admin' => 'admin.dashboard',
        };
        foreach ([$dashboard, 'profile.edit', 'verification.notice'] as $route) {
            $this->get(route($route))->assertOk()->assertDontSee('Current study load')
                ->assertDontSee('Upload study load')->assertDontSee('View verified study load')
                ->assertDontSee('Verified fictional program');
        }
    }

    public static function otherRoles(): array
    {
        return [['faculty'], ['dean'], ['guidance_sao'], ['admin']];
    }

    public function test_pending_email_notice_does_not_offer_upload_even_with_an_existing_verified_load(): void
    {
        $this->load();
        $this->student->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($this->student->fresh());
        $this->get(route('verification.notice'))->assertOk()->assertSee('Pending email verification')
            ->assertDontSee('Upload study load')->assertDontSee('View verified study load');
        $this->get(route('student.dashboard'))->assertRedirect(route('verification.notice'));
        $this->get(route('student.study-load.ocr'))->assertRedirect(route('verification.notice'));
        $this->get(route('profile.edit'))->assertOk()->assertSee('Not verified')
            ->assertSee('href="'.route('verification.notice').'"', false);
    }
}
