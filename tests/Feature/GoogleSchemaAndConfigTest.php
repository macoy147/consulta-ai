<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AuditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class GoogleSchemaAndConfigTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }

    public function test_users_table_has_google_auth_columns_with_safe_defaults(): void
    {
        $user = User::factory()->create()->fresh();

        $this->assertTrue(Schema::hasColumns('users', [
            'google_sub',
            'google_avatar',
            'google_linked_at',
            'auth_provider',
            'has_local_password',
        ]));
        $this->assertNull($user->google_sub);
        $this->assertNull($user->google_avatar);
        $this->assertNull($user->google_linked_at);
        $this->assertSame('local', $user->auth_provider);
        $this->assertTrue($user->has_local_password);
        $this->assertFalse($user->hasGoogleLinked());
        $this->assertTrue($user->usesLocalPassword());
        $this->assertSame('Password', $user->authMethodLabel());
    }

    public function test_user_auth_method_labels_cover_google_and_hybrid_states(): void
    {
        $googleLinked = User::factory()->create();
        $googleLinked->forceFill([
            'google_sub' => 'sub-linked-1',
            'google_linked_at' => now(),
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $googlePending = User::factory()->create();
        $googlePending->forceFill([
            'google_sub' => null,
            'auth_provider' => 'google',
            'has_local_password' => false,
        ])->save();

        $hybrid = User::factory()->create();
        $hybrid->forceFill([
            'google_sub' => 'sub-hybrid-1',
            'google_linked_at' => now(),
            'auth_provider' => 'hybrid',
            'has_local_password' => true,
        ])->save();

        $this->assertTrue($googleLinked->fresh()->hasGoogleLinked());
        $this->assertFalse($googleLinked->fresh()->usesLocalPassword());
        $this->assertSame('Google', $googleLinked->fresh()->authMethodLabel());

        $this->assertFalse($googlePending->fresh()->hasGoogleLinked());
        $this->assertFalse($googlePending->fresh()->usesLocalPassword());
        $this->assertSame('Google · Awaiting sign-in', $googlePending->fresh()->authMethodLabel());

        $this->assertTrue($hybrid->fresh()->hasGoogleLinked());
        $this->assertTrue($hybrid->fresh()->usesLocalPassword());
        $this->assertSame('Google + Password', $hybrid->fresh()->authMethodLabel());
    }

    public function test_services_google_config_has_expected_structure(): void
    {
        $google = config('services.google');

        $this->assertIsArray($google);
        $this->assertArrayHasKey('enabled', $google);
        $this->assertArrayHasKey('client_id', $google);
        $this->assertArrayHasKey('client_secret', $google);
        $this->assertArrayHasKey('redirect', $google);
        $this->assertArrayHasKey('allowed_domains', $google);
        $this->assertIsBool($google['enabled']);
        $this->assertIsArray($google['allowed_domains']);
    }

    public function test_audit_service_accepts_google_actions_and_safe_facts(): void
    {
        $user = User::factory()->create();
        $audit = app(AuditService::class);

        $actions = [
            'account.registered_google',
            'account.google_linked',
            'account.google_login_rejected',
            'account.google_conflict',
            'account.google_domain_rejected',
        ];

        foreach ($actions as $action) {
            $log = $audit->log($action, $user, $user, [
                'auth_method' => 'google',
                'rejection_reason' => 'unverified_email',
                'email' => 'secret@example.test',
            ]);

            $this->assertSame($action, $log->action);
            $this->assertSame('google', $log->facts['auth_method']);
            $this->assertSame('unverified_email', $log->facts['rejection_reason']);
            $this->assertArrayNotHasKey('email', $log->facts);
        }
    }

    public function test_services_google_config_normalizes_domains_with_spaces_and_at_signs(): void
    {
        $snapshot = $_ENV['GOOGLE_ALLOWED_DOMAINS'] ?? null;
        $serverSnapshot = $_SERVER['GOOGLE_ALLOWED_DOMAINS'] ?? null;
        $envSnapshot = getenv('GOOGLE_ALLOWED_DOMAINS');

        try {
            $_ENV['GOOGLE_ALLOWED_DOMAINS'] = $_SERVER['GOOGLE_ALLOWED_DOMAINS'] = ' uclm.edu.ph, @Student.UCLM.EDU.PH , ,  @faculty.uclm.edu.ph ';
            putenv('GOOGLE_ALLOWED_DOMAINS= uclm.edu.ph, @Student.UCLM.EDU.PH , ,  @faculty.uclm.edu.ph ');

            $config = require base_path('config/services.php');
            $this->assertSame(
                ['uclm.edu.ph', 'student.uclm.edu.ph', 'faculty.uclm.edu.ph'],
                $config['google']['allowed_domains'],
            );
        } finally {
            if ($snapshot === null) {
                unset($_ENV['GOOGLE_ALLOWED_DOMAINS']);
            } else {
                $_ENV['GOOGLE_ALLOWED_DOMAINS'] = $snapshot;
            }
            if ($serverSnapshot === null) {
                unset($_SERVER['GOOGLE_ALLOWED_DOMAINS']);
            } else {
                $_SERVER['GOOGLE_ALLOWED_DOMAINS'] = $serverSnapshot;
            }
            putenv($envSnapshot === false ? 'GOOGLE_ALLOWED_DOMAINS' : 'GOOGLE_ALLOWED_DOMAINS='.$envSnapshot);
        }
    }

    public function test_google_migration_can_roll_back_cleanly(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'google_sub'));

        $this->artisan('migrate:rollback', ['--step' => 1])->assertExitCode(0);

        $this->assertFalse(Schema::hasColumn('users', 'google_sub'));
        $this->assertFalse(Schema::hasColumn('users', 'google_avatar'));
        $this->assertFalse(Schema::hasColumn('users', 'google_linked_at'));
        $this->assertFalse(Schema::hasColumn('users', 'auth_provider'));
        $this->assertFalse(Schema::hasColumn('users', 'has_local_password'));

        $this->artisan('migrate', ['--force' => true])->assertExitCode(0);
        $this->assertTrue(Schema::hasColumn('users', 'google_sub'));
    }
}
