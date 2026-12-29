
Get-Process | ForEach-Object {
    try {
        $p = Get-CimInstance Win32_Process -Filter "ProcessId = $($_.Id)" -ErrorAction SilentlyContinue
        if ($p.CommandLine -match "Zenda|Cliente|MuServer") {
            Write-Host "$($p.ProcessId) $($p.Name) $($p.CommandLine)"
        }
    } catch {}
}
