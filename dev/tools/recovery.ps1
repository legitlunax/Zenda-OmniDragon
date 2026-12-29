# Local recovery repository only. No remote configuration or automatic publication.
$recoveryWebsite = (Resolve-Path -LiteralPath (Join-Path $PSScriptRoot '..\..')).Path
$recoveryRoot = (Resolve-Path -LiteralPath (Join-Path $recoveryWebsite '..\..\..\..')).Path
$recoveryGit = Join-Path $recoveryWebsite 'dev\private\tools\git\cmd\git.exe'
$recoveryMetadata = Join-Path (Split-Path -Parent $recoveryWebsite) 'recovery.git'
& $recoveryGit "--git-dir=$recoveryMetadata" "--work-tree=$recoveryRoot" @args
exit $LASTEXITCODE
