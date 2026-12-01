$ErrorActionPreference = 'Stop'
$taskWorkspace = (Get-Item -LiteralPath $PSScriptRoot).Parent.Parent.Parent.Parent.FullName
$taskRoot = Join-Path $taskWorkspace '.tmp\priority-model-v2\phase2-hybrid\cal90-approved-run'
$taskMetadata = Get-Content -LiteralPath (Join-Path $taskRoot 'setup\portable-runtime.json') -Raw | ConvertFrom-Json
if ((Get-FileHash -LiteralPath $taskMetadata.executable).Hash.ToLowerInvariant() -ne $taskMetadata.executable_sha256) { throw 'Verified executable changed.' }
$taskProbe = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, 11437)
$taskProbe.Start()
$taskProbe.Stop()
$taskRecord = Join-Path $taskRoot 'setup\local-server.json'
if (Test-Path -LiteralPath $taskRecord) { throw 'Server record already exists. Inspect its process before restarting.' }
$taskProfile = Join-Path $taskRoot 'runtime\profile'
$taskVariables = @{
    'USERPROFILE' = $taskProfile
    'LOCALAPPDATA' = (Join-Path $taskProfile 'AppData\Local')
    'APPDATA' = (Join-Path $taskProfile 'AppData\Roaming')
    'TEMP' = (Join-Path $taskRoot 'runtime\temp')
    'TMP' = (Join-Path $taskRoot 'runtime\temp')
    'OLLAMA_HOST' = '127.0.0.1:11437'
    'OLLAMA_MODELS' = (Join-Path $taskRoot 'runtime\models')
    'OLLAMA_NO_CLOUD' = '1'
    'OLLAMA_NOHISTORY' = '1'
    'OLLAMA_NOPRUNE' = '1'
    'OLLAMA_NUM_PARALLEL' = '1'
    'OLLAMA_MAX_LOADED_MODELS' = '1'
    'OLLAMA_CONTEXT_LENGTH' = '4096'
    'OLLAMA_DEBUG_LOG_REQUESTS' = '0'
    'OLLAMA_DEBUG' = '0'
    'HTTP_PROXY' = ''
    'HTTPS_PROXY' = ''
    'ALL_PROXY' = ''
    'NO_PROXY' = '127.0.0.1,localhost'
}
foreach ($taskDirectory in @($taskProfile, $taskVariables['LOCALAPPDATA'], $taskVariables['APPDATA'], $taskVariables['TEMP'], $taskVariables['OLLAMA_MODELS'])) {
    New-Item -ItemType Directory -Path $taskDirectory -Force | Out-Null
}
$taskPrevious = @{}
try {
    foreach ($taskKey in $taskVariables.Keys) {
        $taskPrevious[$taskKey] = [Environment]::GetEnvironmentVariable($taskKey, 'Process')
        [Environment]::SetEnvironmentVariable($taskKey, $taskVariables[$taskKey], 'Process')
    }
    $taskProcess = Start-Process -FilePath $taskMetadata.executable -ArgumentList 'serve' -WorkingDirectory $taskMetadata.runtime_directory -WindowStyle Hidden -PassThru -RedirectStandardOutput (Join-Path $taskRoot 'setup\ollama.stdout.log') -RedirectStandardError (Join-Path $taskRoot 'setup\ollama.stderr.log')
} finally {
    foreach ($taskKey in $taskPrevious.Keys) { [Environment]::SetEnvironmentVariable($taskKey, $taskPrevious[$taskKey], 'Process') }
}
$taskInfo = @{
    pid = $taskProcess.Id
    executable = $taskMetadata.executable
    executable_sha256 = $taskMetadata.executable_sha256
    endpoint = 'http://127.0.0.1:11437'
    process_scoped_environment = $taskVariables
    global_environment_or_installer_changed = $false
    started_at_utc = [DateTime]::UtcNow.ToString('o')
}
$taskInfo | ConvertTo-Json -Depth 5 | Set-Content -LiteralPath $taskRecord -Encoding UTF8
for ($taskAttempt = 0; $taskAttempt -lt 40; $taskAttempt++) {
    try {
        if ($taskProcess.HasExited) { throw 'Owned Ollama process exited.' }
        $taskVersion = Invoke-RestMethod -Uri 'http://127.0.0.1:11437/api/version' -TimeoutSec 2
        Write-Output ($taskVersion | ConvertTo-Json -Compress)
        Write-Output ('Isolated Ollama server PID ' + $taskProcess.Id)
        exit 0
    } catch { Start-Sleep -Milliseconds 250 }
}
throw 'Isolated Ollama server did not become ready. Preserve logs; no inference attempted.'
