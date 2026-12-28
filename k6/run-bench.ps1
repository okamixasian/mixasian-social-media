param(
    [string]$TargetUrl = 'http://mixasian-social-media.test/up',
    [string]$Duration = '10s',
    [int[]]$Levels = @(1, 10, 25, 50, 100),
    [string]$Cookie = ''
)

$ErrorActionPreference = 'Continue'
$script = Join-Path $PSScriptRoot 'local-up-bench.js'
$outDir = Join-Path $PSScriptRoot 'results'

if (-not (Test-Path $outDir)) {
    New-Item -ItemType Directory -Path $outDir | Out-Null
}

$results = @()

foreach ($vu in $Levels) {
    $sumFile = Join-Path $outDir "summary-$vu.json"
    $logFile = Join-Path $outDir "k6-$vu.log"
    if (Test-Path $sumFile) { Remove-Item $sumFile -Force }

    $k6Args = @(
        'run', '--quiet', '--no-color',
        '-e', "TARGET_URL=$TargetUrl",
        '-e', "VUS=$vu",
        '-e', "DURATION=$Duration"
    )
    if ($Cookie) {
        $k6Args += @('-e', "COOKIE=$Cookie")
    }
    $k6Args += @('--summary-export', $sumFile, $script)

    & k6 @k6Args *> "$logFile"

    if (-not (Test-Path $sumFile)) {
        Write-Host "VU=$vu FAILED to produce summary"
        break
    }

    $j = Get-Content $sumFile -Raw | ConvertFrom-Json
    $reqs = $j.metrics.http_reqs
    $dur = $j.metrics.http_req_duration
    $fail = $j.metrics.http_req_failed

    $rps = [math]::Round([double]$reqs.rate, 2)
    $count = [int]$reqs.count
    $avg = [math]::Round([double]$dur.avg, 1)
    $med = [math]::Round([double]$dur.med, 1)
    $p95 = [math]::Round([double]$dur.'p(95)', 1)
    $p99 = [math]::Round([double]$dur.'p(99)', 1)
    $max = [math]::Round([double]$dur.max, 1)
    $errPct = [math]::Round([double]$fail.value * 100, 2)

    $row = [PSCustomObject]@{
        VUs      = $vu
        Requests = $count
        RPS      = $rps
        AvgMs    = $avg
        MedMs    = $med
        P95Ms    = $p95
        P99Ms    = $p99
        MaxMs    = $max
        ErrPct   = $errPct
    }
    $results += $row
    Write-Host ("VU={0,3} | req={1,5} | rps={2,6} | avg={3,7}ms | med={4,7}ms | p95={5,7}ms | p99={6,7}ms | max={7,7}ms | err={8,5}%" -f $vu,$count,$rps,$avg,$med,$p95,$p99,$max,$errPct)

    if ($errPct -gt 20) {
        Write-Host "Stopping early: error rate > 20% at VU=$vu"
        break
    }
}

$results | ConvertTo-Json | Set-Content (Join-Path $outDir 'results.json')
