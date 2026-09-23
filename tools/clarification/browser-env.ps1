$clarificationFixtureRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../../../../../.tmp/clarification-20260924/browser'))
$clarificationFixtureSlash = $clarificationFixtureRoot.Replace('\', '/')
if (-not $clarificationFixtureSlash.EndsWith('/.tmp/clarification-20260924/browser')) { throw 'Unexpected clarification fixture directory.' }
foreach ($clarificationFixtureDirectory in @('', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/bootstrap/cache', 'results')) {
    [System.IO.Directory]::CreateDirectory((Join-Path $clarificationFixtureRoot $clarificationFixtureDirectory)) | Out-Null
}
$clarificationFixtureKeyPath = Join-Path $clarificationFixtureRoot 'app-key.txt'
if (-not (Test-Path -LiteralPath $clarificationFixtureKeyPath)) {
    $clarificationFixtureKeyBytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Fill($clarificationFixtureKeyBytes)
    [System.IO.File]::WriteAllText($clarificationFixtureKeyPath, 'base64:' + [Convert]::ToBase64String($clarificationFixtureKeyBytes))
}
$clarificationFixtureDbPath = Join-Path $clarificationFixtureRoot 'database.sqlite'
if (-not (Test-Path -LiteralPath $clarificationFixtureDbPath)) { [System.IO.File]::WriteAllBytes($clarificationFixtureDbPath, [byte[]]@()) }
$env:CLARIFICATION_E2E_DISPOSABLE = '1'
$env:CLARIFICATION_E2E_FIXTURE = $clarificationFixtureRoot
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8379'
$env:APP_KEY = [System.IO.File]::ReadAllText($clarificationFixtureKeyPath)
$env:APP_PREVIOUS_KEYS = ''
$env:LARAVEL_STORAGE_PATH = Join-Path $clarificationFixtureRoot 'storage'
$env:VIEW_COMPILED_PATH = Join-Path $clarificationFixtureRoot 'storage/framework/views'
$clarificationFixtureCacheRoot = $clarificationFixtureSlash.Substring(2) + '/storage/bootstrap/cache/'
foreach ($clarificationFixtureCacheKind in @('CONFIG', 'ROUTES', 'EVENTS', 'PACKAGES', 'SERVICES')) {
    [System.Environment]::SetEnvironmentVariable('APP_' + $clarificationFixtureCacheKind + '_CACHE', $clarificationFixtureCacheRoot + $clarificationFixtureCacheKind.ToLower() + '.php', 'Process')
}
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $clarificationFixtureDbPath
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:CACHE_PREFIX = 'clarification-fixture-8379'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_clarification_fixture_8379'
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
