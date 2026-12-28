[CmdletBinding()]
param(
    [string]$XamppPath = "",
    [string]$Database = "hmis",
    [string]$DbHost = "127.0.0.1",
    [int]$Port = 3306,
    [string]$DbUser = "root"
)
$ErrorActionPreference = "Stop"
Set-StrictMode -Version Latest
$Root = Split-Path -Parent $PSScriptRoot
if ($Database -notmatch '^[a-zA-Z0-9_]+$') { throw "Invalid database name." }
if ($Port -lt 1 -or $Port -gt 65535) { throw "Invalid database port." }
if (-not $XamppPath) {
    foreach ($Candidate in @("C:\xampp", "D:\xampp")) {
        if (Test-Path (Join-Path $Candidate "mysql\bin\mysqldump.exe")) { $XamppPath = $Candidate; break }
    }
}
if (-not $XamppPath) { throw "XAMPP mysqldump was not found. Pass -XamppPath." }
$Dump = Join-Path $XamppPath "mysql\bin\mysqldump.exe"
if (-not (Test-Path $Dump)) { throw "mysqldump was not found at $Dump" }
$Directory = Join-Path $Root "storage\backups"
New-Item -ItemType Directory -Path $Directory -Force | Out-Null
$Suffix = (Get-Date -Format 'yyyyMMdd-HHmmss') + '-' + [Guid]::NewGuid().ToString('N').Substring(0,8)
$File = Join-Path $Directory "$Database-$Suffix.sql"
Write-Host "Creating a local plaintext backup of database '$Database'. Protect this folder; do not upload it to GitHub." -ForegroundColor Yellow
Write-Host "Enter the database password at the prompt. Press Enter only if your local database password is blank."
& $Dump "--host=$DbHost" "--port=$Port" "--user=$DbUser" --password --single-transaction --quick --hex-blob --default-character-set=utf8mb4 "--result-file=$File" $Database
if ($LASTEXITCODE -ne 0) {
    if (Test-Path $File) { Remove-Item -LiteralPath $File -Force }
    throw "Backup failed. The incomplete new backup file was removed. The database was not modified."
}
if (-not (Test-Path $File) -or (Get-Item $File).Length -eq 0) { throw "Backup output is missing or empty. Do not treat it as a valid backup." }
Write-Host "Backup written: $File" -ForegroundColor Green
Write-Host "A written file is not a verified restore. Test restoration into a separate database, and secure a separate copy of APP_KEY."
