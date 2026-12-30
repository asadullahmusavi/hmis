# Windows PowerShell 5.1 runtime smoke test. Uses a temporary mock PHP process,
# fictional credentials and no database or real .env. Nothing authenticates remotely.
$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest
$Root = Split-Path -Parent $PSScriptRoot
$Temp = Join-Path ([IO.Path]::GetTempPath()) ('hmis recovery test ' + [Guid]::NewGuid().ToString('N'))
$Scripts = Join-Path $Temp 'scripts'
$Xampp = Join-Path $Temp 'xampp test'
$PhpDir = Join-Path $Xampp 'php'
$global:HmisRecoveryMismatch = $false
$global:HmisRecoveryPrompts = 0
$global:HmisRecoverySynthetic = "Synthetic-only-$([char]0x062A)-$([char]0x0394)-2026" + '"' + "'"
function Read-Host {
    param([string]$Prompt, [switch]$AsSecureString)
    if (-not $AsSecureString) { return 'synthetic@example.test' }
    $global:HmisRecoveryPrompts++
    $Value = $global:HmisRecoverySynthetic
    if ($global:HmisRecoveryMismatch -and $global:HmisRecoveryPrompts -eq 2) { $Value += '-mismatch' }
    return (ConvertTo-SecureString $Value -AsPlainText -Force)
}
try {
    $null = New-Item -ItemType Directory -Path $Scripts, $PhpDir -Force
    [IO.File]::WriteAllText((Join-Path $Temp '.env'), '# Synthetic fixture only')
    Copy-Item (Join-Path $Root 'scripts\reset-admin-password.ps1') $Scripts
    # The subprocess validates JSON, the full path (including spaces), and UTF-8.
    # It emits neither the password nor the request contents.
    $Source = @'
using System;
using System.IO;
using System.Text;
using System.Collections.Generic;
using System.Web.Script.Serialization;
public static class RecoveryPipeFixture {
    public static int Main(string[] args) {
        if (args.Length != 1 || !args[0].EndsWith("reset-admin-password.php")) return 2;
        using (var reader = new StreamReader(Console.OpenStandardInput(), new UTF8Encoding(false, true), false)) {
            var data = new JavaScriptSerializer().Deserialize<Dictionary<string, string>>(reader.ReadToEnd());
            return data["email"] == "synthetic@example.test" &&
                data["password"] == "Synthetic-only-\u062A-\u0394-2026\"'" ? 0 : 3;
        }
    }
}
'@
    Add-Type -TypeDefinition $Source -Language CSharp -ReferencedAssemblies 'System.Web.Extensions.dll' -OutputAssembly (Join-Path $PhpDir 'php.exe') -OutputType ConsoleApplication
    & (Join-Path $Scripts 'reset-admin-password.ps1') -XamppPath $Xampp
    if ($global:HmisRecoveryPrompts -ne 2) { throw 'Password confirmation prompt missing.' }
    Write-Host 'PASS Hidden confirmation and Unicode stdin delivery on Windows PowerShell 5.1'
    $global:HmisRecoveryMismatch = $true; $global:HmisRecoveryPrompts = 0; $Rejected = $false
    try { & (Join-Path $Scripts 'reset-admin-password.ps1') -XamppPath $Xampp }
    catch { if ($_.Exception.Message -notlike '*Passwords do not match*') { throw }; $Rejected = $true }
    if (-not $Rejected) { throw 'Mismatched confirmation was accepted.' }
    Write-Host 'PASS Mismatched password stops before recovery'
} finally {
    if (Test-Path $Temp) { Remove-Item $Temp -Recurse -Force }
    Remove-Variable -Scope Global -Name HmisRecoveryMismatch,HmisRecoveryPrompts,HmisRecoverySynthetic -ErrorAction SilentlyContinue
}
