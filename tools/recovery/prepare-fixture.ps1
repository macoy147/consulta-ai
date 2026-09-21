param([string]$Php = 'C:/Users/ggjaz/.config/herd/bin/php84/php.exe')
$ErrorActionPreference = 'Stop'
$appRoot = (Resolve-Path (Join-Path $PSScriptRoot '../..')).Path
$workspaceRoot = $appRoot
1..4 | ForEach-Object { $workspaceRoot = Split-Path $workspaceRoot -Parent }
$baseRoot = Join-Path $workspaceRoot '.tmp/recovery-20260921'
$runRoot = Join-Path $baseRoot ('run-' + (Get-Date -Format 'HHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0,8))
$null = New-Item -ItemType Directory -Path $runRoot
$utf8 = [System.Text.UTF8Encoding]::new($false)
foreach ($stage in @('source','backup','restored')) {
    foreach ($part in @('','storage/app/private','storage/app/public','storage/framework/cache/data','storage/framework/sessions','storage/framework/views','storage/logs','secrets')) {
        $null = New-Item -ItemType Directory -Force -Path (Join-Path (Join-Path $runRoot $stage) $part)
    }
}
foreach ($keyType in @('current','previous')) {
    $bytes = [System.Security.Cryptography.RandomNumberGenerator]::GetBytes(32)
    [System.IO.File]::WriteAllText((Join-Path $runRoot "source/secrets/$keyType.txt"), ('base64:' + [Convert]::ToBase64String($bytes)), $utf8)
}
[System.IO.File]::WriteAllBytes((Join-Path $runRoot 'source/database.sqlite'), [byte[]]@())
$fixtureEnvironment = @'
param([ValidateSet('source','restored')][string]$Stage = 'source')
$recoveryRoot = $PSScriptRoot
$env:RECOVERY_ROOT = $recoveryRoot.Replace('\','/')
$env:RECOVERY_STAGE = $Stage
$env:RECOVERY_DISPOSABLE = '1'
$env:APP_ENV = 'testing'
$env:APP_DEBUG = 'false'
$env:APP_KEY = [System.IO.File]::ReadAllText((Join-Path $recoveryRoot "$Stage/secrets/current.txt"))
$env:APP_PREVIOUS_KEYS = [System.IO.File]::ReadAllText((Join-Path $recoveryRoot "$Stage/secrets/previous.txt"))
$env:APP_URL = 'http://127.0.0.1:8374'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = (Join-Path $recoveryRoot "$Stage/database.sqlite").Replace('\','/')
$env:DB_URL = ''
$env:LARAVEL_STORAGE_PATH = (Join-Path $recoveryRoot "$Stage/storage").Replace('\','/')
$env:VIEW_COMPILED_PATH = (Join-Path $recoveryRoot "$Stage/storage/framework/views").Replace('\','/')
$env:CACHE_STORE = 'file'
$env:SESSION_DRIVER = 'file'
$env:SESSION_COOKIE = 'consulta_recovery_fixture'
$env:MAIL_MAILER = 'array'
$env:AUTH_REQUIRE_VERIFIED_EMAIL = 'false'
$env:CONCERN_AI_ENABLED = 'false'
$env:SESSION_SUMMARY_ENABLED = 'false'
$env:OCR_TROCR_ENABLED = 'false'
'@
[System.IO.File]::WriteAllText((Join-Path $runRoot 'fixture-env.ps1'), $fixtureEnvironment, $utf8)
function Invoke-Rehearsal([string]$Mode) {
    & $Php (Join-Path $PSScriptRoot 'rehearse.php') $Mode
    if ($LASTEXITCODE -ne 0) { throw "Recovery fixture step failed: $Mode" }
}
function Copy-FixtureFile([string]$Source, [string]$Destination) {
    $rootPrefix = [System.IO.Path]::GetFullPath($runRoot).TrimEnd('\') + '\'
    foreach ($candidate in @($Source,$Destination)) {
        if (-not [System.IO.Path]::GetFullPath($candidate).StartsWith($rootPrefix,[System.StringComparison]::OrdinalIgnoreCase)) { throw 'Path escaped fixture root.' }
    }
    $null = New-Item -ItemType Directory -Force -Path (Split-Path $Destination)
    if (Test-Path -LiteralPath $Destination) { throw 'Refusing to overwrite a fixture artifact.' }
    Copy-Item -LiteralPath $Source -Destination $Destination
}
. (Join-Path $runRoot 'fixture-env.ps1') -Stage source
Invoke-Rehearsal 'prepare'
Invoke-Rehearsal 'snapshot'
$manifest = Get-Content -LiteralPath (Join-Path $runRoot 'backup/manifest.json') -Raw | ConvertFrom-Json
$files = @($manifest.private_files.PSObject.Properties.Name)
if ($files.Count -ne 2) { throw 'Expected two fictional OCR drafts.' }
foreach ($file in $files) {
    Copy-FixtureFile (Join-Path $runRoot "source/storage/app/private/$file") (Join-Path $runRoot "backup/storage/app/private/$file")
}
foreach ($keyType in @('current','previous')) {
    Copy-FixtureFile (Join-Path $runRoot "source/secrets/$keyType.txt") (Join-Path $runRoot "backup/secrets/$keyType.txt")
    Copy-FixtureFile (Join-Path $runRoot "backup/secrets/$keyType.txt") (Join-Path $runRoot "restored/secrets/$keyType.txt")
}
Copy-FixtureFile (Join-Path $runRoot 'backup/database.sqlite') (Join-Path $runRoot 'restored/database.sqlite')
$first = $files[0]
Copy-FixtureFile (Join-Path $runRoot "backup/storage/app/private/$first") (Join-Path $runRoot "restored/storage/app/private/$first")
. (Join-Path $runRoot 'fixture-env.ps1') -Stage restored
$negative = & $Php (Join-Path $PSScriptRoot 'rehearse.php') verify 2>&1
$negativeExit = $LASTEXITCODE
if ($negativeExit -ne 1 -or "$negative" -notmatch 'Restored private_files does not match') { throw 'Missing-file negative control failed.' }
@{ missing_private_file_rejected = $true; deliberately_omitted = $true; exit_code = $negativeExit } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $runRoot 'missing-private-file-control.json')
foreach ($file in $files | Select-Object -Skip 1) {
    Copy-FixtureFile (Join-Path $runRoot "backup/storage/app/private/$file") (Join-Path $runRoot "restored/storage/app/private/$file")
}
$env:APP_PREVIOUS_KEYS = ''
Invoke-Rehearsal 'negative-previous-key'
. (Join-Path $runRoot 'fixture-env.ps1') -Stage restored
Invoke-Rehearsal 'verify'
$keysMatch = $true
foreach ($keyType in @('current','previous')) {
    if ((Get-FileHash -LiteralPath (Join-Path $runRoot "source/secrets/$keyType.txt")).Hash -ne (Get-FileHash -LiteralPath (Join-Path $runRoot "restored/secrets/$keyType.txt")).Hash) { $keysMatch = $false }
}
if (-not $keysMatch) { throw 'Restored fixture key files differ.' }
@{ key_files_match = $true; no_working_keys_used = $true; source_writers_quiescent = $true } | ConvertTo-Json | Set-Content -LiteralPath (Join-Path $runRoot 'backup-controls.json')
[System.IO.File]::WriteAllText((Join-Path $baseRoot 'latest-run.txt'), $runRoot, $utf8)
Write-Output ("Recovery fixture ready: " + $runRoot)
