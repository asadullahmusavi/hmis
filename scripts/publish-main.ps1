[CmdletBinding()]
param()
$ErrorActionPreference = "Stop"
Set-StrictMode -Version Latest
Set-Location (Split-Path -Parent $PSScriptRoot)
$ExpectedRemote = "https://github.com/asadullahmusavi/hmis.git"
if (-not (Get-Command git -ErrorAction SilentlyContinue)) { throw "Install Git for Windows first." }
if (-not (Test-Path ".git")) {
    & git init -b main
    if ($LASTEXITCODE -ne 0) { throw "Git initialization failed. Git 2.28 or newer is required." }
}
$Branch = (& git symbolic-ref --short HEAD).Trim()
if ($LASTEXITCODE -ne 0 -or $Branch -ne "main") { throw "This installer publishes only main. Your current branch was not changed." }
$LocalBranches = @(& git for-each-ref --format='%(refname:short)' refs/heads)
if (@($LocalBranches | Where-Object { $_ -and $_ -ne "main" }).Count -gt 0) { throw "Additional local branches exist. Nothing was deleted; review your repository before publishing." }
$Remotes = @(& git remote)
if ($Remotes -contains "origin") {
    $Remote = (& git remote get-url origin).Trim()
    if ($LASTEXITCODE -ne 0 -or $Remote.TrimEnd('/') -ne $ExpectedRemote) { throw "origin does not point to the expected hmis repository. No remote was changed." }
} else {
    & git remote add origin $ExpectedRemote
    if ($LASTEXITCODE -ne 0) { throw "Could not add origin." }
}
$RemoteHeads = @(& git ls-remote --heads origin)
if ($LASTEXITCODE -ne 0) { throw "Cannot read the GitHub repository. Check your GitHub sign-in and access." }
if ($RemoteHeads.Count -gt 0) { throw "The remote now contains commits. This first-publish helper refuses to overwrite or merge existing history. No force push was attempted." }
& git var GIT_AUTHOR_IDENT 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Set your own Git user.name and user.email in this folder, then rerun." }
& git add --all
if ($LASTEXITCODE -ne 0) { throw "Could not stage source files." }
$PrivateFiles = @(& git ls-files -- .env 'storage/*.sqlite' 'storage/*.sqlite3' 'storage/backups/*' 'storage/logs/*') | Where-Object { $_ -and -not $_.EndsWith('.gitignore') }
if (@($PrivateFiles).Count -gt 0) { throw "Private runtime files are tracked. Remove them from the Git index before publishing. Nothing was pushed." }
& git diff --cached --quiet
if ($LASTEXITCODE -eq 1) {
    & git commit -m "Build HMIS Afghanistan evaluation application and regression tests"
    if ($LASTEXITCODE -ne 0) { throw "Commit failed. Nothing was pushed." }
} elseif ($LASTEXITCODE -ne 0) { throw "Could not inspect staged changes." }
& git rev-parse --verify HEAD 2>$null | Out-Null
if ($LASTEXITCODE -ne 0) { throw "No source commit exists to publish." }
& git push --set-upstream origin main
if ($LASTEXITCODE -ne 0) { throw "GitHub rejected the push. Nothing was force-pushed; check repository write permissions." }
$HeadsAfter = @(& git ls-remote --heads origin)
if ($LASTEXITCODE -ne 0) { throw "Push returned success, but branch verification failed. Check GitHub before assuming completion." }
if ($HeadsAfter.Count -ne 1 -or $HeadsAfter[0] -notmatch '\srefs/heads/main$') { throw "Unexpected remote branches. Nothing was deleted. Review the repository." }
Write-Host "Published and verified: main is the only remote branch." -ForegroundColor Green
