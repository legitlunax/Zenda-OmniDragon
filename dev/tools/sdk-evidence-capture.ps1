<#
    OmniDragon SDK retirement — evidence capture.

    Re-runs the SDK compatibility gate and the targeted offline suites that back the
    Omniversal SDK migration, writing their raw output into the evidence bundle and
    regenerating the SHA-256 manifest from the bundle's changed-files list.

    The capture is deliberately offline and side-effect free:
      * no installed bootstrap, no SQL, no HTTP, no activation
      * every command below is an offline PHP suite or the read-only compat gate

    Usage (PowerShell 5.1, from the workspace root):
        powershell -ExecutionPolicy Bypass -File dev\tools\sdk-evidence-capture.ps1
        powershell -ExecutionPolicy Bypass -File dev\tools\sdk-evidence-capture.ps1 -BundleRoot "D:\bundle"
#>
[CmdletBinding()]
param(
    [string]$BundleRoot = 'C:\xampp\omnidragon-inspection\sdk-retirement\2026-10-30-surface-compatibility',
    [string]$Php = 'C:\xampp\php\php.exe'
)

$ErrorActionPreference = 'Stop'

$workspace = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
Set-Location -LiteralPath $workspace

if (-not (Test-Path -LiteralPath $BundleRoot)) {
    New-Item -ItemType Directory -Path $BundleRoot -Force | Out-Null
}

$script:captured = 0
$script:failed = 0

function Invoke-Capture {
    param(
        [Parameter(Mandatory = $true)][string]$File,
        [Parameter(Mandatory = $true)][string[]]$Arguments
    )

    $target = Join-Path $BundleRoot $File
    $stdoutFile = [System.IO.Path]::GetTempFileName()
    $stderrFile = [System.IO.Path]::GetTempFileName()

    try {
        # PowerShell 5.1 turns a native command's stderr into an error record, and
        # $ErrorActionPreference = 'Stop' would make that terminating. Several suites
        # report on stderr by design, so the preference is relaxed for the call.
        $previousPreference = $ErrorActionPreference
        $ErrorActionPreference = 'Continue'
        & $Php @Arguments 1> $stdoutFile 2> $stderrFile
        $exitCode = $LASTEXITCODE
        $ErrorActionPreference = $previousPreference

        $stdout = if (Test-Path -LiteralPath $stdoutFile) { Get-Content -LiteralPath $stdoutFile -Raw } else { '' }
        $stderr = if (Test-Path -LiteralPath $stderrFile) { Get-Content -LiteralPath $stderrFile -Raw } else { '' }

        $body = $stdout
        if ($stderr -and $stderr.Trim().Length -gt 0) {
            $body = $stdout.TrimEnd() + "`r`n`r`n--- stderr ---`r`n" + $stderr
        }

        Set-Content -LiteralPath $target -Value $body -Encoding UTF8 -NoNewline

        $script:captured++
        if ($exitCode -ne 0) {
            $script:failed++
            Write-Output ("FAIL  {0} (exit {1})" -f $File, $exitCode)
        } else {
            Write-Output ("OK    {0}" -f $File)
        }
    } finally {
        Remove-Item -LiteralPath $stdoutFile, $stderrFile -Force -ErrorAction SilentlyContinue
    }
}

Write-Output ('Workspace : {0}' -f $workspace)
Write-Output ('Bundle    : {0}' -f $BundleRoot)
Write-Output ''

# --- The user-facing gate ------------------------------------------------------------
Invoke-Capture -File 'compat.txt' -Arguments @('dev\fast.php', 'compat')

