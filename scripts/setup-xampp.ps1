param(
    [string]$XamppPath = "",
    [switch]$Demo,
    [string]$AdminEmail = "",
    [switch]$GeneratePassword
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
if ([string]::IsNullOrWhiteSpace($AdminEmail)) {
    $AdminEmail = Read-Host "Administrator email (for the first installation)"
}
$PlainPassword = $null
try {
    $env:HMIS_ADMIN_EMAIL = $AdminEmail.Trim()
    Remove-Item Env:\HMIS_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    if ($GeneratePassword) {
        Write-Host "A new account receives a random 32-character password, displayed in this terminal."
        Write-Host "Save it privately. Existing account passwords are NOT changed."
    } else {
        # Validate before starting PHP, so a short password can be corrected here.
        $Valid = $false
        while (-not $Valid) {
            $SecurePassword = Read-Host "Temporary administrator password (12-72 bytes; at least 12 English characters)" -AsSecureString
            $Ptr = [IntPtr]::Zero
            try {
                $Ptr = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($SecurePassword)
                $PlainPassword = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($Ptr)
                $Length = [System.Text.Encoding]::UTF8.GetByteCount($PlainPassword)
                $Valid = ($Length -ge 12 -and $Length -le 72 -and $PlainPassword.IndexOf([char]0) -lt 0)
                if (-not $Valid) {
                    Write-Warning "Password not accepted: $Length bytes. Enter 12-72 bytes, or cancel and rerun with -GeneratePassword."
                    $PlainPassword = $null
                }
            } finally {
                if ($Ptr -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($Ptr) }
                $SecurePassword.Dispose()
            }
        }
        $env:HMIS_ADMIN_PASSWORD = $PlainPassword
        $PlainPassword = $null
    }
    $InstallArgs = @("scripts\install.php")
    if ($Demo) { $InstallArgs += "--demo" }
    if ($GeneratePassword) { $InstallArgs += "--generate-password" }
    & $Php @InstallArgs
    if ($LASTEXITCODE -ne 0) { throw "Installation did not complete. See the message above." }
} finally {
    $PlainPassword = $null
    Remove-Item Env:\HMIS_ADMIN_PASSWORD -ErrorAction SilentlyContinue
    Remove-Item Env:\HMIS_ADMIN_EMAIL -ErrorAction SilentlyContinue
}
Write-Host "Ready. Run: .\scripts\start-xampp.ps1" -ForegroundColor Green
