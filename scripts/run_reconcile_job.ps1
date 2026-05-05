param(
    [string]$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path,
    [string]$PhpExePath = 'C:\xampp\php\php.exe',
    [int]$StaleMinutes = 20,
    [int]$Limit = 200,
    [switch]$DryRun
)

$ErrorActionPreference = 'Stop'

if (-not (Test-Path -LiteralPath $PhpExePath)) {
    throw "PHP executable not found at: $PhpExePath"
}

$scriptPath = Join-Path $ProjectRoot 'backend\paymongo\reconcile_pending_payments.php'
if (-not (Test-Path -LiteralPath $scriptPath)) {
    throw "Reconciliation script not found at: $scriptPath"
}

$logDir = Join-Path $ProjectRoot 'logs'
if (-not (Test-Path -LiteralPath $logDir)) {
    New-Item -ItemType Directory -Path $logDir -Force | Out-Null
}

$logFile = Join-Path $logDir ('reconcile-job-' + (Get-Date -Format 'yyyy-MM-dd') + '.log')
$dryRunArg = if ($DryRun.IsPresent) { '--dry-run=true' } else { '--dry-run=false' }

Push-Location $ProjectRoot
try {
    $args = @(
        $scriptPath,
        $dryRunArg,
        "--stale-minutes=$StaleMinutes",
        "--limit=$Limit"
    )

    $timestamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    "[$timestamp] Starting reconcile job ($dryRunArg, stale=$StaleMinutes, limit=$Limit)" | Out-File -FilePath $logFile -Append -Encoding UTF8

    $output = & $PhpExePath @args 2>&1
    $exitCode = $LASTEXITCODE

    if ($output) {
        $output | Out-File -FilePath $logFile -Append -Encoding UTF8
    }

    $endStamp = Get-Date -Format 'yyyy-MM-dd HH:mm:ss'
    "[$endStamp] Reconcile job finished with exit code $exitCode" | Out-File -FilePath $logFile -Append -Encoding UTF8

    exit $exitCode
}
finally {
    Pop-Location
}
