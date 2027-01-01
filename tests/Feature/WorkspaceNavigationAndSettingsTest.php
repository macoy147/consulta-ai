<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\StudyLoad;
use App\Models\SystemNotification;
use App\Models\User;
use App\Services\ManagedAccountService;
use App\Services\NotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkspaceNavigationAndSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['authentication.require_verified_email' => false]);
    }

    public static function roleWorkspaces(): array
    {
        return [
            [User::ROLE_STUDENT, 'student.dashboard', ['Consultations', 'Schedule & Records', 'Workspace & Settings']],
            [User::ROLE_FACULTY, 'faculty.dashboard', ['Consultations', 'Scheduling', 'Academic & Reports', 'Workspace & Settings']],
            [User::ROLE_DEAN, 'dean.dashboard', ['Case Oversight', 'Analytics', 'Workspace & Settings']],
            [User::ROLE_GUIDANCE_SAO, 'guidance.dashboard', ['Support Cases', 'Analytics', 'Workspace & Settings']],
            [User::ROLE_ADMIN, 'admin.dashboard', ['Users & Access', 'Academic Operations', 'System & Settings']],
        ];
    }

    #[DataProvider('roleWorkspaces')]
    public function test_each_role_sidebar_renders_categories_collapse_toggle_settings_and_inline_guide(string $role, string $dashboardRoute, array $expectedCategories): void
    {
        $user = User::factory()->create([
            'role' => $role,
            'account_status' => 'active',
            'email_verified_at' => now(),
        ]);

        $response = $this->actingAs($user)
            ->get(route($dashboardRoute))
            ->assertOk()
            ->assertSee('images/consulta-logo.jpg')
            ->assertSee('rel="icon"', false)
            ->assertSee('favicon.ico')
            ->assertSee('sidebar-quickbar')
            ->assertSee('data-sidebar-collapse', false)
            ->assertSee('data-guide-trigger', false)
            ->assertSee('id="workspace-guide-overlay"', false)
            ->assertSee('Workspace guide')
            ->assertSee('data-notif-widget', false)
            ->assertSee('id="topbar-notif-popover"', false)
            ->assertSee('id="signout-confirm-modal"', false)
            ->assertSee(route('notifications.summary'))
            ->assertSee(route('settings.index'))
            ->assertDontSee('sidebar-settings-gear', false)
            ->assertDontSee('data-guide-target="nav-notifications"', false)
            ->assertDontSee(route('landing').'#walkthrough');

        foreach ($expectedCategories as $category) {
            $response->assertSee($category);
        }
    }

    public function test_settings_hub_renders_role_appropriate_tabs_and_blocks_guests_and_inactive_users(): void
    {
        $this->get(route('settings.index'))->assertRedirect(route('login'));

        $inactive = User::factory()->create(['role' => User::ROLE_STUDENT, 'account_status' => 'inactive']);
        $this->actingAs($inactive)->get(route('settings.index'))->assertRedirect(route('login'));

        $student = User::factory()->create(['role' => User::ROLE_STUDENT, 'account_status' => 'active']);
        $this->actingAs($student)
            ->get(route('settings.index'))
            ->assertOk()
            ->assertSee('<h1>Settings</h1>', false)
            ->assertSee('Profile &amp; account', false)
            ->assertSee('Sign-in &amp; security', false)
            ->assertSee('Notifications &amp; workspace', false)
            ->assertDontSee('id="settings-tab-scheduling"', false);

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $this->actingAs($admin)
            ->get(route('settings.index', ['tab' => 'scheduling']))
            ->assertOk()
            ->assertSee('id="settings-tab-scheduling"', false)
            ->assertSee('id="scheduling-policy-form"', false);
    }

    public function test_settings_preferences_updates_email_notifications_without_modifying_profile_fields(): void
    {
        $user = User::factory()->create([
            'name' => 'Original Student Name',
            'role' => User::ROLE_STUDENT,
            'account_status' => 'active',
            'notification_email_enabled' => true,
        ]);

        $this->actingAs($user)
            ->put(route('settings.preferences.update'), ['notification_email_enabled' => '0'])
            ->assertRedirect(route('settings.index', ['tab' => 'notifications']))
            ->assertSessionHas('success', 'Notification preferences saved.');

        $fresh = $user->fresh();
        $this->assertFalse((bool) $fresh->notification_email_enabled);
        $this->assertSame('Original Student Name', $fresh->name);
        $this->assertSame(User::ROLE_STUDENT, $fresh->role);
        $this->assertDatabaseHas('audit_logs', ['action' => 'account.profile_updated', 'subject_id' => $user->id]);
    }

    public function test_password_validation_error_selects_security_tab_in_settings_hub(): void
    {
        $user = User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'account_status' => 'active',
            'password' => 'CurrentPass123',
        ]);

        $this->actingAs($user)
            ->from(route('settings.index'))
            ->followingRedirects()
            ->put(route('profile.password.update'), [
                'current_password' => 'WrongPass123',
                'password' => 'NewPass123',
                'password_confirmation' => 'NewPass123',
            ])
            ->assertOk()
            ->assertSee('id="settings-tab-security"', false)
            ->assertSee('data-settings-tab="security" aria-selected="true"', false);
    }

    public function test_admin_account_updates_and_reactivation_appear_in_recipients_top_right_notifications(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $student = User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'account_status' => 'active',
            'institutional_id' => '20261234',
            'name' => 'Student Before Update',
        ]);

        $revision = app(ManagedAccountService::class)->revision($student);
        $this->actingAs($admin)
            ->put(route('admin.users.update', $student), [
                'account_revision' => $revision,
                'name' => 'Student After Update',
                'email' => $student->email,
                'institutional_id' => $student->institutional_id,
                'contact_number' => '09170001111',
            ])
            ->assertRedirect(route('admin.users.edit', $student));

        $this->flushSession();
        $student->refresh();
        $this->actingAs($student)
            ->getJson(route('notifications.summary'))
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.title', 'Account updated by administrator')
            ->assertJsonPath('items.0.is_read', false);

        $this->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Account updated by administrator')
            ->assertSee('1 unread');

        $notice = SystemNotification::visibleTo($student)->sole();
        $this->post(route('notifications.read', $notice))
            ->assertRedirect(route('settings.index', [], false));

        $this->getJson(route('notifications.summary'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }

    public function test_study_load_notifications_deliver_cleanly_between_student_and_admin_with_strict_isolation(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'account_status' => 'active']);
        $student = User::factory()->create(['role' => User::ROLE_STUDENT, 'account_status' => 'active']);
        $otherStudent = User::factory()->create(['role' => User::ROLE_STUDENT, 'account_status' => 'active']);
        $term = AcademicTerm::create([
            'term_name' => 'First Semester 2026-2027',
            'academic_year' => '2026-2027',
            'semester' => 'First Semester',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(4)->toDateString(),
            'is_active' => true,
        ]);
        $load = StudyLoad::create([
            'student_user_id' => $student->id,
            'academic_term_id' => $term->id,
            'program_code' => 'BSIT',
            'program_name' => 'BSIT',
            'year_level' => 'Third Year',
            'enrollment_status' => 'unverified',
            'enrollment_revision' => 1,
        ]);

        $notifications = app(NotificationService::class);
        $notifications->studyLoadSubmitted($load, 'sub-uuid-1');
        $notifications->studyLoadReviewed($load, 'sub-uuid-1', 'approved');

        $this->actingAs($admin)
            ->getJson(route('notifications.summary'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.title', 'Study-load submission awaiting review');

        $adminNotice = SystemNotification::visibleTo($admin)->sole();
        $this->post(route('notifications.read', $adminNotice))
            ->assertRedirect(route('admin.study-load.submissions.index', [], false));

        $this->flushSession();
        $this->actingAs($student)
            ->getJson(route('notifications.summary'))
            ->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('items.0.title', 'Study load verified');

        $studentNotice = SystemNotification::visibleTo($student)->sole();
        $this->post(route('notifications.read', $studentNotice))
            ->assertRedirect(route('student.study-load', [], false));

        $this->flushSession();
        $this->actingAs($otherStudent)
            ->getJson(route('notifications.summary'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);
    }
}
