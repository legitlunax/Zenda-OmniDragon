$ErrorActionPreference = 'Stop'
$php  = 'C:\xampp\php\php.exe'
$root = 'C:\xampp\htdocs'
$plan = Get-Content (Join-Path $root 'dev\tools\revert-proof-deliverability.json') -Raw | ConvertFrom-Json
$encoding = New-Object System.Text.UTF8Encoding($false)

$results = @()
foreach ($m in $plan) {
    $path = Join-Path $root ($m.file -replace '/', '\')
    $original = [IO.File]::ReadAllText($path)
    $nl = if ($original.Contains([char]13 + [char]10)) { [char]13 + [char]10 } else { [char]10 }
    $search = ($m.search -join $nl)
    $replace = ($m.replace -join $nl)
    if (-not $original.Contains($search)) {
        $results += [pscustomobject]@{ proof = $m.name; ok = $false; detail = 'ANCHOR NOT FOUND' }
        continue
    }
    [IO.File]::WriteAllText($path, $original.Replace($search, $replace), $encoding)
    try {
        $ErrorActionPreference = 'Continue'
        $runner = Join-Path $root ($m.test -replace '/', '\')
        if (($m.runtime -eq 'node')) {
            $runnerArgs = @($runner)
            $output = (& node @runnerArgs 2>&1 | Out-String)
            $code = $LASTEXITCODE
        } else {
            $runnerArgs = @($runner)
            if ($m.test -like '*CommerceCore/run.php') { $runnerArgs += '--keep-going' }
            $output = (& $php @runnerArgs 2>&1 | Out-String)
            $code = $LASTEXITCODE
        }
        $ErrorActionPreference = 'Stop'
    } finally {
        [IO.File]::WriteAllText($path, $original, $encoding)
    }
    # A native command's stderr is rendered at the console width, so a long
    # message arrives wrapped. The comparison ignores the wrapping.
    $flat = ($output -replace '\s+', ' ').Trim()
    $caught = $flat.Contains((($m.expect -replace '\s+', ' ')).Trim())
    $results += [pscustomobject]@{
        proof  = $m.name
        ok     = ($caught -and $code -ne 0)
        detail = if ($caught) { "failed as expected (exit $code)" } else { "NOT CAUGHT - expected: $($m.expect)" }
    }
}

$results | ForEach-Object { '{0} {1} :: {2}' -f $(if ($_.ok) { 'PASS' } else { 'FAIL' }), $_.proof, $_.detail }
$bad = @($results | Where-Object { -not $_.ok })
Write-Output ("{0} of {1} revert proofs demonstrated" -f ($results.Count - $bad.Count), $results.Count)
if ($bad.Count -gt 0) { exit 1 }
