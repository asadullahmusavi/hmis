param([string]$XamppPath = "")
$ErrorActionPreference = "Stop"
Set-StrictMode -Version Latest
$Root = Split-Path -Parent $PSScriptRoot
if (-not (Test-Path (Join-Path $Root ".env"))) { throw "Existing .env not found. This recovery does not install or reset the database." }
if (-not $XamppPath) {
    foreach ($Candidate in @("C:\xampp", "D:\xampp")) {
        if (Test-Path (Join-Path $Candidate "php\php.exe")) { $XamppPath = $Candidate; break }
    }
}
if (-not $XamppPath) { throw "Pass -XamppPath for your XAMPP installation." }
$Php = Join-Path $XamppPath "php\php.exe"
if (-not (Test-Path $Php)) { throw "XAMPP PHP not found." }
Write-Host "Reset one existing ACTIVE administrator. No account is created or enabled." -ForegroundColor Yellow
Write-Host "The chosen temporary password must be changed at the next sign-in. Existing sessions will be revoked."
$Email = (Read-Host "Administrator email").Trim()
if (-not $Email) { throw "An administrator email is required." }
$Password = Read-Host "New temporary password (12-72 UTF-8 bytes)" -AsSecureString
$Confirmation = Read-Host "Repeat temporary password" -AsSecureString
$First = [IntPtr]::Zero
$Second = [IntPtr]::Zero
$Process = $null
$Plain = $null
$Repeated = $null
$Payload = $null
$InputBytes = $null
try {
    # The secret is sent only over the child process's standard-input pipe.
    # It never appears in command-line arguments, environment variables or a file.
    $First = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Password)
    $Second = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($Confirmation)
    $Plain = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($First)
    $Repeated = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($Second)
    if ($Plain -cne $Repeated) { throw "Passwords do not match. Nothing was changed." }
    $Length = [Text.Encoding]::UTF8.GetByteCount($Plain)
    if ($Length -lt 12 -or $Length -gt 72 -or $Plain.Contains([char]0)) { throw "Use 12-72 UTF-8 bytes without null characters." }
    $Payload = @{ email = $Email; password = $Plain } | ConvertTo-Json -Compress
    $Info = New-Object System.Diagnostics.ProcessStartInfo
    $Info.FileName = $Php
    $Info.Arguments = '"' + (Join-Path $Root "scripts\reset-admin-password.php") + '"'
    $Info.WorkingDirectory = $Root
    $Info.UseShellExecute = $false
    $Info.RedirectStandardInput = $true
    $Process = New-Object System.Diagnostics.Process
    $Process.StartInfo = $Info
    # .NET Framework constructs stdin using Console.InputEncoding and may write
    # its BOM immediately. Set a BOM-free encoding while starting the child,
    # then restore the caller's console encoding even if startup fails.
    $OriginalInputEncoding = [Console]::InputEncoding
    try {
        [Console]::InputEncoding = New-Object System.Text.UTF8Encoding($false)
        if (-not $Process.Start()) { throw "PHP recovery process did not start." }
    } finally {
        [Console]::InputEncoding = $OriginalInputEncoding
    }
    # Write UTF-8 bytes directly: StandardInputEncoding is not available on
    # every Windows PowerShell 5.1/.NET Framework installation.
    $InputBytes = (New-Object System.Text.UTF8Encoding($false)).GetBytes($Payload)
    $Process.StandardInput.BaseStream.Write($InputBytes, 0, $InputBytes.Length)
    $Process.StandardInput.BaseStream.Flush()
    $Process.StandardInput.BaseStream.Close()
    $Process.WaitForExit()
    if ($Process.ExitCode -ne 0) { throw "Administrator recovery failed. Read the error above; no success is assumed." }
} finally {
    if ($First -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($First) }
    if ($Second -ne [IntPtr]::Zero) { [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($Second) }
    if ($null -ne $InputBytes) { [Array]::Clear($InputBytes, 0, $InputBytes.Length) }
    $Plain = $null; $Repeated = $null; $Payload = $null; $InputBytes = $null
    $Password.Dispose(); $Confirmation.Dispose()
    if ($null -ne $Process) { $Process.Dispose() }
}
