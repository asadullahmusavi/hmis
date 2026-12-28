param([string]$XamppPath = "", [int]$Port = 8080)
$ErrorActionPreference = "Stop"
Set-StrictMode -Version Latest
Set-Location (Split-Path -Parent $PSScriptRoot)
if (-not $XamppPath) {
    foreach ($Candidate in @("C:\xampp", "D:\xampp")) {
        if (Test-Path (Join-Path $Candidate "php\php.exe")) { $XamppPath = $Candidate; break }
    }
}
if (-not $XamppPath) { throw "XAMPP was not found. Pass -XamppPath explicitly." }
if (-not (Test-Path ".env")) { throw "Run scripts\setup-xampp.ps1 first." }
if ($Port -lt 1024 -or $Port -gt 65535) { throw "Choose a port from 1024 through 65535." }
$Php = Join-Path $XamppPath "php\php.exe"
if (-not (Test-Path $Php)) { throw "XAMPP PHP was not found." }
Write-Host "Open http://127.0.0.1:$Port | Ctrl+C stops this local evaluation server." -ForegroundColor Cyan
Write-Host "Loopback only. Do not expose PHP's development server to a hospital network or the Internet."
& $Php -S "127.0.0.1:$Port" -t public public/router.php
exit $LASTEXITCODE
