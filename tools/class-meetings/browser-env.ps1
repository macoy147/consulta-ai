$classFixtureRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../../../../../.tmp/class-meetings-20260921/browser'))
$classFixtureSlash = $classFixtureRoot.Replace('\', '/')
if (-not $classFixtureSlash.EndsWith('/.tmp/class-meetings-20260921/browser')) { throw 'Unexpected fixture directory.' }
foreach ($classFixtureDirectory in @('', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/bootstrap/cache', 'results')) {
    [System.IO.Directory]::CreateDirectory((Join-Path $classFixtureRoot $classFixtureDirectory)) | Out-Null
}
$classFixtureKeyPath = Join-Path $classFixtureRoot 'app-key.txt'
if (-not (Test-Path -LiteralPath $classFixtureKeyPath)) {
    $classFixtureKeyBytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Fill($classFixtureKeyBytes)
    [System.IO.File]::WriteAllText($classFixtureKeyPath, 'base64:' + [Convert]::ToBase64String($classFixtureKeyBytes))
}
$classFixtureDbPath = Join-Path $classFixtureRoot 'database.sqlite'
if (-not (Test-Path -LiteralPath $classFixtureDbPath)) { [System.IO.File]::WriteAllBytes($classFixtureDbPath, [byte[]]@()) }
$env:CLASS_MEETINGS_E2E_DISPOSABLE = '1'
$env:CLASS_MEETINGS_E2E_FIXTURE = $classFixtureRoot
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8376'
$env:APP_KEY = [System.IO.File]::ReadAllText($classFixtureKeyPath)
$env:APP_PREVIOUS_KEYS = ''
$env:LARAVEL_STORAGE_PATH = Join-Path $classFixtureRoot 'storage'
$env:VIEW_COMPILED_PATH = Join-Path $classFixtureRoot 'storage/framework/views'
$classFixtureCacheRoot = $classFixtureSlash.Substring(2) + '/storage/bootstrap/cache/'
$env:APP_CONFIG_CACHE = $classFixtureCacheRoot + 'config.php'
$env:APP_ROUTES_CACHE = $classFixtureCacheRoot + 'routes.php'
$env:APP_PACKAGES_CACHE = $classFixtureCacheRoot + 'packages.php'
$env:APP_SERVICES_CACHE = $classFixtureCacheRoot + 'services.php'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $classFixtureDbPath
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:CACHE_PREFIX = 'class-meetings-fixture-8376'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_class_meetings_fixture_8376'
$env:SESSION_DOMAIN = ''
$env:SESSION_SECURE_COOKIE = 'false'
$env:MAIL_MAILER = 'array'
$env:AUTH_EMAIL_ENABLED = 'false'
$env:AUTH_REQUIRE_VERIFIED_EMAIL = 'false'
$env:QUEUE_CONNECTION = 'sync'
$env:CONCERN_AI_ENABLED = 'false'
$env:SESSION_SUMMARY_ENABLED = 'false'
$env:LOG_CHANNEL = 'single'
