$ocrImportFixtureRoot = [System.IO.Path]::GetFullPath((Join-Path $PSScriptRoot '../../../../../../.tmp/ocr-import-20260921/browser'))
$ocrImportFixtureSlash = $ocrImportFixtureRoot.Replace('\', '/')
if (-not $ocrImportFixtureSlash.EndsWith('/.tmp/ocr-import-20260921/browser')) { throw 'Unexpected fixture directory.' }
foreach ($ocrImportFixtureDirectory in @('', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs', 'storage/app/private', 'storage/bootstrap/cache', 'results')) {
    [System.IO.Directory]::CreateDirectory((Join-Path $ocrImportFixtureRoot $ocrImportFixtureDirectory)) | Out-Null
}
$ocrImportFixtureKeyPath = Join-Path $ocrImportFixtureRoot 'app-key.txt'
if (-not (Test-Path -LiteralPath $ocrImportFixtureKeyPath)) {
    $ocrImportFixtureKeyBytes = New-Object byte[] 32
    [System.Security.Cryptography.RandomNumberGenerator]::Fill($ocrImportFixtureKeyBytes)
    [System.IO.File]::WriteAllText($ocrImportFixtureKeyPath, 'base64:' + [Convert]::ToBase64String($ocrImportFixtureKeyBytes))
}
$ocrImportFixtureDbPath = Join-Path $ocrImportFixtureRoot 'database.sqlite'
if (-not (Test-Path -LiteralPath $ocrImportFixtureDbPath)) { [System.IO.File]::WriteAllBytes($ocrImportFixtureDbPath, [byte[]]@()) }
$env:OCR_IMPORT_E2E_DISPOSABLE = '1'
$env:OCR_IMPORT_E2E_FIXTURE = $ocrImportFixtureRoot
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_URL = 'http://127.0.0.1:8377'
$env:APP_KEY = [System.IO.File]::ReadAllText($ocrImportFixtureKeyPath)
$env:APP_PREVIOUS_KEYS = ''
$env:LARAVEL_STORAGE_PATH = Join-Path $ocrImportFixtureRoot 'storage'
$env:VIEW_COMPILED_PATH = Join-Path $ocrImportFixtureRoot 'storage/framework/views'
$ocrImportFixtureCacheRoot = $ocrImportFixtureSlash.Substring(2) + '/storage/bootstrap/cache/'
$env:APP_CONFIG_CACHE = $ocrImportFixtureCacheRoot + 'config.php'
$env:APP_ROUTES_CACHE = $ocrImportFixtureCacheRoot + 'routes.php'
$env:APP_PACKAGES_CACHE = $ocrImportFixtureCacheRoot + 'packages.php'
$env:APP_SERVICES_CACHE = $ocrImportFixtureCacheRoot + 'services.php'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = $ocrImportFixtureDbPath
$env:DB_URL = ''
$env:CACHE_STORE = 'file'
$env:CACHE_PREFIX = 'ocr-import-fixture-8377'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_ocr_import_fixture_8377'
$env:SESSION_DOMAIN = ''
$env:SESSION_SECURE_COOKIE = 'false'
$env:MAIL_MAILER = 'array'
$env:AUTH_EMAIL_ENABLED = 'false'
$env:AUTH_REQUIRE_VERIFIED_EMAIL = 'false'
$env:QUEUE_CONNECTION = 'sync'
$env:CONCERN_AI_ENABLED = 'false'
$env:SESSION_SUMMARY_ENABLED = 'false'
$env:LOG_CHANNEL = 'single'
