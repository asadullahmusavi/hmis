#!/usr/bin/env python3
"""Isolated real-HTTP regression checks. Requires Python 3.10+, PHP and PDO SQLite.
Creates a temporary database, unique credentials and loopback server; never uses .env DB.
An optional HMIS_TEST_FFI=1 is used only in restricted evaluation environments.
"""
from __future__ import annotations
import base64
import http.cookiejar
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import sqlite3
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]
RESULTS: list[dict] = []

def check(name: str, condition: bool, detail: str = "") -> None:
    RESULTS.append({"name": name, "passed": bool(condition), **({"detail": detail} if not condition else {})})
    print(("PASS " if condition else "FAIL ") + name)

class Client:
    def __init__(self, base: str):
        self.base = base
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
    def request(self, path: str, data: dict | None = None) -> tuple[int, str, dict, str]:
        payload = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
        try:
            r = self.opener.open(urllib.request.Request(self.base + path, data=payload), timeout=10)
        except urllib.error.HTTPError as e:
            r = e
        return r.code, r.read().decode("utf-8"), dict(r.headers), urllib.parse.urlsplit(r.geturl()).path
    def form(self, path: str) -> dict:
        code, html, _, _ = self.request(path)
        if code != 200:
            raise RuntimeError(f"Cannot load {path}: {code}")
        fields = {}
        for name in ("_csrf", "_request_key", "_version"):
            found = re.search(r'name="' + name + r'" value="([^"]*)"', html)
            if found:
                fields[name] = found.group(1)
        return fields
    def login(self, email: str, password: str):
        return self.request("/login", {**self.form("/login"), "email": email, "password": password})

