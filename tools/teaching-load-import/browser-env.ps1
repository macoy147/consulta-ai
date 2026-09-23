$facultyImportFixtureRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../../../../../.tmp/faculty-import-acceptance-20260924/browser'))
$facultyImportFixtureSlash = $facultyImportFixtureRoot.Replace('\', '/')
if (-not $facultyImportFixtureSlash.EndsWith('/.tmp/faculty-import-acceptance-20260924/browser')) { throw 'Unexpected faculty-import fixture directory.' }
foreach ($facultyImportFixtureDirectory in @('', 'source', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/bootstrap/cache', 'results')) {
    [System.IO.Directory]::CreateDirectory((Join-Path $facultyImportFixtureRoot $facultyImportFixtureDirectory)) | Out-Null
}
$facultyImportFixtureExpectedPath = Join-Path $facultyImportFixtureRoot 'expected.json'
if (-not (Test-Path -LiteralPath $facultyImportFixtureExpectedPath)) {
    Copy-Item -LiteralPath (Join-Path $PSScriptRoot 'source-fixture.json') -Destination $facultyImportFixtureExpectedPath
}
$facultyImportFixtureKeyPath = Join-Path $facultyImportFixtureRoot 'app-key.txt'
if (-not (Test-Path -LiteralPath $facultyImportFixtureKeyPath)) {
    $facultyImportFixtureKeyBytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Fill($facultyImportFixtureKeyBytes)
    [System.IO.File]::WriteAllText($facultyImportFixtureKeyPath, 'base64:' + [Convert]::ToBase64String($facultyImportFixtureKeyBytes))
}
$facultyImportFixtureDbPath = Join-Path $facultyImportFixtureRoot 'database.sqlite'
if (-not (Test-Path -LiteralPath $facultyImportFixtureDbPath)) { [System.IO.File]::WriteAllBytes($facultyImportFixtureDbPath, [byte[]]@()) }
$env:FACULTY_IMPORT_E2E_DISPOSABLE = '1'
$env:FACULTY_IMPORT_E2E_FIXTURE = $facultyImportFixtureRoot
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8380'
$env:APP_KEY = [System.IO.File]::ReadAllText($facultyImportFixtureKeyPath)
$env:APP_PREVIOUS_KEYS = ''
$env:LARAVEL_STORAGE_PATH = Join-Path $facultyImportFixtureRoot 'storage'
$env:VIEW_COMPILED_PATH = Join-Path $facultyImportFixtureRoot 'storage/framework/views'
$facultyImportFixtureCacheRoot = $facultyImportFixtureSlash.Substring(2) + '/storage/bootstrap/cache/'
foreach ($facultyImportFixtureCacheKind in @('CONFIG', 'ROUTES', 'EVENTS', 'PACKAGES', 'SERVICES')) {
    [System.Environment]::SetEnvironmentVariable('APP_' + $facultyImportFixtureCacheKind + '_CACHE', $facultyImportFixtureCacheRoot + $facultyImportFixtureCacheKind.ToLower() + '.php', 'Process')
}
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $facultyImportFixtureDbPath
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:CACHE_PREFIX = 'faculty-import-fixture-8380'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_faculty_import_fixture_8380'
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
