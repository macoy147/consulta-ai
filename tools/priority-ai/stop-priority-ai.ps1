param([Parameter(Mandatory=$true)][string]$RuntimeDirectory)
$ErrorActionPreference='Stop'
$priorityServer=Get-Content -LiteralPath (Join-Path $RuntimeDirectory 'server.json') -Raw | ConvertFrom-Json
$priorityProcess=Get-Process -Id $priorityServer.pid -ErrorAction SilentlyContinue
if (-not $priorityProcess) { Write-Output 'Owned runtime is already stopped.'; exit 0 }
if ($priorityProcess.Path -ne $priorityServer.executable -or [Math]::Abs(($priorityProcess.StartTime.ToUniversalTime()-[DateTime]::Parse($priorityServer.started_at_utc).ToUniversalTime()).TotalSeconds) -gt 60) { throw 'Server identity mismatch; refusing to stop another process.' }
$priorityEndpoint=[Uri]$priorityServer.endpoint
if ($priorityEndpoint.Host -ne '127.0.0.1') { throw 'Only an owned loopback runtime can be stopped.' }
Invoke-RestMethod -Uri ($priorityServer.endpoint+'/api/generate') -Method Post -ContentType 'application/json' -Body '{"model":"qwen3:4b-instruct","keep_alive":0}' -TimeoutSec 30 | Out-Null
Stop-Process -Id $priorityServer.pid
for ($priorityWait=0;$priorityWait -lt 40;$priorityWait++) {
    if (-not (Get-Process -Id $priorityServer.pid -ErrorAction SilentlyContinue)) {
        Write-Output 'Owned private runtime unloaded and stopped.';exit 0
    }
    Start-Sleep -Milliseconds 250
}
throw 'Stop requested but process exit is not yet confirmed.'
