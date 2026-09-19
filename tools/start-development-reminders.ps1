$ErrorActionPreference = 'Stop'
$appDirectory = Split-Path -Parent $PSScriptRoot
$phpExecutable = Join-Path $env:USERPROFILE '.config/herd/bin/php84/php.exe'
if (-not (Test-Path -LiteralPath $phpExecutable -PathType Leaf)) {
    $phpExecutable = (Get-Command php -CommandType Application -ErrorAction Stop).Source
}
& $phpExecutable (Join-Path $PSScriptRoot 'verify-development.php')
if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
$workerScript = Join-Path $PSScriptRoot 'run-development-reminders.php'
Start-Process -FilePath $phpExecutable -ArgumentList @('"' + $workerScript + '"') -WorkingDirectory $appDirectory -WindowStyle Hidden
Write-Output 'Development reminders started. Duplicate workers exit automatically.'
