param(
    [string]$XamppPath = "",
    [switch]$Demo
)
$ErrorActionPreference = "Stop"
Set-StrictMode -Version Latest
$Root = Split-Path -Parent $PSScriptRoot
Set-Location $Root
if (-not $XamppPath) {
    foreach ($Candidate in @("C:\xampp", "D:\xampp")) {
        if (Test-Path (Join-Path $Candidate "php\php.exe")) { $XamppPath = $Candidate; break }
    }
}
if (-not $XamppPath) { throw "XAMPP PHP was not found. Rerun with -XamppPath 'your XAMPP folder'." }
$Php = Join-Path $XamppPath "php\php.exe"
if (-not (Test-Path $Php)) { throw "PHP was not found at $Php" }
Write-Host "Sehat HMIS | Local XAMPP installation" -ForegroundColor Cyan
Write-Host "Keep XAMPP MySQL running. Existing data is never dropped."
Write-Host "The default database is hmis. Edit .env before installation to use other credentials."
$Email = Read-Host "Administrator email (for the first installation)"
$SecurePassword = Read-Host "Temporary administrator password (12-72 bytes)" -AsSecureString
$Ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($SecurePassword)
try {
    $env:HMIS_ADMIN_EMAIL = $Email
    $env:HMIS_ADMIN_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($Ptr)
    $InstallArgs = @("scripts\install.php")
    if ($Demo) { $InstallArgs += "--demo" }
    & $Php @InstallArgs
    if ($LASTEXITCODE -ne 0) { throw "Installation did not complete. See the message above." }
} finally {
    [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($Ptr)
    Remove-Item Env:\HMIS_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    Remove-Item Env:\HMIS_ADMIN_EMAIL -ErrorAction SilentlyContinue
}
Write-Host "Ready. Run: .\scripts\start-xampp.ps1" -ForegroundColor Green
