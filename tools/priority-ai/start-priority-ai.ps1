param(
    [Parameter(Mandatory=$true)][string]$OllamaExecutable,
    [Parameter(Mandatory=$true)][string]$ModelDirectory,
    [string]$RuntimeDirectory = '',
    [int]$Port = 11438
)
$ErrorActionPreference = 'Stop'
$priorityWorkspace = (Get-Item -LiteralPath $PSScriptRoot).Parent.Parent.FullName
if (-not $RuntimeDirectory) { $RuntimeDirectory = Join-Path $priorityWorkspace 'storage/app/private/priority-ai-runtime' }
$priorityExe = (Resolve-Path -LiteralPath $OllamaExecutable).Path
$priorityModels = (Resolve-Path -LiteralPath $ModelDirectory).Path
if ($priorityModels -like '*\priority-model-v2\*' -or $RuntimeDirectory -like '*\priority-model-v2\*') { throw 'Use a separate deployment store, not frozen research storage.' }
if ((Get-FileHash -LiteralPath $priorityExe -Algorithm SHA256).Hash.ToLowerInvariant() -ne '4ccefcbfecc50fb6526471adabbc20869dd614e29e351120b15083cb174b0b8a') { throw 'Pinned Ollama executable hash mismatch.' }
$priorityModelReference = Get-Content -LiteralPath (Join-Path $PSScriptRoot 'model-files.json') -Raw | ConvertFrom-Json
foreach ($priorityFile in $priorityModelReference.files.PSObject.Properties) {
    if ((Get-FileHash -LiteralPath (Join-Path $priorityModels $priorityFile.Name) -Algorithm SHA256).Hash.ToLowerInvariant() -ne $priorityFile.Value) { throw 'Frozen deployment model hash mismatch.' }
}
if ($Port -lt 1024 -or $Port -gt 65535) { throw 'Invalid private listener port.' }
$priorityProbe = [Net.Sockets.TcpListener]::new([Net.IPAddress]::Loopback,$Port)
$priorityProbe.Start();$priorityProbe.Stop()
New-Item -ItemType Directory -Path $RuntimeDirectory -Force | Out-Null
$priorityRecord = Join-Path $RuntimeDirectory 'server.json'
if (Test-Path -LiteralPath $priorityRecord) {
    $priorityPrevious = Get-Content -LiteralPath $priorityRecord -Raw | ConvertFrom-Json
    if (Get-Process -Id $priorityPrevious.pid -ErrorAction SilentlyContinue) { throw 'Inspect the existing owned server before starting another.' }
    Copy-Item -LiteralPath $priorityRecord -Destination (Join-Path $RuntimeDirectory ('server-'+[DateTime]::UtcNow.ToString('yyyyMMddHHmmssfff')+'.json'))
}
$priorityProfile = Join-Path $RuntimeDirectory 'profile'
$priorityEnvironment = @{
    OLLAMA_HOST="127.0.0.1:$Port"; OLLAMA_MODELS=$priorityModels; OLLAMA_NO_CLOUD='1'; OLLAMA_NOHISTORY='1'; OLLAMA_NOPRUNE='1';
    OLLAMA_NUM_PARALLEL='1'; OLLAMA_MAX_LOADED_MODELS='1'; OLLAMA_CONTEXT_LENGTH='4096'; OLLAMA_DEBUG='0'; OLLAMA_DEBUG_LOG_REQUESTS='0';
    USERPROFILE=$priorityProfile; APPDATA=(Join-Path $priorityProfile 'AppData/Roaming'); LOCALAPPDATA=(Join-Path $priorityProfile 'AppData/Local');
    TEMP=(Join-Path $RuntimeDirectory 'temp'); TMP=(Join-Path $RuntimeDirectory 'temp'); HTTP_PROXY=''; HTTPS_PROXY=''; ALL_PROXY=''; NO_PROXY='127.0.0.1,localhost'
}
foreach ($priorityDirectory in @($priorityProfile,$priorityEnvironment.APPDATA,$priorityEnvironment.LOCALAPPDATA,$priorityEnvironment.TEMP)) { New-Item -ItemType Directory -Path $priorityDirectory -Force | Out-Null }
$prioritySaved = @{}
try {
    foreach ($priorityKey in $priorityEnvironment.Keys) {
        $prioritySaved[$priorityKey]=[Environment]::GetEnvironmentVariable($priorityKey,'Process')
        [Environment]::SetEnvironmentVariable($priorityKey,$priorityEnvironment[$priorityKey],'Process')
    }
    $priorityProcess=Start-Process -FilePath $priorityExe -ArgumentList 'serve' -WindowStyle Hidden -PassThru -WorkingDirectory (Split-Path $priorityExe) -RedirectStandardOutput (Join-Path $RuntimeDirectory 'stdout.log') -RedirectStandardError (Join-Path $RuntimeDirectory 'stderr.log')
} finally {
    foreach ($priorityKey in $prioritySaved.Keys) { [Environment]::SetEnvironmentVariable($priorityKey,$prioritySaved[$priorityKey],'Process') }
}
@{pid=$priorityProcess.Id;executable=$priorityExe;models=$priorityModels;endpoint="http://127.0.0.1:$Port";started_at_utc=[DateTime]::UtcNow.ToString('o');cloud_disabled=$true} | ConvertTo-Json | Set-Content -LiteralPath $priorityRecord -Encoding UTF8
for ($priorityAttempt=0;$priorityAttempt -lt 40;$priorityAttempt++) {
    try {
        $priorityVersion=Invoke-RestMethod -Uri "http://127.0.0.1:$Port/api/version" -TimeoutSec 2
        if ($priorityVersion.version -ne '0.40.16') { throw 'Runtime version mismatch.' }
        Write-Output "Private priority runtime ready at http://127.0.0.1:$Port (PID $($priorityProcess.Id))."
        exit 0
    } catch { Start-Sleep -Milliseconds 250 }
}
throw 'Runtime unavailable. Inspect private logs; no prediction attempted.'
