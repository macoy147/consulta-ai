$adviserFixtureRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../../../../../.tmp/adviser-20260924/browser'))
$adviserFixtureSlash = $adviserFixtureRoot.Replace('\', '/')
if (-not $adviserFixtureSlash.EndsWith('/.tmp/adviser-20260924/browser')) { throw 'Unexpected adviser fixture directory.' }
foreach ($adviserFixtureDirectory in @('', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/bootstrap/cache', 'results')) {
    [System.IO.Directory]::CreateDirectory((Join-Path $adviserFixtureRoot $adviserFixtureDirectory)) | Out-Null
}
$adviserFixtureKeyPath = Join-Path $adviserFixtureRoot 'app-key.txt'
if (-not (Test-Path -LiteralPath $adviserFixtureKeyPath)) {
    $adviserFixtureKeyBytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Fill($adviserFixtureKeyBytes)
    [System.IO.File]::WriteAllText($adviserFixtureKeyPath, 'base64:' + [Convert]::ToBase64String($adviserFixtureKeyBytes))
}
$adviserFixtureDbPath = Join-Path $adviserFixtureRoot 'database.sqlite'
if (-not (Test-Path -LiteralPath $adviserFixtureDbPath)) { [System.IO.File]::WriteAllBytes($adviserFixtureDbPath, [byte[]]@()) }
$env:ADVISER_E2E_DISPOSABLE = '1'
$env:ADVISER_E2E_FIXTURE = $adviserFixtureRoot
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8378'
$env:APP_KEY = [System.IO.File]::ReadAllText($adviserFixtureKeyPath)
$env:APP_PREVIOUS_KEYS = ''
$env:LARAVEL_STORAGE_PATH = Join-Path $adviserFixtureRoot 'storage'
$env:VIEW_COMPILED_PATH = Join-Path $adviserFixtureRoot 'storage/framework/views'
$adviserFixtureCacheRoot = $adviserFixtureSlash.Substring(2) + '/storage/bootstrap/cache/'
foreach ($adviserFixtureCacheKind in @('CONFIG', 'ROUTES', 'EVENTS', 'PACKAGES', 'SERVICES')) {
    [System.Environment]::SetEnvironmentVariable('APP_' + $adviserFixtureCacheKind + '_CACHE', $adviserFixtureCacheRoot + $adviserFixtureCacheKind.ToLower() + '.php', 'Process')
}
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $adviserFixtureDbPath
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:CACHE_PREFIX = 'adviser-fixture-8378'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_adviser_fixture_8378'
$env:SESSION_DOMAIN = ''
$env:SESSION_SECURE_COOKIE = 'false'
$env:MAIL_MAILER = 'array'
$env:AUTH_EMAIL_ENABLED = 'false'
$env:AUTH_REQUIRE_VERIFIED_EMAIL = 'false'
$env:QUEUE_CONNECTION = 'sync'
$env:CONCERN_AI_ENABLED = 'false'
$env:SESSION_SUMMARY_ENABLED = 'false'
$env:LOG_CHANNEL = 'single'
$env:BCRYPT_ROUNDS = '4'
