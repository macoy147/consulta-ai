<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class LocalStartupGuardTest extends TestCase
{
    #[DataProvider('configurations')]
    public function test_startup_validates_effective_local_configuration_without_mutating_a_database(
        array $overrides, string $expectedMessage, bool $sqliteUpgrade = false,
    ): void {
        $base = dirname(__DIR__, 2);
        $relative = '.tmp/local-startup-guard-tests/'.bin2hex(random_bytes(6));
        $scratch = $base.'/'.$relative;
        mkdir($scratch, 0700, true);
        $environment = [
            'APP_ENV' => 'testing', 'APP_KEY' => 'base64:'.base64_encode(str_repeat('g', 32)),
            'APP_PREVIOUS_KEYS' => '', 'DB_CONNECTION' => 'mysql', 'DB_URL' => '',
            // Port 1 is deliberately not the working MySQL listener.
            'DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'DB_DATABASE' => 'startup_fixture',
            'DB_USERNAME' => 'fixture', 'DB_PASSWORD' => 'PRIVATE_STARTUP_GUARD_SECRET',
            'SESSION_COOKIE' => 'consulta30_session', 'LARAVEL_STORAGE_PATH' => $base.'/storage',
            'APP_CONFIG_CACHE' => $relative.'/config.php', 'APP_PACKAGES_CACHE' => $relative.'/packages.php',
            'APP_SERVICES_CACHE' => $relative.'/services.php', 'APP_ROUTES_CACHE' => $relative.'/routes.php',
            'APP_EVENTS_CACHE' => $relative.'/events.php', 'LOG_CHANNEL' => 'stderr',
            ...$overrides,
        ];
        $script = ($sqliteUpgrade ? "define('CONSULTA_SQLITE_UPGRADE', true); " : '')
            ."require 'tools/verify-development.php';";
        $process = new Process([PHP_BINARY, '-r', $script], $base, $environment);
        $process->setTimeout(15);
        $process->run();
        $output = $process->getOutput().$process->getErrorOutput();
        $this->assertSame(1, $process->getExitCode(), $output);
        $this->assertStringContainsString($expectedMessage, $output);
        $this->assertStringNotContainsString('PRIVATE_STARTUP_GUARD_SECRET', $output);
        $this->assertSame([], glob($scratch.'/*.sqlite*'));
    }

    public static function configurations(): array
    {
        return [
            'configured MySQL reaches connection check' => [[], 'The configured local database is unavailable.'],
            'remote MySQL is refused before connection' => [['DB_HOST' => '198.51.100.1'], 'MySQL startup requires'],
            'missing database name is refused' => [['DB_DATABASE' => ''], 'MySQL startup requires'],
            'system schema is refused' => [['DB_DATABASE' => 'mysql'], 'System schemas are not allowed'],
            'effective URL host is checked' => [[
                'DB_URL' => 'mysql://fixture:PRIVATE_STARTUP_GUARD_SECRET@198.51.100.1:1/startup_fixture',
            ], 'MySQL startup requires'],
            'memory SQLite cannot become working database' => [[
                'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
            ], "SQLite must use this folder's existing"],
            'different session is refused' => [['SESSION_COOKIE' => 'different_application'], 'consulta30_session cookie'],
            'unsupported driver is refused' => [['DB_CONNECTION' => 'pgsql'], 'Startup supports'],
            'SQLite upgrade stays blocked on MySQL' => [[], 'This upgrade helper supports only', true],
        ];
    }
}
