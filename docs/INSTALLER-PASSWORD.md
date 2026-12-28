# Resume a first installation after password validation fails

Do not delete `hmis`, its tables, `.env`, or `APP_KEY`. The installer can resume an HMIS schema with no accounts. It will not reset existing account passwords.

With XAMPP MySQL running, update the existing clone on `main`, then run in Windows PowerShell 5.1:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File .\scripts\setup-xampp.ps1 -Demo -AdminEmail "YOUR_ADMIN_EMAIL" -GeneratePassword
```

Replace `YOUR_ADMIN_EMAIL` with your own email. `-GeneratePassword` generates a unique 32-character hexadecimal password inside PHP using `random_bytes(16)`. No password is placed in the command line. Save the password displayed in the local terminal; do not share a screenshot or redirect this output into shared logs. A password hash, not plaintext, is stored in the database. First sign-in requires a password change.

For an existing account, no new password is generated or printed. This is not a password-reset command. Omit `-Demo` when a workspace already contains records; demo seeding is for an empty training dataset only. No database reset or security-policy relaxation is needed.

Without `-GeneratePassword`, the PowerShell script now validates password length before invoking PHP and re-prompts when invalid. The server still enforces 12-72 bytes. English ASCII characters occupy one byte each; other characters may occupy more.

Standalone checks (no database access):

```powershell
C:\xampp\php\php.exe tests\installer_credentials.php
```