def main() -> int:
    php = os.environ.get("HMIS_PHP") or shutil.which("php")
    if not php:
        raise RuntimeError("PHP not found. Set HMIS_PHP to the PHP executable.")
    with tempfile.TemporaryDirectory(prefix="hmis-http-") as temp:
        db_file = Path(temp) / "http-test.sqlite"
        secret = "  HTTP-" + secrets.token_hex(12) + "  "
        new_secret = "  Changed-" + secrets.token_hex(12) + "  "
        env = {**os.environ, "APP_ENV": "testing", "DB_DRIVER": "sqlite", "DB_DATABASE": str(db_file),
               "APP_KEY": base64.b64encode(secrets.token_bytes(32)).decode(), "DEMO_MODE": "false",
               "SESSION_SECURE": "false", "HMIS_HTTP_SECRET": secret}
        setup = r'''
require 'app/bootstrap.php';
\App\Support\Migrator::run();
$db=\App\Support\Database::get();
foreach(['admin','reception','nurse','lab','cashier'] as $role) {
$db->insert('users',['name'=>'HTTP test '.$role,'email'=>$role.'@example.test',
'password_hash'=>password_hash(getenv('HMIS_HTTP_SECRET'),PASSWORD_DEFAULT),'role'=>$role,'active'=>1,
'must_change_password'=>$role==='admin'?1:0,'created_at'=>now(),'updated_at'=>now()]);
}
'''
        subprocess.run([php, "-d", "ffi.enable=true", "-r", setup], cwd=ROOT, env=env, check=True, capture_output=True)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0)); port = sock.getsockname()[1]
        base = f"http://127.0.0.1:{port}"
        log = open(Path(temp) / "server.log", "wb")
        server = subprocess.Popen([php, "-d", "ffi.enable=true", "-S", f"127.0.0.1:{port}", "-t", "public", "public/router.php"], cwd=ROOT, env=env, stdout=log, stderr=log)
        conn = None
        try:
            client = Client(base)
            for _ in range(100):
                try:
                    if client.request("/health")[0] == 200: break
                except (OSError, urllib.error.URLError): pass
                time.sleep(.05)
            else: raise RuntimeError("Test web server did not become ready.")
            conn = sqlite3.connect(db_file)
            def scalar(sql: str, args=()):
                return conn.execute(sql, args).fetchone()[0]
            code, html, headers, path = client.request("/dashboard")
            check("Anonymous patient workspace requires sign-in", code == 200 and path == "/login")
            cookie = headers.get("Set-Cookie", "").lower()
            # An initial health check may already set the cookie; inspect a fresh client's response.
            fresh = Client(base); _, _, first_headers, _ = fresh.request("/login")
            cookie = first_headers.get("Set-Cookie", "").lower()
            check("Session cookie uses HttpOnly and SameSite=Lax", "httponly" in cookie and "samesite=lax" in cookie)
            check("Authenticated pages have restrictive CSP", "frame-ancestors 'none'" in headers.get("Content-Security-Policy", ""))
            check("Responses forbid caching clinical pages", "no-store" in headers.get("Cache-Control", ""))
            check("PHP version header is removed", "X-Powered-By" not in headers)
            check("Missing CSRF is rejected over HTTP", client.request("/login", {"email":"admin@example.test","password":secret})[0] == 419)
            code, html, _, path = client.login("admin@example.test", secret)
            check("First sign-in requires a password change", code == 200 and path == "/account")
            code, _, _, path = client.request("/modules/patients")
            check("First-password gate protects application routes", path == "/account")
            result = client.request("/account/password", {**client.form("/account"), "current_password":secret,"password":new_secret,"password_confirmation":new_secret})
            check("Password change with surrounding spaces succeeds", result[0] == 200 and result[3] == "/dashboard")
            relogin = Client(base)
            check("Changed password preserves its exact bytes at login", relogin.login("admin@example.test",new_secret)[3] == "/dashboard")
            for path in ["/.env","/database/schema.mysql.sql","/app/bootstrap.php"]:
                check("Private project path is not exposed: " + path, client.request(path)[0] == 404)
            fields=client.form("/modules/patients/create")
            patient={"name":"HTTP synthetic <script>alert(1)</script>","father_name":"Synthetic","sex":"female","date_of_birth":"1995-01-02","birth_date_estimated":"exact","province":"Kabul","preferred_language":"Dari","consent_status":"not_recorded","national_id":"NOT-A-REAL-TAZKIRA"}
            invalid=client.request("/modules/patients",{**fields,**patient,"date_of_birth":"2999-01-01"})
            check("Invalid registration retains an actionable validation message", invalid[3].endswith("/create") and "future" in invalid[1])
            check("Invalid registration creates no patient", scalar("SELECT COUNT(*) FROM patients") == 0)
            fields=client.form("/modules/patients/create")
            saved=client.request("/modules/patients",{**fields,**patient})
            check("Valid patient form persists and redirects to record", saved[0]==200 and saved[3]=="/modules/patients/1")
            check("Stored text is escaped in the rendered patient record", "&lt;script&gt;alert(1)&lt;/script&gt;" in saved[1] and "<script>alert(1)</script>" not in saved[1])
            check("Tazkira value is encrypted and hidden in HTML", scalar("SELECT national_id FROM patients WHERE id=1")!="NOT-A-REAL-TAZKIRA" and "NOT-A-REAL-TAZKIRA" not in saved[1])
            client.request("/modules/patients",{**fields,**patient})
            check("Repeated patient submission is idempotent over HTTP", scalar("SELECT COUNT(*) FROM patients")==1)
            saved=client.request("/modules/services",{**client.form("/modules/services/create"),"name":"Synthetic service","price":"125.75","status":"active"})
            check("Service catalog form persists exact minor-unit price", saved[3]=="/modules/services/1" and scalar("SELECT price_minor FROM service_catalog WHERE id=1")==12575)
            code, html, _, _ = client.request("/modules/services?status=active&page=999")
            check("Status filter retains matching records and clamps out-of-range pagination", code == 200 and "Synthetic service" in html and 'value="active" selected' in html and 'Page 1 / 1' in html)
            code, html, _, _ = client.request("/modules/services?status=active&q=nonexistent-search")
            check("Combined filters produce a useful empty state", code == 200 and "No matching records" in html and "Synthetic service" not in html)
            code, html, _, _ = client.request("/modules/services?status%5B%5D=active")
            check("Malformed filter values are ignored safely", code == 200 and "Synthetic service" in html)
            code, html, _, _ = client.request("/modules/appointments?today=1")
            check("Today's appointment filter is retained in the form", code == 200 and 'value="1" selected' in html)
            saved=client.request("/modules/invoices",{**client.form("/modules/invoices/create"),"patient_id":"1","items[0][service_id]":"1","items[0][quantity]":"2","items[0][price]":"0.01","discount":"0"})
            check("Invoice ignores tampered client-side prices", saved[3]=="/modules/invoices/1" and scalar("SELECT total_minor FROM invoices WHERE id=1")==25150)
            payment={"invoice_id":"1","amount":"100.25","method":"cash","reference":"HTTP synthetic"}
            fields=client.form("/modules/payments/create")
            saved=client.request("/modules/payments",{**fields,**payment})
            check("Payment form creates a receipt and updates the ledger", saved[3]=="/modules/payments/1" and scalar("SELECT paid_minor FROM invoices WHERE id=1")==10025)
            client.request("/modules/payments",{**fields,**payment})
            check("Repeated payment form does not collect twice", scalar("SELECT COUNT(*) FROM payments")==1)
            over=client.request("/modules/payments",{**client.form("/modules/payments/create"),**payment,"amount":"1000"})
            check("Overpayment displays an error and preserves the balance", "outstanding balance" in over[1] and scalar("SELECT paid_minor FROM invoices WHERE id=1")==10025)
            reception=Client(base); reception.login("reception@example.test",secret)
            check("Reception can read registration records", reception.request("/modules/patients/1")[0]==200)
            check("Reception cannot read clinical encounter records", reception.request("/modules/encounters")[0]==403)
            check("Reception cannot open user administration", reception.request("/users")[0]==403)
            check("Reception cannot look up pharmacy reference data", reception.request("/references?module=prescriptions&field=medicine_id")[0]==403)
            nurse=Client(base); nurse.login("nurse@example.test",secret)
            check("Nurse cannot create an invoice by direct POST", nurse.request("/modules/invoices",{**nurse.form("/dashboard"),"_request_key":secrets.token_hex(24)})[0]==403)
            check("Unauthorized write did not create an invoice", scalar("SELECT COUNT(*) FROM invoices")==1)
            locale=client.request("/locale",{**client.form("/dashboard"),"locale":"ps"})
            check("Pashto switches document to RTL", 'dir="rtl"' in locale[1] and 'lang="ps"' in locale[1])
            token=client.form("/dashboard");out=client.request("/logout",token)
            check("Logout removes access to patient records", out[3]=="/login" and client.request("/modules/patients/1")[3]=="/login")
            check("No request generated an internal server error", " 500 " not in (Path(temp)/"server.log").read_text(errors="replace"))
        finally:
            if conn is not None: conn.close()
            server.terminate()
            try: server.wait(timeout=5)
            except subprocess.TimeoutExpired: server.kill(); server.wait()
            log.close()
    report={"suite":"Real loopback HTTP form and access-control regression", "database":"Temporary SQLite; not MariaDB", "tests":len(RESULTS), "passed":sum(r["passed"] for r in RESULTS), "failed":sum(not r["passed"] for r in RESULTS), "results":RESULTS}
    if os.environ.get("HMIS_HTTP_REPORT"):
        Path(os.environ["HMIS_HTTP_REPORT"]).write_text(json.dumps(report,indent=2))
    print(f"\n{report['passed']} passed; {report['failed']} failed; {report['tests']} tests.")
    return 1 if report["failed"] else 0

if __name__=="__main__":
    try: sys.exit(main())
    except Exception as error:
        print(f"HTTP test setup/execution failed: {error}",file=sys.stderr)
        sys.exit(2)