# --- SDK in-process unit suites ------------------------------------------------------
$unitSuites = @(
    @{ File = 'independent.txt';            Filter = 'SdkCommerceIndependent' },
    @{ File = 'surface-compatibility-unit.txt'; Filter = 'SdkSurfaceCompatibility' },
    @{ File = 'entry-point-unit.txt';       Filter = 'SdkEntryPointOwnership' },
    @{ File = 'continuity-unit.txt';        Filter = 'SdkCommerceContractContinuity' },
    @{ File = 'draft-authority-unit.txt';   Filter = 'SdkCommerceDraftAuthority' },
    @{ File = 'activation-unit.txt';        Filter = 'SdkCommerceDraftActivation' },
    @{ File = 'setup-retirement-unit.txt';  Filter = 'SdkCommerceSetupRetirement' },
    @{ File = 'not-configured-unit.txt';    Filter = 'SdkCommerceNotConfigured' },
    @{ File = 'template-unit.txt';          Filter = 'SdkCommerceTemplate' },
    @{ File = 'alias-resolution-unit.txt';   Filter = 'SdkLegacyAliasResolution' },
    @{ File = 'universal-gateway-unit.txt'; Filter = 'UniversalCommerceGateway' }
)
foreach ($suite in $unitSuites) {
    Invoke-Capture -File $suite.File -Arguments @('dev\fast.php', 'unit', $suite.Filter)
}

# --- Targeted offline PHP suites ------------------------------------------------------
$targeted = @(
    'admin-commerce-config',
    'admin-data-access',
    'admin-player-storage',
    'admin-players',
    'admin-workspace',
    'character-armory',
    'character-market-profiles',
    'character-market-snapshots',
    'commerce-contract-preparation',
    'commerce-mode-ui',
    'commerce-page-errors',
    'player-profile-page',
    'commerce-readiness',
    'commerce-component-readiness',
    'commerce-deployment-candidate',
    'draft-item-format-consistency',
    'draft-public-profiles',
    'draft-storage-translation',
    'evidence-cache-ownership',
    'guilds',
    'guilds-language',
    'kayito-public-reads',
    'market-page-request',
    'omniversal-player-visual',
    'ranking-public-links',
    'runner-plan',
    'sdk-commerce-independent',
    'sdk-commerce-setup',
    'server-mode-admin',
    'storage-reader-agreement',
    'universal-warehouse-container',
    'webshop-multiwarehouse',
    'workshop-page'
)
foreach ($name in $targeted) {
    Invoke-Capture -File ("targeted-{0}.php.txt" -f $name) -Arguments @("dev\tests\{0}.php" -f $name)
}

# --- Static / tooling gates ----------------------------------------------------------
Invoke-Capture -File 'php74-compatibility.txt' -Arguments @('dev\tests\php-compatibility.php')
Invoke-Capture -File 'inventory-check.txt' -Arguments @('dev\tests\admin-data-access.php')

# --- Full portable baseline ----------------------------------------------------------
Invoke-Capture -File 'verify-final.txt' -Arguments @('dev\verify.php')

# --- Manifest ------------------------------------------------------------------------
$changedList = Join-Path $BundleRoot 'changed-files.txt'
$manifest = Join-Path $BundleRoot 'manifest-sha256.txt'
if (Test-Path -LiteralPath $changedList) {
    $lines = New-Object System.Collections.Generic.List[string]
    foreach ($entry in (Get-Content -LiteralPath $changedList)) {
        $relative = $entry.Trim()
        if ($relative.Length -eq 0) { continue }
        $absolute = Join-Path $workspace ($relative -replace '/', '\')
        if (-not (Test-Path -LiteralPath $absolute)) {
            Write-Output ("SKIP  missing {0}" -f $relative)
            continue
        }
        $hash = (Get-FileHash -LiteralPath $absolute -Algorithm SHA256).Hash.ToLowerInvariant()
        $lines.Add(("{0}  {1}" -f $hash, $relative))
    }
    Set-Content -LiteralPath $manifest -Value ($lines -join "`r`n") -Encoding UTF8 -NoNewline
    Write-Output ''
    Write-Output ('Manifest : {0} files hashed' -f $lines.Count)
}

Write-Output ('Captured : {0} files ({1} non-zero exits)' -f $script:captured, $script:failed)
if ($script:failed -gt 0) { exit 1 }
exit 0
