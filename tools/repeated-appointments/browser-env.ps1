$repeatedFixtureRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../../../../../.tmp/repeated-browser-20260921'))
$repeatedFixtureSlash = $repeatedFixtureRoot.Replace('\', '/')
if (-not $repeatedFixtureSlash.EndsWith('/.tmp/repeated-browser-20260921')) { throw 'Unexpected fixture directory.' }
foreach ($repeatedDirectory in @('', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/bootstrap/cache', 'results')) {
    [System.IO.Directory]::CreateDirectory((Join-Path $repeatedFixtureRoot $repeatedDirectory)) | Out-Null
}
$repeatedKeyPath = Join-Path $repeatedFixtureRoot 'app-key.txt'
if (-not (Test-Path -LiteralPath $repeatedKeyPath)) {
    $repeatedKeyBytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Fill($repeatedKeyBytes)
    [System.IO.File]::WriteAllText($repeatedKeyPath, 'base64:' + [Convert]::ToBase64String($repeatedKeyBytes))
}
$repeatedDbPath = Join-Path $repeatedFixtureRoot 'database.sqlite'
if (-not (Test-Path -LiteralPath $repeatedDbPath)) { [System.IO.File]::WriteAllBytes($repeatedDbPath, [byte[]]@()) }
$env:REPEATED_E2E_DISPOSABLE = '1'
$env:REPEATED_E2E_FIXTURE = $repeatedFixtureRoot
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8375'
$env:APP_KEY = [System.IO.File]::ReadAllText($repeatedKeyPath)
$env:APP_PREVIOUS_KEYS = ''
$env:LARAVEL_STORAGE_PATH = Join-Path $repeatedFixtureRoot 'storage'
$env:VIEW_COMPILED_PATH = Join-Path $repeatedFixtureRoot 'storage/framework/views'
# Laravel recognizes leading slashes as absolute cache paths on Windows.
$repeatedCacheRoot = $repeatedFixtureSlash.Substring(2) + '/storage/bootstrap/cache/'
$env:APP_CONFIG_CACHE = $repeatedCacheRoot + 'config.php'
$env:APP_ROUTES_CACHE = $repeatedCacheRoot + 'routes.php'
$env:APP_PACKAGES_CACHE = $repeatedCacheRoot + 'packages.php'
$env:APP_SERVICES_CACHE = $repeatedCacheRoot + 'services.php'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $repeatedDbPath
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:CACHE_PREFIX = 'repeated-fixture-8375'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_repeated_fixture_8375'
$env:SESSION_DOMAIN = ''
$env:SESSION_SECURE_COOKIE = 'false'
$env:MAIL_MAILER = 'array'
$env:AUTH_EMAIL_ENABLED = 'false'
$env:AUTH_REQUIRE_VERIFIED_EMAIL = 'false'
$env:QUEUE_CONNECTION = 'sync'
$env:CONCERN_AI_ENABLED = 'false'
$env:SESSION_SUMMARY_ENABLED = 'false'
$env:LOG_CHANNEL = 'single'
