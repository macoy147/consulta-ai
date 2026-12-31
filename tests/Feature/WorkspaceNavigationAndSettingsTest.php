<?php

namespace Tests\Feature;

use App\Models\User;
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
            [User::ROLE_STUDENT, 'student.dashboard', ['Consultations', 'Schedule & Records', 'Updates & Settings']],
            [User::ROLE_FACULTY, 'faculty.dashboard', ['Consultations', 'Scheduling', 'Academic & Reports', 'Updates & Settings']],
            [User::ROLE_DEAN, 'dean.dashboard', ['Case Oversight', 'Analytics', 'Updates & Settings']],
            [User::ROLE_GUIDANCE_SAO, 'guidance.dashboard', ['Support Cases', 'Analytics', 'Updates & Settings']],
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
            ->assertSee('sidebar-quickbar')
            ->assertSee('data-sidebar-collapse', false)
            ->assertSee('data-guide-trigger', false)
            ->assertSee('id="workspace-guide-overlay"', false)
            ->assertSee('Workspace guide')
            ->assertSee(route('settings.index'))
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
}
