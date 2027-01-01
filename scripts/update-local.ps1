param(
    [string]$XamppPath = "",
    [ValidateRange(1024,65535)][int]$Port = 5000,
    [switch]$ApplyAccess,
    [switch]$ApplyPrinting,
    [switch]$ApplyHR,
    [switch]$ApplyFingerprint,
    [switch]$ApplyPatientRecovery,
    [switch]$SeedDashboardToday,
    [switch]$ResetAdminPassword
)
$ErrorActionPreference = "Stop"
Set-StrictMode -Version Latest
Set-Location (Split-Path -Parent $PSScriptRoot)
# This script intentionally does not pull its own running source; pull first.
if (-not (Test-Path ".env")) { throw "Existing HMIS .env not found. Run the initial setup separately." }
if (-not $XamppPath) {
    foreach ($Candidate in @("C:\xampp", "D:\xampp")) {
        if (Test-Path (Join-Path $Candidate "php\php.exe")) { $XamppPath = $Candidate; break }
    }
}
if (-not $XamppPath) { throw "XAMPP not found. Supply -XamppPath." }
$Php = Join-Path $XamppPath "php\php.exe"
if (-not (Test-Path $Php)) { throw "XAMPP PHP not found." }
if (@(Get-NetTCPConnection -State Listen -LocalPort $Port -ErrorAction SilentlyContinue).Count -gt 0) {
    throw "Port $Port is busy. Stop the previous HMIS server yourself, then rerun. No process was killed."
}
Write-Host "Keep MySQL running. Back up the database and original APP_KEY before any migration." -ForegroundColor Yellow
& $Php -r 'exit(PHP_VERSION_ID < 80200 ? 1 : 0);'
if ($LASTEXITCODE -ne 0) { throw "PHP runtime check failed." }
# Explicitly requested additive migration only; no finance cutover or historical import.
if ($ApplyAccess) {
    & $Php scripts/upgrade-access.php --apply
    if ($LASTEXITCODE -ne 0) { throw "Custom-role migration failed. The server was not started." }
}
if ($ApplyPrinting) {
    & $Php scripts/upgrade-printing.php --apply
    if ($LASTEXITCODE -ne 0) { throw "Print settings migration failed. The server was not started." }
}
if ($ApplyHR) {
    & $Php scripts/upgrade-hr.php --apply
    if ($LASTEXITCODE -ne 0) { throw "Employee management migration failed. The server was not started." }
}
if ($ApplyFingerprint) {
    & $Php scripts/upgrade-fingerprint.php --apply
    if ($LASTEXITCODE -ne 0) { throw "Fingerprint attendance migration failed. The server was not started." }
}
if ($ApplyPatientRecovery) {
    & $Php scripts/upgrade-patient-recovery.php
    if ($LASTEXITCODE -ne 0) { throw "Patient recovery migration failed. The server was not started." }
}
if ($SeedDashboardToday) {
    & $Php scripts/seed-dashboard-today.php --apply
    if ($LASTEXITCODE -ne 0) {
        Write-Warning "Synthetic data was not added. The existing seeder requires a local demo-only database. Starting HMIS without new data."
    }
}
if ($ResetAdminPassword) {
    & (Join-Path $PSScriptRoot "reset-admin-password.ps1") -XamppPath $XamppPath
}
& (Join-Path $PSScriptRoot "start-xampp.ps1") -XamppPath $XamppPath -Port $Port
