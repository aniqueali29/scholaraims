param(
    [string]$PhpPath = "C:\xampp\php\php.exe",
    [string]$ProjectRoot = (Split-Path -Parent $PSScriptRoot),
    [switch]$Remove
)

$ErrorActionPreference = 'Stop'
$taskName = 'ScholarAIMS Messaging Queue Worker'
if ($Remove) {
    Unregister-ScheduledTask -TaskName $taskName -Confirm:$false -ErrorAction SilentlyContinue
    Write-Host "Removed scheduled task: $taskName"
    exit 0
}

$worker = Join-Path $ProjectRoot 'tools\run_sms_queue_worker.php'
if (-not (Test-Path -LiteralPath $PhpPath) -or -not (Test-Path -LiteralPath $worker)) {
    throw 'PHP executable or messaging worker script was not found.'
}

$taskPhpPath = $PhpPath
$phpWinPath = Join-Path (Split-Path -Parent $PhpPath) 'php-win.exe'
if ($env:OS -eq 'Windows_NT' -and (Test-Path -LiteralPath $phpWinPath)) {
    $taskPhpPath = $phpWinPath
}

$action = New-ScheduledTaskAction -Execute $taskPhpPath -Argument "`"$worker`" 10 --daemon" -WorkingDirectory $ProjectRoot
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) `
    -RepetitionInterval (New-TimeSpan -Minutes 1) `
    -RepetitionDuration (New-TimeSpan -Days 3650)
$settings = New-ScheduledTaskSettingsSet -ExecutionTimeLimit (New-TimeSpan -Minutes 8) -StartWhenAvailable `
    -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings `
    -Description 'Polls and delivers due ScholarAIMS SMS and WhatsApp queue records.' -Force | Out-Null
Write-Host "Installed scheduled task: $taskName"
