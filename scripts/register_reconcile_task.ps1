param(
    [string]$TaskName = 'VersoGym-ReconcilePendingPayments',
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path,
    [string]$PhpExePath = 'C:\xampp\php\php.exe',
    [int]$IntervalMinutes = 15,
    [int]$StaleMinutes = 20,
    [int]$Limit = 200,
    [switch]$DryRun,
    [switch]$Force
)

$ErrorActionPreference = 'Stop'

if ($IntervalMinutes -lt 1) {
    throw 'IntervalMinutes must be at least 1.'
}

$runnerPath = Join-Path $ProjectRoot 'scripts\run_reconcile_job.ps1'
if (-not (Test-Path -LiteralPath $runnerPath)) {
    throw "Runner script not found at: $runnerPath"
}

if (-not (Test-Path -LiteralPath $PhpExePath)) {
    throw "PHP executable not found at: $PhpExePath"
}

$dryRunArg = if ($DryRun.IsPresent) { '-DryRun' } else { '' }
$taskCommand = "powershell.exe -NoProfile -ExecutionPolicy Bypass -File `"$runnerPath`" -ProjectRoot `"$ProjectRoot`" -PhpExePath `"$PhpExePath`" -StaleMinutes $StaleMinutes -Limit $Limit"
if ($dryRunArg) {
    $taskCommand += ' ' + $dryRunArg
}

$createArgs = @(
    '/Create',
    '/SC', 'MINUTE',
    '/MO', [string]$IntervalMinutes,
    '/TN', $TaskName,
    '/TR', $taskCommand,
    '/F'
)

if ($Force.IsPresent) {
    schtasks /Delete /TN $TaskName /F 2>$null | Out-Null
}

$result = schtasks @createArgs 2>&1

Write-Host "Scheduled task '$TaskName' registered successfully."
Write-Host "Interval: every $IntervalMinutes minute(s)."
Write-Host "Runner: $runnerPath"
Write-Host "DryRun: $($DryRun.IsPresent)"
if ($result) {
    Write-Host ($result | Out-String)
}
Write-Host "To run immediately: Start-ScheduledTask -TaskName '$TaskName'"
