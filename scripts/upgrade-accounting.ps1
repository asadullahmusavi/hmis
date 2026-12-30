[CmdletBinding()]
param([switch]$Apply, [string]$XamppPath = "")
$ErrorActionPreference = "Stop"
Set-StrictMode -Version Latest
Set-Location (Split-Path -Parent $PSScriptRoot)

if (-not $XamppPath) {
    foreach ($Candidate in @("C:\xampp", "D:\xampp")) {
        if (Test-Path (Join-Path $Candidate "php\php.exe")) {
            $XamppPath = $Candidate
            break
        }
    }
}
if (-not $XamppPath) { throw "XAMPP PHP was not found." }
$Php = Join-Path $XamppPath "php\php.exe"
if (-not (Test-Path $Php)) { throw "PHP executable was not found." }
if (-not (Test-Path ".env")) { throw "Existing HMIS .env is required." }

if ($Apply) {
    Write-Host "Applying additive finance migration to the configured local database." -ForegroundColor Yellow
    & $Php scripts\upgrade-accounting.php --apply
} else {
    & $Php scripts\upgrade-accounting.php
}
if ($LASTEXITCODE -ne 0) { throw "Finance migration did not complete." }
