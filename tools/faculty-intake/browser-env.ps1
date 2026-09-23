$facultyIntakeFixtureRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../../../../../.tmp/faculty-intake-20260924/browser/fixture'))
$facultyIntakeFixtureSlash = $facultyIntakeFixtureRoot.Replace('\', '/')
if (-not $facultyIntakeFixtureSlash.EndsWith('/.tmp/faculty-intake-20260924/browser/fixture')) { throw 'Unexpected faculty_intake fixture directory.' }
foreach ($facultyIntakeFixtureDirectory in @('', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/bootstrap/cache', 'results')) {
    [System.IO.Directory]::CreateDirectory((Join-Path $facultyIntakeFixtureRoot $facultyIntakeFixtureDirectory)) | Out-Null
}
$facultyIntakeFixtureKeyPath = Join-Path $facultyIntakeFixtureRoot 'app-key.txt'
if (-not (Test-Path -LiteralPath $facultyIntakeFixtureKeyPath)) {
    $facultyIntakeFixtureKeyBytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Fill($facultyIntakeFixtureKeyBytes)
    [System.IO.File]::WriteAllText($facultyIntakeFixtureKeyPath, 'base64:' + [Convert]::ToBase64String($facultyIntakeFixtureKeyBytes))
}
$facultyIntakeFixtureDbPath = Join-Path $facultyIntakeFixtureRoot 'database.sqlite'
if (-not (Test-Path -LiteralPath $facultyIntakeFixtureDbPath)) { [System.IO.File]::WriteAllBytes($facultyIntakeFixtureDbPath, [byte[]]@()) }
$env:FACULTY_INTAKE_E2E_DISPOSABLE = '1'
$env:FACULTY_INTAKE_E2E_FIXTURE = $facultyIntakeFixtureRoot
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8381'
$env:APP_KEY = [System.IO.File]::ReadAllText($facultyIntakeFixtureKeyPath)
$env:APP_PREVIOUS_KEYS = ''
$env:LARAVEL_STORAGE_PATH = Join-Path $facultyIntakeFixtureRoot 'storage'
$env:VIEW_COMPILED_PATH = Join-Path $facultyIntakeFixtureRoot 'storage/framework/views'
$facultyIntakeFixtureCacheRoot = $facultyIntakeFixtureSlash.Substring(2) + '/storage/bootstrap/cache/'
foreach ($facultyIntakeFixtureCacheKind in @('CONFIG', 'ROUTES', 'EVENTS', 'PACKAGES', 'SERVICES')) {
    [System.Environment]::SetEnvironmentVariable('APP_' + $facultyIntakeFixtureCacheKind + '_CACHE', $facultyIntakeFixtureCacheRoot + $facultyIntakeFixtureCacheKind.ToLower() + '.php', 'Process')
}
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $facultyIntakeFixtureDbPath
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:CACHE_PREFIX = 'faculty_intake-fixture-8381'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_faculty_intake_fixture_8381'
$env:SESSION_DOMAIN = ''
$env:SESSION_SECURE_COOKIE = 'false'
$env:MAIL_MAILER = 'array'
$env:AUTH_EMAIL_ENABLED = 'false'
$env:AUTH_REQUIRE_VERIFIED_EMAIL = 'false'
$env:QUEUE_CONNECTION = 'sync'
$facultyIntakeApp = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../..'))
$env:FACULTY_INTAKE_E2E_APP = $facultyIntakeApp
$env:CONCERN_AI_ENABLED = 'true'
$env:CONCERN_AI_PYTHON = Join-Path $facultyIntakeApp 'storage/ai/trocr/venv/Scripts/python.exe'
$env:CONCERN_AI_MODEL_DIRECTORY = Join-Path $facultyIntakeApp 'storage/ai/concern'
$env:SESSION_SUMMARY_ENABLED = 'false'
$env:LOG_CHANNEL = 'single'
$env:BCRYPT_ROUNDS = '4'
