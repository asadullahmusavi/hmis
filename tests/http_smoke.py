#!/usr/bin/env python3
"""Isolated real-HTTP regression checks. Requires Python 3.10+, PHP and PDO SQLite.
Creates a temporary database, unique credentials and loopback server; never uses .env DB.
An optional HMIS_TEST_FFI=1 is used only in restricted evaluation environments.
"""
from __future__ import annotations
import base64
import calendar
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
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo
from browser_layout import run_browser_checks

ROOT = Path(__file__).resolve().parents[1]
RESULTS: list[dict] = []

def check(name: str, condition: bool, detail: str = "") -> None:
    RESULTS.append({"name": name, "passed": bool(condition), **({"detail": detail} if not condition else {})})
    print(("PASS " if condition else "FAIL ") + name + ((" — " + detail) if not condition and detail else ""))

class Client:
    def __init__(self, base: str):
        self.base = base
        self.jar = http.cookiejar.CookieJar()
        self.opener = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
    def request(self, path: str, data: dict | None = None, headers: dict | None = None) -> tuple[int, str, dict, str]:
        payload = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
        try:
            r = self.opener.open(urllib.request.Request(self.base + path, data=payload, headers=headers or {}), timeout=10)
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
\App\Support\FinanceMigration::run();
\App\Support\PatientRecoveryMigration::migrate();
$db=\App\Support\Database::get();
foreach(['admin','reception','nurse','lab','cashier','manager','doctor'] as $role) {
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
        server = subprocess.Popen([php, "-d", "ffi.enable=true", "-d", "display_errors=1", "-d", "log_errors=1", "-d", "error_reporting=-1", "-S", f"127.0.0.1:{port}", "-t", "public", "public/router.php"], cwd=ROOT, env=env, stdout=log, stderr=log)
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
            new_fields=client.form("/modules/patients/create")
            lookup=client.request("/intake/duplicates",{**new_fields,**{k:v for k,v in patient.items() if k!="national_id"}})
            review=json.loads(lookup[1])
            check("Private duplicate lookup returns a candidate, not national ID or phone", lookup[0]==200 and review["candidates"][0]["id"]==1 and "national_id" not in review["candidates"][0] and "phone" not in review["candidates"][0])
            duplicate=client.request("/modules/patients",{**new_fields,**patient})
            check("Registration without review rejects duplicate and retains safe data",duplicate[3].endswith("/create") and 'Possible duplicate patients found' in duplicate[1] and 'data-duplicate-ack' in duplicate[1] and 'NOT-A-REAL-TAZKIRA' not in duplicate[1] and scalar("SELECT COUNT(*) FROM patients")==1)
            check("Duplicate lookup requires CSRF",client.request("/intake/duplicates",{"name":patient["name"]})[0]==419)
            saved=client.request("/modules/services",{**client.form("/modules/services/create"),"name":"Synthetic service","price":"125.75","status":"active"})
            check("Service catalog form persists exact minor-unit price", saved[3]=="/modules/services/1" and scalar("SELECT price_minor FROM service_catalog WHERE id=1")==12575)
            code, html, _, _ = client.request("/modules/services?status=active&page=999")
            check("Status filter retains matching records and clamps out-of-range pagination", code == 200 and "Synthetic service" in html and 'value="active" selected' in html and 'Page 1 / 1' in html)
            code, html, _, _ = client.request("/modules/services?status=active&q=nonexistent-search")
            check("Combined filters produce a useful empty state", code == 200 and "No matching records" in html and "Synthetic service" not in html)
            for literal in ["%","_","!"]:
                literal_result=client.request("/modules/services?"+urllib.parse.urlencode({"q":literal}))
                check("Literal search does not expand wildcard "+literal,literal_result[0]==200 and "No matching records" in literal_result[1] and "Synthetic service" not in literal_result[1])
            code, html, _, _ = client.request("/modules/services?status%5B%5D=active")
            check("Malformed filter values are ignored safely", code == 200 and "Synthetic service" in html)
            code, html, _, _ = client.request("/modules/appointments?today=1")
            check("Today's appointment filter is retained in the form", code == 200 and 'value="1" selected' in html)
            saved=client.request("/modules/invoices",{**client.form("/modules/invoices/create"),"patient_id":"1","items[0][service_id]":"1","items[0][quantity]":"2","items[0][price]":"0.01","discount":"0"})
            check("Invoice ignores tampered client-side prices", saved[3]=="/modules/invoices/1" and scalar("SELECT total_minor FROM invoices WHERE id=1")==25150)
            invoice_number=scalar("SELECT number FROM invoices WHERE id=1")
            billing=client.request("/modules/invoices?q="+invoice_number)
            check("Invoice number search and filtered billing totals",billing[0]==200 and invoice_number in billing[1] and 'class="billing-summary"' in billing[1] and "251.50 AFN" in billing[1])
            today_invoice=scalar("SELECT SUBSTR(created_at,1,10) FROM invoices WHERE id=1")
            dated=client.request("/modules/invoices?from="+today_invoice+"&through="+today_invoice+"&per_page=50")
            check("Inclusive billing date range and bounded page-size control",dated[0]==200 and invoice_number in dated[1] and 'name="per_page"' in dated[1] and 'value="50" selected' in dated[1])
            outside=client.request("/modules/invoices?from=1900-01-01&through=1900-01-02")
            check("Billing date filters exclude unrelated issue dates",outside[0]==200 and invoice_number not in outside[1])
            check("Reversed billing date range is rejected",client.request("/modules/invoices?from=2026-12-31&through=2026-01-01")[0]==422)
            check("Invalid page size falls back to safe default",'value="20" selected' in client.request("/modules/invoices?per_page=999999")[1])
            check("Invoice list exposes collectible balance and direct collection action",'Outstanding balance' in billing[1] and 'class="button compact collect-action"' in billing[1] and 'aria-label="Collect payment #1"' in billing[1])
            malformed=client.request("/modules/invoices",{**client.form("/modules/invoices/create"),"patient_id":"1","items":"malformed","discount":"0"})
            check("Malformed invoice lines return editable validation form without creating an invoice",malformed[0]==200 and "Add between 1 and 20 invoice lines" in malformed[1] and 'id="invoice-service-0"' in malformed[1] and scalar("SELECT COUNT(*) FROM invoices")==1)
            scoped_payment=client.request("/modules/payments/create?invoice_id=1")
            check("Payment form shows selected invoice and exact outstanding amount",scoped_payment[0]==200 and 'data-remaining-minor="25150"' in scoped_payment[1] and 'data-pay-full' in scoped_payment[1] and 'value="print"' in scoped_payment[1])
            payment={"invoice_id":"1","amount":"100.25","method":"cash","reference":"HTTP synthetic"}
            fields=client.form("/modules/payments/create")
            saved=client.request("/modules/payments",{**fields,**payment})
            check("Payment form creates a receipt and updates the ledger", saved[3]=="/modules/payments/1" and scalar("SELECT paid_minor FROM invoices WHERE id=1")==10025)
            client.request("/modules/payments",{**fields,**payment})
            check("Repeated payment form does not collect twice", scalar("SELECT COUNT(*) FROM payments")==1)
            reprint=client.request("/modules/payments",{**fields,**payment,"_next":"print"})
            check("Save and print replay opens existing receipt, not another payment",reprint[3]=="/printing/document/receipt/1" and scalar("SELECT COUNT(*) FROM payments")==1)
            receipt_number=scalar("SELECT receipt_number FROM payments WHERE id=1")
            payments=client.request("/modules/payments?q="+receipt_number+"&invoice_id=1")
            check("Receipt search and invoice scope retain correct payment totals",payments[0]==200 and receipt_number in payments[1] and 'name="invoice_id" value="1"' in payments[1] and "100.25 AFN" in payments[1])
            detail=client.request("/modules/invoices/1")
            check("Invoice links to authorized payment history and receipts",detail[0]==200 and 'href="/modules/payments/1"' in detail[1] and 'href="/printing/document/receipt/1"' in detail[1])
            check("Current balance in payment picker comes from server", 'data-remaining-minor="15125"' in client.request("/modules/payments/create?invoice_id=1")[1])
            refreshed=client.request("/references?module=payments&field=invoice_id&q=no-matching-invoice&selected=1")
            candidates=json.loads(refreshed[1])
            check("Payment lookup refresh retains a valid selected invoice outside search results",refreshed[0]==200 and len(candidates)==1 and candidates[0]["id"]==1 and candidates[0]["remaining_minor"]==15125)
            over=client.request("/modules/payments",{**client.form("/modules/payments/create"),**payment,"amount":"1000"})
            check("Overpayment displays an error and preserves the balance", "outstanding balance" in over[1] and scalar("SELECT paid_minor FROM invoices WHERE id=1")==10025)
            # Print preview works before the optional settings migration.
            preview=client.request("/printing/document/invoice/1")
            check("Itemized invoice preview uses stored money and excludes national identifier",preview[0]==200 and "251.50 AFN" in preview[1] and "151.25 AFN" in preview[1] and "Synthetic service" in preview[1] and "NOT-A-REAL-TAZKIRA" not in preview[1])
            check("Printing uses standalone paper and no application navigation", 'class="print-sheet' in preview[1] and 'id="module-navigation"' not in preview[1])
            check("Print preview does not auto-install settings",scalar("SELECT COUNT(*) FROM sqlite_master WHERE name='print_settings'")==0)
            subprocess.run([php,"-d","ffi.enable=true","scripts/upgrade-printing.php","--apply"],cwd=ROOT,env=env,check=True,capture_output=True)
            check("Print settings migration is additive",scalar("SELECT COUNT(*) FROM print_settings")==1 and scalar("SELECT paid_minor FROM invoices WHERE id=1")==10025)
            print_url="/printing/document/invoice/1?p_paper=custom&p_width_mm=170&p_height_mm=240&p_margin=10"
            preview=client.request(print_url)
            check("Custom page preview respects validated dimensions",preview[0]==200 and "paper-custom" in preview[1] and "width_mm=170" in preview[1])
            check("Print stylesheet emits safe custom size", "size: 170mm 240mm" in client.request("/printing/style?paper=custom&orientation=portrait&margin=10&width_mm=170&height_mm=240")[1])
            check("Custom stylesheet rejects inadequate printable area",client.request("/printing/style?paper=custom&orientation=portrait&margin=20&width_mm=70&height_mm=90")[0]==400)
            check("Unallowlisted print paper is rejected",client.request("/printing/document/invoice/1?p_paper=invalid")[0]==422)
            token=re.search(r'name="preview_token" value="([a-f0-9]{48})"',preview[1]).group(1)
            req={**client.form(print_url),"preview_token":token}
            check("Print request requires CSRF",client.request("/printing/request",{"preview_token":token})[0]==419)
            check("Print request is recorded without changing financial amounts",client.request("/printing/request",req)[0]==200 and scalar("SELECT COUNT(*) FROM audit_logs WHERE action='print_requested' AND entity='printing_invoice' AND entity_id=1")==1 and scalar("SELECT paid_minor FROM invoices WHERE id=1")==10025)
            for paper in ["roll58","roll80"]:
                thermal_invoice=client.request("/printing/document/invoice/1?p_paper="+paper+"&p_tone=accent")
                thermal_receipt=client.request("/printing/document/receipt/1?p_paper="+paper)
                check("Thermal invoice "+paper+" keeps itemized amounts and status in stacked layout",thermal_invoice[0]==200 and "thermal-item-list" in thermal_invoice[1] and "Synthetic service" in thermal_invoice[1] and "251.50 AFN" in thermal_invoice[1] and "151.25 AFN" in thermal_invoice[1] and "tone-mono" in thermal_invoice[1] and "data-print-preset" in thermal_invoice[1])
                check("Thermal receipt "+paper+" reproduces recorded payment",thermal_receipt[0]==200 and "paper-"+paper in thermal_receipt[1] and "100.25 AFN" in thermal_receipt[1] and "print-total-emphasis" in thermal_receipt[1])
            check("Thermal layouts are not allowed for clinical reports",client.request("/printing/sample/lab?p_paper=roll58")[0]==422)
            check("Thermal previews do not mutate billing",scalar("SELECT paid_minor FROM invoices WHERE id=1")==10025 and scalar("SELECT COUNT(*) FROM payments")==1)
            check("Print audit and settings are available to administrators",client.request("/printing/audit")[0]==200 and "Print requested" in client.request("/printing/audit")[1] and client.request("/printing/settings")[0]==200)
            for kind in ["invoice","receipt","prescription","lab","imaging","admission","patient","vitals","encounter","report","finance-report","journal","supplier","reconciliation","audit"]:
                sample=client.request("/printing/sample/"+kind)
                check("Synthetic print sample: "+kind,sample[0]==200 and "SAMPLE — NOT FOR CLINICAL OR FINANCIAL USE" in sample[1])
            reception=Client(base); reception.login("reception@example.test",secret)
            check("Reception can read registration records", reception.request("/modules/patients/1")[0]==200)
            check("Reception cannot read clinical encounter records", reception.request("/modules/encounters")[0]==403)
            check("Print permission protects patient invoices, settings and audit",reception.request("/printing/document/invoice/1")[0]==403 and reception.request("/printing/settings")[0]==403 and reception.request("/printing/audit")[0]==403)
            check("Thermal layout does not bypass source permissions",reception.request("/printing/document/invoice/1?p_paper=roll58")[0]==403 and reception.request("/printing/document/receipt/1?p_paper=roll80")[0]==403)
            check("Unauthorized users cannot retrieve payable invoice lookup",reception.request("/references?module=payments&field=invoice_id")[0]==403)
            check("Print token is bound to the session",reception.request("/printing/request",{**reception.form("/dashboard"),"preview_token":token})[0]==422)
            check("Reception cannot open user administration", reception.request("/users")[0]==403)
            check("Reception cannot look up pharmacy reference data", reception.request("/references?module=prescriptions&field=medicine_id")[0]==403)
            nurse=Client(base); nurse.login("nurse@example.test",secret)
            check("Nurse cannot create an invoice by direct POST", nurse.request("/modules/invoices",{**nurse.form("/dashboard"),"_request_key":secrets.token_hex(24)})[0]==403)
            check("Unauthorized write did not create an invoice", scalar("SELECT COUNT(*) FROM invoices")==1)
            # Stage 3: exercise the actual HTTP board, not only domain methods.
            # All fixture records live exclusively in this temporary SQLite DB.
            conn.execute("INSERT INTO departments(id,name,code,status,created_at,updated_at) VALUES(1,'Synthetic ward department','HTTP-WARD','active',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)")
            conn.execute("INSERT INTO wards(id,name,department_id,floor,created_at,updated_at) VALUES(1,'Synthetic test ward',1,'1',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)")
            for bed_id, label, state in [(1,'HTTP-BED-A','available'),(2,'HTTP-BED-B','available'),(3,'HTTP-BED-C','cleaning')]:
                conn.execute("INSERT INTO beds(id,label,ward_id,status,created_at,updated_at) VALUES(?,?,1,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(bed_id,label,state))
            doctor_id=scalar("SELECT id FROM users WHERE role='doctor'")
            conn.execute("INSERT INTO admissions(id,patient_id,bed_id,current_bed_id,current_patient_id,doctor_id,reason,admitted_at,status,created_at,updated_at) VALUES(1,1,1,1,1,?,'Synthetic admission',CURRENT_TIMESTAMP,'active',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(doctor_id,))
            conn.commit()
            code, html, _, _ = client.request("/bed-board")
            check("Board shows occupancy separately from physical bed status", code==200 and 'data-bed-id="1" data-bed-state="occupied"' in html and 'data-bed-id="2" data-bed-state="available"' in html and 'data-bed-id="3" data-bed-state="cleaning"' in html)
            check("Only active assigned beds are draggable", html.count('data-bed-drag')==1 and html.count('data-bed-drop')==1)
            check("New ward overview and illustrated bed map render", 'ward-nav-card' in html and html.count('class="bed-drawing"')==3 and 'ward-board-map' in html)
            code, list_html, _, _=client.request("/bed-board?view=list&q=HTTP-BED-B")
            check("Bed list mode and search use the real bed records", code==200 and 'ward-board-list' in list_html and 'data-bed-id="2"' in list_html and 'data-bed-id="1"' not in list_html and 'data-bed-id="3"' not in list_html)
            code, filtered_html, _, _=client.request("/bed-board?ward=1&state=cleaning&view=list")
            check("Bed list retains ward and state filters", code==200 and 'ward-board-list' in filtered_html and 'data-bed-id="3"' in filtered_html and 'data-bed-id="1"' not in filtered_html)
            code, unknown_html, _, _=client.request("/bed-board?q=DOES-NOT-EXIST")
            check("Bed search has a helpful empty state", code==200 and 'No matching beds' in unknown_html and 'data-bed-id=' not in unknown_html)
            check("Board renders an accessible non-drag transfer selection", 'id="source-admission"' in html and 'Select destination' in html)
            check("Bed board exposes identity for authorized admin", "HTTP synthetic &lt;script&gt;alert(1)&lt;/script&gt;" in html)
            code, html, _, _ = client.request("/bed-board?state=cleaning")
            check("Ward board status filter returns only matching beds", code==200 and 'data-bed-id="3"' in html and 'data-bed-id="1"' not in html)
            manager=Client(base); manager.login("manager@example.test",secret)
            code, html, _, _ = manager.request("/bed-board")
            check("Capacity-only manager sees occupancy without patient identity", code==200 and 'data-bed-state="occupied"' in html and "HTTP synthetic" not in html and 'data-bed-drag' not in html)
            code, hidden_html, _, _=manager.request("/bed-board?q=HTTP+synthetic")
            check("Capacity-only search cannot discover patient names", code==200 and 'No matching beds' in hidden_html and 'data-bed-id=' not in hidden_html)
            check("Manager cannot request patient transfer preview", manager.request("/bed-board?admission=1&bed=2")[0]==403)
            check("Nurse sees read-only assigned bed information", nurse.request("/bed-board")[0]==200 and 'data-bed-drag' not in nurse.request("/bed-board")[1])
            lab=Client(base); lab.login("lab@example.test",secret)
            check("Laboratory role cannot open bed board directly", lab.request("/bed-board")[0]==403)
            check("Lab dashboard has its role workspace but no bed-board link", "Laboratory workspace" in lab.request("/dashboard")[1] and 'href="/bed-board"' not in lab.request("/dashboard")[1])
            # Page locals must not overwrite the module registry used by the
            # sidebar. Compare the actual navigation, not the page's own cards.
            def sidebar_links(body):
                navigation = re.search(r'<nav\b[^>]*id="module-navigation"[^>]*>(.*?)</nav>',body,re.S)
                return set(re.findall(r'href="(/modules/[a-z_]+)"',navigation.group(1))) if navigation else set()

            for actor, name in [(client,"admin"),(lab,"lab"),(manager,"manager"),(nurse,"nurse"),(reception,"reception")]:
                dashboard_code, dashboard_body, _, _ = actor.request("/dashboard")
                directory_code, directory_body, _, _ = actor.request("/workspace")
                before, after = sidebar_links(dashboard_body), sidebar_links(directory_body)
                check("Directory preserves complete authorized sidebar: "+name,
                      dashboard_code==200 and directory_code==200 and bool(before) and before==after)
                check("Directory has no leaked PHP warnings: "+name,
                      "Undefined array key" not in directory_body and "Warning</b>" not in directory_body and "D:\\hmis" not in directory_body)
            check("Admin sidebar contains all 27 registered modules",len(sidebar_links(client.request("/workspace")[1]))==27)
            check("Module directory excludes unauthorized modules", lab.request("/workspace")[0]==200 and 'href="/modules/labs"' in lab.request("/workspace")[1] and 'href="/modules/patients"' not in lab.request("/workspace")[1])
            check("Known zero-count queue filters remain active", 'value="resulted" selected' in lab.request("/modules/labs?status=resulted")[1])
            code, html, _, _ = client.request("/modules/admissions/create?bed_id=2")
            check("Available bed is preselected in admission form", code==200 and re.search(r'<option value="2"\s+selected[^>]*>HTTP-BED-B',html) is not None and 'data-selected-bed' in html)
            context=client.request("/intake/admission-context",{**client.form("/modules/admissions/create"),"patient_id":"1","bed_id":"2"})
            details=json.loads(context[1])
            check("Admission context identifies patient, active admission and real ward",context[0]==200 and int(details["patient"]["id"])==1 and int(details["active"]["id"])==1 and details["bed"]["ward"]=="Synthetic test ward")
            blocked=client.request("/modules/admissions",{**client.form("/modules/admissions/create"),"patient_id":"1","bed_id":"2","doctor_id":str(doctor_id),"reason":"Synthetic duplicate admission","_admission_confirm":"1"})
            check("Confirmed form cannot duplicate an active admission",blocked[3].endswith("/create") and "already has an active admission" in blocked[1] and scalar("SELECT COUNT(*) FROM admissions")==1)
            check("Lab cannot access admission context",lab.request("/intake/admission-context",{**lab.form("/dashboard"),"patient_id":"1"})[0]==403)
            code, html, _, _=client.request("/modules/beds/create?ward_id=1")
            check("Add bed from a ward preselects that ward", code==200 and re.search(r'<option value="1"\s+selected[^>]*>Synthetic test ward',html) is not None)
            preview="/bed-board?admission=1&bed=2&source=1&version=1"
            code, html, _, _ = client.request(preview)
            check("Transfer preview names both beds without mutating records", code==200 and 'data-transfer-review' in html and "HTTP-BED-A" in html and "HTTP-BED-B" in html and scalar("SELECT current_bed_id FROM admissions WHERE id=1")==1)
            payload={**client.form(preview),"admission_id":"1","bed_id":"2","_source_bed":"1","_expected_version":"1","transfer_reason":"Synthetic board transfer","confirm":"1"}
            denied=nurse.request("/bed-board/transfer",{**payload,**nurse.form("/dashboard")})
            check("Read-only staff cannot submit transfer directly", denied[0]==403 and scalar("SELECT current_bed_id FROM admissions WHERE id=1")==1)
            check("Board transfer enforces CSRF", client.request("/bed-board/transfer",{k:v for k,v in payload.items() if k!="_csrf"})[0]==419)
            invalid=client.request("/bed-board/transfer",{**payload,"confirm":""})
            check("Transfer requires explicit review confirmation", "Confirm the patient" in invalid[1] and scalar("SELECT current_bed_id FROM admissions WHERE id=1")==1)
            invalid=client.request("/bed-board/transfer",{**payload,"_expected_version":"999"})
            check("Stale preview is rejected before transfer", "admission changed" in invalid[1] and scalar("SELECT current_bed_id FROM admissions WHERE id=1")==1)
            invalid=client.request("/bed-board/transfer",{**payload,"bed_id":"3"})
            check("Cleaning bed cannot be selected by a tampered POST", "not available" in invalid[1] and scalar("SELECT current_bed_id FROM admissions WHERE id=1")==1)
            saved=client.request("/bed-board/transfer",payload)
            check("Confirmed board transfer redirects and updates authoritative bed", saved[0]==200 and saved[3]=="/bed-board" and scalar("SELECT current_bed_id FROM admissions WHERE id=1")==2)
            check("Board transfer retains history and marks previous bed for cleaning", scalar("SELECT COUNT(*) FROM admission_transfers WHERE admission_id=1")==1 and scalar("SELECT status FROM beds WHERE id=1")=="cleaning")
            repeated=client.request("/bed-board/transfer",payload)
            check("Replayed board form cannot create another transfer", "admission changed" in repeated[1] and scalar("SELECT COUNT(*) FROM admission_transfers WHERE admission_id=1")==1)
            check("Stale drag preview cannot silently switch the source bed", "source admission changed" in client.request("/bed-board?admission=1&bed=3&source=1&version=1")[1] or "not available" in client.request("/bed-board?admission=1&bed=3&source=1&version=1")[1])
            check("Occupied bed record has no edit action", 'href="/modules/beds/2/edit"' not in client.request("/modules/beds/2")[1])
            check("Card display renders escaped patient identity", 'module-record-card' in client.request("/modules/patients?view=cards")[1] and "HTTP synthetic &lt;script&gt;alert(1)&lt;/script&gt;" in client.request("/modules/patients?view=cards")[1])
            module_keys=["patients","appointments","encounters","vitals","notes","allergies","admissions","labs","radiology","prescriptions","medicines","stock","invoices","payments","services","expenses","surgeries","maternity","blood","referrals","staff","departments","wards","beds","suppliers","purchases","assets"]
            for key in module_keys:
                code, html, _, _ = client.request("/modules/"+key+"?view=cards")
                check("Shared card workspace loads: "+key, code==200 and 'class="view-switch"' in html)
            check("Patient form groups identity and contact fields", 'Patient identity' in client.request("/modules/patients/create")[1] and 'Contact information' in client.request("/modules/patients/create")[1])
            # One hospital workstation design and its independent module geometry.
            obsolete=["app.css","workspace.css","hci.css","interface.css","clinical-workspaces.css","workspace-2028.css","workspace-refinement.css","reference-ui.css","appearance.css","theme-preferences.js","reference-ui.js","hospital-layout.css","hospital-ui.css","hospital-hero.css","hospital-compact.css","hospital-visits.css"]
            for route in ["/dashboard","/modules/patients","/modules/invoices","/bed-board","/accounting","/hr","/users","/account","/reports"]:
                code,markup,_,_=client.request(route)
                check("Single hospital design system on "+route, code==200 and all(re.search(r'/assets/'+re.escape(asset)+r'\?v=[1-9]\d*(?=["\'])',markup) is not None for asset in ["crux-layout.css","crux-tokens.css","crux-components.css","crux-patterns.css"]) and 'class="topbar hospital-header"' in markup and not any('/assets/'+asset in markup for asset in obsolete))
            check("Former screen themes are removed from source",all(not (ROOT/"public"/"assets"/asset).exists() for asset in obsolete))
            palette_source=(ROOT/"public"/"assets"/"crux-tokens.css").read_text(encoding="utf-8")
            tokens=dict(re.findall(r"(--[a-z0-9-]+)\s*:\s*(#[0-9a-fA-F]{6})\s*;",palette_source))
            def luminance(value):
                channels=[int(value[i:i+2],16)/255 for i in (1,3,5)]
                linear=[v/12.92 if v<=0.04045 else ((v+0.055)/1.055)**2.4 for v in channels]
                return sum(a*b for a,b in zip(linear,(0.2126,0.7152,0.0722)))
            for foreground,background,threshold in [
                ("--ink","--surface",4.5),("--muted","--surface",4.5),("--ink","--canvas",4.5),("--muted","--canvas",4.5),
                ("--link-ink","--surface",4.5),("--link-ink","--primary-light",4.5),
                ("#ffffff","--primary",4.5),("#ffffff","--primary-hover",4.5),
                ("--header-ink","--header",4.5),("--header-muted","--header",4.5),
                ("--success-ink","--success-bg",4.5),("--warning-ink","--warning-bg",4.5),
                ("--danger-ink","--danger-bg",4.5),("--info-ink","--info-bg",4.5),
                ("--control-line","--surface",3.0),("--focus","--surface",3.0),
                ("--nav-ink","--nav-surface",4.5),("--nav-muted","--nav-surface",4.5),
                ("--nav-ink","--nav-active",4.5),("--nav-accent","--nav-active",4.5)]:
                light,dark=sorted([luminance(tokens.get(foreground,foreground)),luminance(tokens.get(background,background))],reverse=True)
                ratio=(light+.05)/(dark+.05)
                check("Hospital palette contrast "+foreground+" / "+background,ratio>=threshold,f"{ratio:.2f}:1")
            bed_page=client.request("/modules/beds")[1]
            check("Hospital bed directory retains status semantics", 'class="status-card-label"' in bed_page and 'class="demo-message"' in bed_page and 'data-language-menu' in bed_page and 'Physical bed status' in bed_page)
            check("Print shortcut from invoice list", bool(re.search(r'/printing/document/invoice/[1-9][0-9]*', client.request("/modules/invoices")[1])))
            check("Print shortcut from patient cards", bool(re.search(r'/printing/document/patient/[1-9][0-9]*', client.request("/modules/patients?view=cards")[1])))
            check("Print shortcut from dashboard", "/reports?" in client.request("/dashboard")[1] and "Print daily summary" in client.request("/dashboard")[1])
            for route in ["/dashboard","/workspace","/modules/patients","/modules/patients/create","/bed-board","/accounting","/reports","/users","/audit","/account"]:
                status_code,markup,_,_=client.request(route)
                check("Shared HCI shell: "+route,status_code==200 and all(re.search(r'/assets/'+re.escape(asset)+r'\?v=[1-9]\d*(?=["\'])',markup) is not None for asset in ["crux-tokens.css","crux-components.css","crux-patterns.css","crux-layout.css","crux-interactions.js","hci.js","interface.js","workstation.js","hospital-ui.js","display-preferences.js"]))
            guest=client.request("/login")[1]
            check("Crux design is loaded on the authenticated shell", all(re.search(r'/assets/'+re.escape(asset)+r'\?v=[1-9]\d*(?=["\'])',client.request("/dashboard")[1]) is not None for asset in ["crux-layout.css","crux-tokens.css","crux-components.css","crux-patterns.css","crux-interactions.js"]))
            check("Quick preferences uses a native dialog and accessible fallback", 'data-crux-display-dialog' in client.request("/dashboard")[1] and 'href="/account#display-preferences"' in client.request("/dashboard")[1])
            settings=client.request("/account")[1]
            check("Accessibility settings remain but theme customization is removed", 'data-display-settings' in settings and 'data-display-reset' in settings and 'data-theme-selector' not in settings and all('data-display-key="'+key+'"' in settings for key in ["density","text","scroll"]))
            patient_form=client.request("/modules/patients/create")[1]
            check("Patient form has an editing workbench", 'class="form-workbench has-form-rail"' in patient_form and 'class="form-workbench-body"' in patient_form)
            check("Patient form has accessible section navigation",'href="#form-section-1"' in patient_form and 'id="form-section-1"' in patient_form and 'aria-labelledby="form-title-1"' in patient_form)
            invoice_form=client.request("/modules/invoices/create")[1]
            check("Invoice line inputs have associated labels",'for="invoice-service-0"' in invoice_form and 'id="invoice-service-0"' in invoice_form and 'for="invoice-quantity-0"' in invoice_form)
            for asset in ["crux-layout.css","crux-tokens.css","crux-components.css","crux-patterns.css","crux-interactions.js","hospital-ui.js","display-preferences.js","hospital-finance.css","hospital-access.css","hospital-intake.css","hospital-hr.css","hospital-fingerprint.css","hospital-printing-admin.css","hci.js","workspace.js","bed-board.js","intake.js","loading.css","sidebar-state.js","workstation.js","language-menu.js","interface.js","printing.css","printing.js"]:
                check("Stage 3 local asset is served: "+asset, client.request("/assets/"+asset)[0]==200)
            if shutil.which("node"):
                for asset in ["workspace.js","bed-board.js","hci.js","app.js","finance.js","intake.js","sidebar-state.js","hospital-ui.js","display-preferences.js","workstation.js","language-menu.js","interface.js","printing.js","crux-interactions.js"]:
                    result=subprocess.run(["node","--check",str(ROOT/"public"/"assets"/asset)],capture_output=True,text=True)
                    check("Stage 3 JavaScript syntax: "+asset,result.returncode==0,result.stderr)
            # Put a real appointment and surgery in the isolated fixture.
            today=datetime.now(ZoneInfo("Asia/Kabul")).strftime("%Y-%m-%d")
            conn.execute("INSERT INTO appointments(id,patient_id,doctor_id,department_id,starts_at,ends_at,duration_minutes,status,created_at,updated_at) VALUES(1,1,?,1,?,?,30,'arrived',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(doctor_id,today+" 09:00:00",today+" 09:30:00"))
            conn.execute("UPDATE appointments SET reason='Synthetic appointment reason' WHERE id=1")
            conn.execute("INSERT INTO surgeries(id,patient_id,doctor_id,procedure_name,theatre,scheduled_at,ends_at,duration_minutes,consent_status,checklist_status,status,created_at,updated_at) VALUES(1,1,?,'Synthetic surgery schedule','Test theatre',?,?,30,'documented','documented','scheduled',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(doctor_id,today+" 10:00:00",today+" 10:30:00"))
            conn.commit()
            # Schedule filtering is based on scheduled start, not insertion date.
            range_url=f"/modules/appointments?from={today}&through={today}&clinician={doctor_id}"
            check("Appointment date range and clinician filter return matching appointments",client.request(range_url)[0]==200 and 'href="/modules/appointments/1"' in client.request(range_url)[1])
            check("Appointment date range and clinician filter exclude nonmatching rows",'href="/modules/appointments/1"' not in client.request("/modules/appointments?from=1900-01-01&through=1900-01-01")[1] and 'href="/modules/appointments/1"' not in client.request("/modules/appointments?clinician=999999")[1])
            check("Appointment reason is searchable",'href="/modules/appointments/1"' in client.request("/modules/appointments?q=Synthetic+appointment+reason")[1])
            check("Custom appointment date range overrides Today",'href="/modules/appointments/1"' not in client.request("/modules/appointments?today=1&from=1900-01-01&through=1900-01-01")[1])
            check("Invalid and reversed appointment filters are rejected",client.request("/modules/appointments?from=2026-03-02&through=2026-03-01")[0]==422 and client.request("/modules/appointments?clinician=invalid")[0]==422)
            appointment=client.request("/modules/appointments/1")[1]
            check("Arrived appointment offers a preselected patient visit and existing visit list", 'appointment-care-actions' in appointment and 'href="/modules/encounters/create?patient_id=1"' in appointment and 'href="/modules/encounters?patient_id=1"' in appointment)
            check("Reception cannot start clinical visits from an appointment", 'href="/modules/encounters/create?patient_id=1"' not in reception.request("/modules/appointments/1")[1] and reception.request("/modules/encounters/create?patient_id=1")[0]==403)
            check("Patient registration quick care links are scoped by role", 'href="/modules/encounters/create?patient_id=1"' in client.request("/modules/patients?q="+urllib.parse.quote(str(scalar("SELECT mrn FROM patients WHERE id=1"))))[1] and 'href="/modules/encounters/create?patient_id=1"' not in reception.request("/modules/patients?q="+urllib.parse.quote(str(scalar("SELECT mrn FROM patients WHERE id=1"))))[1] and 'href="/modules/appointments/create?patient_id=1"' in reception.request("/modules/patients?q="+urllib.parse.quote(str(scalar("SELECT mrn FROM patients WHERE id=1"))))[1])
            # Reference-inspired clinical workspaces use synthetic stored facts.
            conn.execute("INSERT INTO staff(name,staff_code,job_title,department_id,status,created_at,updated_at) VALUES('Synthetic staff profile','HTTP-STAFF-1','Test clinician',1,'active',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)")
            conn.execute("INSERT INTO vitals(patient_id,recorded_at,pulse_bpm,spo2,systolic,diastolic,created_at,updated_at) VALUES(1,?,73,97,118,76,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(today+" 08:00:00",))
            conn.execute("INSERT INTO lab_orders(patient_id,test_name,specimen,priority,status,created_at,updated_at,result_text) VALUES(1,'Synthetic diagnostic test','Blood','urgent','ordered',?,?,'PRELIMINARY PRIVATE TEST')",(today+" 08:10:00",today+" 08:10:00"))
            conn.commit()
            lab_preview=lab.request("/printing/document/lab/1")
            check("Unreleased diagnostic print omits preliminary findings",lab_preview[0]==200 and "NOT RELEASED" in lab_preview[1] and "PRELIMINARY PRIVATE TEST" not in lab_preview[1])
            failed_result=lab.request("/modules/labs/1/result",{**lab.form("/modules/labs/1"),"result_text":"","units":"Synthetic units","reference_range":"Synthetic range","result_flag":"critical"})
            check("Rejected lab result preserves manual flag and entered fields without saving",failed_result[0]==200 and re.search(r'<option value="critical"\s+selected[^>]*>',failed_result[1]) is not None and 'value="Synthetic units"' in failed_result[1] and 'value="Synthetic range"' in failed_result[1] and scalar("SELECT status FROM lab_orders WHERE id=1")=="ordered")
            check("Health data remains restricted on print routes",lab.request("/printing/document/vitals/1")[0]==403)
            check("Operational report can be printed",client.request("/reports?print=1")[0]==200 and "Hospital summary report" in client.request("/reports?print=1")[1])
            staff_page=client.request("/modules/staff?department_id=1")
            check("Staff directory uses stored staff and department filters",staff_page[0]==200 and "clinical-staff-card" in staff_page[1] and "Synthetic staff profile" in staff_page[1])
            check("Staff employment overview is on staff page, not dashboard", "clinical-coverage-row" in staff_page[1] and "clinical-coverage-row" not in client.request("/dashboard")[1])
            check("Staff search includes job title", "Synthetic staff profile" in client.request("/modules/staff?q=Test+clinician")[1])
            check("Staff workspace denies clinical-only lab account",lab.request("/modules/staff")[0]==403)
            diagnostics_page=lab.request("/modules/labs?q=Synthetic+diagnostic&priority=urgent")
            check("Laboratory workspace searches tests and shows real diagnostic activity",diagnostics_page[0]==200 and "Synthetic diagnostic test" in diagnostics_page[1] and "clinical-diagnostic-table" in diagnostics_page[1] and "Orders over time" in diagnostics_page[1])
            check("Diagnostic role does not expose radiology workspace link", 'href="/modules/radiology"' not in diagnostics_page[1])
            profile=client.request("/modules/patients/1")
            check("Patient profile shows actual measured and billing context",profile[0]==200 and "Latest recorded vitals" in profile[1] and "73" in profile[1] and "Patient billing" in profile[1])
            health=client.request("/modules/patients/1/health?days=7")
            check("Patient health plots recorded values with date selection",health[0]==200 and "Patient health overview" in health[1] and "clinical-chart-point" in health[1] and "118" in health[1])
            check("Patient chart reserves a consistent identity area with real record values", health[0]==200 and 'id="patient-identity"' in health[1] and 'hospital-patient-identifiers' in health[1] and 'hospital-chart-workspace' in health[1] and 'clinical-vitals-grid' in health[1] and 'clinical-chart-point' in health[1] and 'care-consultations' in health[1] and 'care-anatomy.svg' not in health[1] and 'reference-pulse-gauge' not in health[1])
            check("Patient chart prioritizes measured values and source records", 'href="#latest-observations"' in health[1] and 'id="recorded-measurements"' in health[1] and 'Source record' in health[1] and health[1].index('id="patient-identity"') < health[1].index('id="latest-observations"') < health[1].index('id="recorded-measurements"') < health[1].index('class="hospital-trend-section"'))
            dashboard_markup=client.request("/dashboard")[1]
            check("Operational dashboard excludes anatomy and keeps summary, schedule and queues", "care-anatomy.svg" not in dashboard_markup and "care-dashboard-stage" not in dashboard_markup and 'id="hospital-summary"' in dashboard_markup and 'id="daily-operations"' in dashboard_markup and 'id="work-queues"' in dashboard_markup)
            check("All authenticated modules use the clinical operations workspace and stable navigation state", all(re.search(r'/assets/crux-components\.css\?v=\d+', markup) and re.search(r'/assets/sidebar-state\.js\?v=\d+', markup) and '/assets/clinical-glass.js' not in markup for markup in (client.request(route)[1] for route in ["/dashboard","/modules/patients","/accounting","/hr","/users"])))
            check("Vitals direct route denies users without vital permission",manager.request("/modules/patients/1/health")[0]==403 and lab.request("/modules/patients/1/health")[0]==403)
            filtered=client.request("/modules/vitals?patient_id=1&q=unmatched-filter")[1]
            check("2028 ordinary filter clearing preserves patient scope",
                  'href="/modules/vitals?view=table&amp;patient_id=1"' in filtered and 'workspace-filter-chip' in filtered)
            launcher=lab.request("/dashboard")[1]
            command_dialog=re.search(r'<dialog\b[^>]*id="workspace-command"[^>]*>(.*?)</dialog>',launcher,re.S)
            check("2028 launcher restricts quick actions by role",
                  bool(command_dialog and 'href="/modules/labs/create"' in command_dialog.group(1) and 'href="/modules/invoices/create"' not in command_dialog.group(1) and 'href="/printing/settings"' not in command_dialog.group(1)))
            check("Patient-linked lists use exact identity filtering","Showing records for patient #1 only" in client.request("/modules/vitals?patient_id=1")[1] and "Showing records for patient #999999 only" in client.request("/modules/vitals?patient_id=999999")[1])
            check("Malformed patient scope fails closed",client.request("/modules/vitals?patient_id=invalid")[0]==422)
            check("Patient-scoped diagnostic activity does not include other records","Synthetic diagnostic test" not in client.request("/modules/labs?patient_id=999999")[1])
            # Command center: real counts, role-scoped operational panels and a
            # consistent light design loaded by every authenticated view.
            code, html, _, _ = client.request("/dashboard")
            check("Command center renders real capacity and schedule", code==200 and 'class="command-center"' in html and 'Bed occupancy' in html and 'Patient activity' in html and 'Today’s schedule' in html and 'bed-overview-panel' not in html and 'class="command-action-zone"' in html)
            check("Command center contains real appointment and surgery events", 'href="/modules/appointments/1"' in html and 'href="/modules/surgeries/1"' in html and "Synthetic surgery schedule" in html)
            check("Schedule has a true time-positioned timeline and exact agenda", 'class="schedule-timeline tl-hours-' in html and 'timeline-event' in html and 'Timeline view' in html and 'compact-agenda' in html and '09:00–09:30' in html)
            check("Dashboard replaces ward panel with patient activity and real comparisons", 'segmented-gauge' not in html and 'ward-compact-list' not in html and 'id="patient-activity-chart"' in html and html.count('data-metric-comparison=')==4 and 'href="#attention"' not in html)
            check("Attention comes before summary and secondary sections are optional",html.index('id="attention"')<html.index('id="hospital-summary"') and 'secondary-dashboard-panel" id="work-queues"' in html and 'schedule-timeline-disclosure' in html and 'data-dashboard-collapse-all' in html)
            check("Arrived patients and partially paid invoices remain actionable", 'Arrived today' in html and 'Partially paid invoices' in html and '/modules/invoices?status=partial' in html)
            check("Compact queue buttons remove redundant presentation", 'command-priority-toolbar' in html and 'attention-single-row' in html and 'command-greeting' not in html and 'command-action-label' not in html and 'class="attention-number"' not in html and 'Critical-flagged results are also included' not in html)
            toolbar=html.split('class="command-heading command-priority-toolbar"',1)[1].split('</header>',1)[0]
            check("Dashboard toolbar limits visible actions and queues while retaining full records", toolbar.count('class="attention-tile"')<=3 and toolbar.count('class="button ' )<=3 and 'command-more-actions' not in toolbar and 'Partially paid invoices' in html)
            other_labs=client.request("/modules/labs?status=resulted&flag=other")
            check("Other lab release queue has an explicit noncritical/unflagged filter",other_labs[0]==200 and 'value="other" selected' in other_labs[1] and 'Not critical (includes unflagged)' in other_labs[1])
            check("Patient search names supported fields and keeps advanced filters optional", 'Find a patient' in client.request("/modules/patients")[1] and 'Name, patient ID (MRN), family name or phone' in client.request("/modules/patients")[1] and 'data-register-advanced' in client.request("/modules/patients?per_page=50")[1])
            check("Command center reports true occupied-bed count", 'aria-label="1 Occupied, 0 Available, 2 Cleaning, 0 Unavailable"' in html)
            code, html, _, _ = manager.request("/dashboard")
            check("Manager command center omits unauthorized patient queue", code==200 and 'Patient activity' in html and 'Bed occupancy' in html and 'care-queue-panel' not in html and 'HTTP synthetic' not in html)
            code, html, _, _ = lab.request("/dashboard")
            check("Lab command center uses permitted metrics only", code==200 and 'Laboratory workspace' in html and 'Bed occupancy' not in html and 'care-queue-panel' not in html)
            check("All modules share the hospital workstation design asset", all('/assets/crux-components.css?v=2' in client.request(route)[1] and '/assets/workspace.css' not in client.request(route)[1] for route in ["/modules/patients","/bed-board"]))
            # Finance accounting runs only against this temporary SQLite database.
            code, html, _, _=client.request("/finance")
            check("Finance workspace and chart installed",code==200 and 'Chart of accounts' in html)
            check("Clinical-only role cannot access finance",lab.request("/finance")[0]==403)
            fin_csrf=client.form("/finance")
            check("Finance source posting requires CSRF",client.request("/finance/import",{"source_type":"invoice","id":"1"})[0]==419)
            invoice=scalar("SELECT id FROM invoices ORDER BY id LIMIT 1")
            payment=scalar("SELECT id FROM payments ORDER BY id LIMIT 1")
            client.request("/finance/import",{**fin_csrf,"source_type":"payment","id":str(payment)})
            check("Receipt cannot precede its invoice in the ledger",scalar("SELECT COUNT(*) FROM finance_journals")==0)
            for kind, source in [("invoice",invoice),("payment",payment),("invoice",invoice)]:
                client.request("/finance/import",{**fin_csrf,"source_type":kind,"id":str(source)})
            check("Source journals are posted once only",scalar("SELECT COUNT(*) FROM finance_journals")==2)
            check("All posted journals balance",scalar("SELECT COUNT(*) FROM (SELECT journal_id FROM finance_lines GROUP BY journal_id HAVING SUM(debit_minor)<>SUM(credit_minor)) x")==0)
            check("Patient receivable control matches operational invoice",scalar("SELECT SUM(l.debit_minor-l.credit_minor) FROM finance_lines l JOIN finance_accounts a ON a.id=l.account_id WHERE a.code='1100'")==15125)
            for report in ["trial","profit","position","cash","ledger","receivables"]:
                code, body, _, _=client.request("/finance/report?type="+report)
                check("Finance report renders: "+report,code==200 and "Management" in body or code==200 and "management" in body)
            code, csv_body, headers, _=client.request("/finance/report?type=trial&export=csv")
            check("Trial balance CSV export",code==200 and "Debit balance" in csv_body and "Difference" in csv_body)
            cashier=Client(base);cashier.login("cashier@example.test",secret)
            data={**cashier.form("/finance"),"_request_key":secrets.token_hex(24),"journal_date":today,"memo":"Synthetic finance test","lines[0][account]":"5100","lines[0][debit]":"25.00","lines[1][account]":"2100","lines[1][credit]":"25.00"}
            cashier.request("/finance/draft",data)
            draft_id=scalar("SELECT id FROM finance_journals WHERE status='draft'")
            check("Cashier prepares balanced draft",draft_id is not None)
            check("Cashier cannot approve",cashier.request("/finance/post",{**cashier.form("/finance"),"id":str(draft_id)})[0]==403)
            client.request("/finance/post",{**fin_csrf,"id":str(draft_id)})
            check("Independent reviewer posts draft",scalar("SELECT status FROM finance_journals WHERE id=?",(draft_id,))=="posted")
            client.request("/finance/reverse",{**fin_csrf,"id":str(draft_id),"journal_date":today,"memo":"Synthetic reversal"})
            check("Reversal retains original and balances opposite amounts",scalar("SELECT COUNT(*) FROM finance_journals WHERE reversal_of=?",(draft_id,))==1)
            # Trash UI and POST endpoints use only synthetic catalog fixtures.
            conn.execute("INSERT INTO suppliers(name,status,created_at,updated_at) VALUES('Synthetic HTTP trash supplier','active',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)")
            trash_supplier=scalar("SELECT id FROM suppliers WHERE name='Synthetic HTTP trash supplier'")
            conn.commit()
            move_path=f"/trash/move/suppliers/{trash_supplier}"
            check("Trash is visible only to the administrator",client.request("/trash")[0]==200 and lab.request("/trash")[0]==403 and 'href="/trash"' not in lab.request("/dashboard")[1])
            check("Catalog detail exposes a reviewed move-to-trash action",move_path in client.request(f"/modules/suppliers/{trash_supplier}")[1] and "/patients/manage/1" in client.request("/modules/patients/1")[1])
            check("Trash requires CSRF",client.request(move_path,{"confirm":"1","reason":"Synthetic test"})[0]==419)
            move_data={**client.form(move_path),"confirm":"1","reason":"Synthetic HTTP reason"}
            check("Admin can move unused supplier to Trash",client.request(move_path,move_data)[3]=="/trash" and scalar("SELECT COUNT(*) FROM suppliers WHERE id=?",(trash_supplier,))==0)
            entry_id=scalar("SELECT id FROM record_trash WHERE module_key='suppliers' AND record_id=?",(trash_supplier,))
            check("Trashed supplier is absent from live detail and present in Trash",client.request(f"/modules/suppliers/{trash_supplier}")[0]==404 and "Synthetic HTTP trash supplier" in client.request("/trash")[1])
            restore_path=f"/trash/{entry_id}/restore"
            check("Unauthorized restore denied",lab.request(restore_path,{**lab.form("/dashboard"),"confirm":"1","reason":"Synthetic forbidden"})[0]==403)
            restored=client.request(restore_path,{**client.form(restore_path),"confirm":"1","reason":"Synthetic restoration"})
            check("Restore returns the original record ID and keeps history",restored[3]==f"/modules/suppliers/{trash_supplier}" and scalar("SELECT state FROM record_trash WHERE id=?",(entry_id,))=="restored" and scalar("SELECT record_version FROM suppliers WHERE id=?",(trash_supplier,))==2)
            # Patient lifecycle checks: all data is fictional and the SQLite DB is temporary.
            check("Patient management requires administrator permission",client.request("/patients/manage/1")[0]==200 and lab.request("/patients/manage/1")[0]==403 and "/patients/manage/1" not in lab.request("/dashboard")[1])
            patient_move="/trash/move/patients/1"
            linked_move=client.request(patient_move,{**client.form(patient_move),"confirm":"1","reason":"Synthetic dependency protection"})
            check("Patient Trash refuses deletion of linked registration",scalar("SELECT COUNT(*) FROM patients WHERE id=1")==1 and "referenced" in linked_move[1])
            for mrn,name in [("HTTP-PAT-TRASH","Synthetic unused patient trash"),("HTTP-PAT-ARCH","Synthetic archive patient"),("HTTP-MERGE-A","Synthetic exact duplicate"),("HTTP-MERGE-B","Synthetic exact duplicate")]:
                conn.execute("INSERT INTO patients(mrn,name,father_name,sex,date_of_birth,birth_date_estimated,province,preferred_language,consent_status,created_at,updated_at) VALUES(?,?,?,'female','1990-01-01','exact','Kabul','Dari','not_recorded',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(mrn,name,"Synthetic family"))
            conn.commit()
            patient_trash=scalar("SELECT id FROM patients WHERE mrn='HTTP-PAT-TRASH'")
            patient_archive=scalar("SELECT id FROM patients WHERE mrn='HTTP-PAT-ARCH'")
            merge_source=scalar("SELECT id FROM patients WHERE mrn='HTTP-MERGE-A'")
            merge_target=scalar("SELECT id FROM patients WHERE mrn='HTTP-MERGE-B'")
            move_path=f"/trash/move/patients/{patient_trash}"
            check("Eligible patient has a Move to Trash confirmation page",client.request(move_path)[0]==200 and "HTTP-PAT-TRASH" in client.request(move_path)[1])
            client.request(move_path,{**client.form(move_path),"confirm":"1","reason":"Synthetic duplicate registration error"})
            check("Unused patient is moved into recoverable Trash",scalar("SELECT COUNT(*) FROM patients WHERE id=?",(patient_trash,))==0 and "HTTP-PAT-TRASH" in client.request("/trash?module=patients")[1])
            patient_entry=scalar("SELECT id FROM record_trash WHERE module_key='patients' AND record_id=?",(patient_trash,))
            restore_path=f"/trash/{patient_entry}/restore"
            client.request(restore_path,{**client.form(restore_path),"confirm":"1","reason":"Synthetic patient restoration"})
            check("Restored patient keeps original ID and MRN",scalar("SELECT mrn FROM patients WHERE id=?",(patient_trash,))=="HTTP-PAT-TRASH" and scalar("SELECT record_version FROM patients WHERE id=?",(patient_trash,))==2)
            management=f"/patients/manage/{patient_archive}"
            check("Archive POST requires CSRF",client.request(management+"/archive",{"confirm":"1","reason":"Synthetic archive"})[0]==419)
            client.request(management+"/archive",{**client.form(management),"confirm":"1","reason":"Synthetic archive"})
            check("Archived patients remain readable and appear in dedicated register",client.request(f"/modules/patients/{patient_archive}")[0]==200 and "HTTP-PAT-ARCH" in client.request("/modules/patients?registry=archived")[1] and f'href="/modules/patients/{patient_archive}"' not in client.request("/modules/patients?q=HTTP-PAT-ARCH")[1])
            check("Archived patient cannot open new linked-care form",client.request(f"/modules/vitals/create?patient_id={patient_archive}")[0]==422)
            client.request(management+"/reactivate",{**client.form(management),"confirm":"1","reason":"Synthetic reactivation"})
            check("Patient reactivation restores the active registry",scalar("SELECT COUNT(*) FROM patient_registry_states WHERE patient_id=?",(patient_archive,))==0 and "HTTP-PAT-ARCH" in client.request("/modules/patients?q=HTTP-PAT-ARCH")[1])
            merge_path=f"/patients/manage/{merge_source}?target={merge_target}"
            check("Duplicate review displays both original MRNs",all(m in client.request(merge_path)[1] for m in ("HTTP-MERGE-A","HTTP-MERGE-B")))
            merge_form={**client.form(merge_path),"_target_version":"1","target_id":str(merge_target),"confirm":"1","reason":"Verified synthetic duplicate","current_password":new_secret}
            client.request(f"/patients/manage/{merge_source}/merge",merge_form)
            check("Reviewed merge keeps original registration and links to retained identity",scalar("SELECT COUNT(*) FROM patients WHERE id IN (?,?)",(merge_source,merge_target))==2 and scalar("SELECT COUNT(*) FROM patient_registry_states WHERE patient_id=? AND merged_into_id=? AND state='merged'",(merge_source,merge_target))==1)
            check("Merged duplicate profile links to retained patient",f'href="/modules/patients/{merge_target}"' in client.request(f"/modules/patients/{merge_source}")[1])
            undo_path=f"/patients/manage/{merge_source}"
            client.request(undo_path+"/unmerge",{**client.form(undo_path),"confirm":"1","reason":"Synthetic merge undo","current_password":new_secret})
            check("Administrator can undo unused duplicate merge",scalar("SELECT COUNT(*) FROM patient_registry_states WHERE patient_id=?",(merge_source,))==0)
            # Linked patient recovery uses an isolated completed synthetic visit.
            conn.execute("INSERT INTO patients(mrn,name,sex,province,preferred_language,consent_status,created_at,updated_at) VALUES('HTTP-PAT-RECOVERY','Synthetic patient for recovery','female','Kabul','Dari','not_recorded',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)")
            recover_patient=scalar("SELECT id FROM patients WHERE mrn='HTTP-PAT-RECOVERY'")
            admin_id=scalar("SELECT id FROM users WHERE role='admin'")
            conn.execute("INSERT INTO encounters(patient_id,clinician_id,kind,chief_complaint,clinical_notes,diagnosis,status,signed_at,signed_by,created_at,updated_at) VALUES(?,?,'outpatient','Synthetic recovery reason','Test plan','Test diagnosis','signed',CURRENT_TIMESTAMP,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(recover_patient,admin_id,admin_id))
            conn.commit()
            recover_visit=scalar("SELECT id FROM encounters WHERE patient_id=?",(recover_patient,))
            recovery_path=f"/trash/move/patients_linked/{recover_patient}"
            check("Patient visit form explains the workflow and includes optional follow-up",all(x in client.request(f"/modules/encounters/create?patient_id={recover_patient}")[1] for x in ("Start patient visit","follow_up_date","visit_started_at","Reason for visit")))
            check("Only admin sees or opens linked-patient recovery confirmation",recovery_path in client.request(f"/modules/patients/{recover_patient}")[1] and lab.request(recovery_path)[0]==403 and recovery_path not in reception.request(f"/modules/patients/{recover_patient}")[1])
            recovery_form={**client.form(recovery_path),"confirm":"1","reason":"Synthetic reversible deletion","current_password":new_secret}
            client.request(recovery_path,recovery_form)
            check("Force delete flags the patient and hides linked clinical records without deleting their rows",scalar("SELECT is_deleted FROM patients WHERE id=?",(recover_patient,))==1 and scalar("SELECT status FROM encounters WHERE id=?",(recover_visit,))=="signed" and client.request(f"/modules/patients/{recover_patient}")[0]==404 and client.request(f"/modules/encounters/{recover_visit}")[0]==404 and "HTTP-PAT-RECOVERY" not in client.request("/modules/patients?registry=all")[1] and f'href="/modules/encounters/{recover_visit}"' not in client.request("/modules/encounters?q=Synthetic+recovery+reason")[1])
            recovery_entry=scalar("SELECT id FROM record_trash WHERE module_key='patients_linked' AND record_id=?",(recover_patient,))
            recover_path=f"/trash/{recovery_entry}/restore"
            check("Linked patient entry appears in Trash, with no permanent purge", "HTTP-PAT-RECOVERY" in client.request("/trash?module=patients_linked")[1] and client.request(f"/trash/{recovery_entry}/purge")[0]==422)
            client.request(recover_path,{**client.form(recover_path),"confirm":"1","reason":"Synthetic recovery","current_password":new_secret})
            check("Admin recovery restores original patient and visit IDs",scalar("SELECT is_deleted FROM patients WHERE id=?",(recover_patient,))==0 and client.request(f"/modules/patients/{recover_patient}")[0]==200 and client.request(f"/modules/encounters/{recover_visit}")[0]==200 and scalar("SELECT state FROM record_trash WHERE id=?",(recovery_entry,))=="restored")
            # Filter and continue one isolated open visit. Actual start date is
            # independent of the creation timestamp for historical documentation.
            conn.execute("INSERT INTO encounters(patient_id,clinician_id,kind,chief_complaint,clinical_notes,status,visit_started_at,created_at,updated_at) VALUES(1,?,'outpatient','Synthetic filter visit','Synthetic plan','open',?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)",(admin_id,"2026-01-10 09:00:00"))
            conn.commit()
            visit_filter_id=scalar("SELECT id FROM encounters WHERE chief_complaint='Synthetic filter visit'")
            visit_link=f'href="/modules/encounters/{visit_filter_id}"'
            visits=client.request(f"/modules/encounters?from=2026-01-10&through=2026-01-10&visit_kind=outpatient&clinician={admin_id}")[1]
            check("Visit filters use stored visit date, clinician and type",visit_link in visits and f'href="/modules/encounters/{visit_filter_id}/edit"' in visits and visit_link not in client.request("/modules/encounters?visit_kind=inpatient")[1])
            check("Invalid visit type filter fails closed",client.request("/modules/encounters?visit_kind=invalid")[0]==422)
            check("Patient profile has a role-scoped care action bar and visit navigation",'id="patient-care-actions"' in client.request("/modules/patients/1")[1] and 'href="/modules/encounters?patient_id=1"' in client.request("/modules/patients/1")[1])
            check("Patient-scoped register includes the permitted patient identity", 'care-scope' in client.request("/modules/encounters?patient_id=1")[1] and 'href="/modules/patients/1"' in client.request("/modules/encounters?patient_id=1")[1])
            # Local natural-language report: exact database totals, no identifiers.
            assistant_headers={"Accept":"application/json"}
            assistant_path="/assistant/report"
            def ask(actor,query):
                response=actor.request(assistant_path,{**actor.form("/dashboard"),"query":query},assistant_headers)
                return response[0],json.loads(response[1])
            prompt="gen report of 3 last day appointment and patent"
            code,answer=ask(client,prompt)
            report=answer["report"]
            day=datetime.now(ZoneInfo("Asia/Kabul")).date()
            first=(day-timedelta(days=2)).isoformat()
            last=day.isoformat()
            after=(day+timedelta(days=1)).isoformat()
            expected_patients=scalar("SELECT COUNT(*) FROM patients WHERE created_at>=? AND created_at<? AND is_deleted=0",(first,after))
            expected_appointments=scalar("SELECT COUNT(*) FROM appointments WHERE starts_at>=? AND starts_at<? AND patient_id NOT IN (SELECT id FROM patients WHERE is_deleted=1)",(first,after))
            totals={item["key"]:item["total"] for item in report["metrics"]}
            check("Assistant understands the exact requested three-day report",code==200 and answer["ok"] and report["start"]==first and report["end"]==last and len(report["days"])==3 and totals=={"patients":expected_patients,"appointments":expected_appointments})
            check("Assistant daily totals and appointment status counts reconcile",sum(d["values"]["patients"] for d in report["days"])==expected_patients and sum(d["values"]["appointments"] for d in report["days"])==expected_appointments and sum(x["total"] for x in report["appointment_statuses"])==expected_appointments)
            check("Assistant outputs aggregate data only and does not log raw prompts",patient["name"] not in json.dumps(report) and prompt not in str(scalar("SELECT field_names FROM audit_logs WHERE action='assistant_report' ORDER BY id DESC LIMIT 1")))
            check("Assistant is accessible from the top bar and has a non-JavaScript report fallback", 'data-assistant-launch' in client.request("/modules/patients")[1] and 'data-assistant-dialog' in client.request("/dashboard")[1] and "Report results" in client.request(assistant_path,{**client.form("/assistant"),"query":prompt})[1])
            check("Reception can generate permitted patient and appointment report",ask(reception,prompt)[0]==200)
            code,denied=ask(lab,prompt)
            check("Assistant denies mixed or unauthorized datasets without partial disclosure",code==403 and denied.get("ok") is False and "report" not in denied and ask(reception,"patients and collections today")[0]==403)
            check("Assistant rejects unsupported write and patient-identifying commands",ask(client,"delete patients today")[0]==422 and ask(client,"show patient names")[0]==422 and ask(client,"patients last 91 days")[0]==422)
            check("Assistant POST requires CSRF",client.request(assistant_path,{"query":prompt},assistant_headers)[0]==419)
            check("Assistant reports actual financial receipts only to authorized users",ask(cashier,"collections today")[0]==200 and ask(lab,"collections today")[0]==403)
            run_browser_checks(base,client.jar,check)
            # Age mode uses the same server normalization for review and saving.
            age_form=client.request("/modules/patients/create")[1]
            check("Patient registration defaults to Age while known DOB edits preserve the stored date", 'name="_birth_mode" value="age" checked' in age_form and 'name="_birth_mode" value="dob" checked' in client.request("/modules/patients/1/edit")[1] and 'name="date_of_birth" type="date"' in age_form)
            age_payload={**patient,"name":"Synthetic age entry test","national_id":"","_birth_mode":"age","_age_years":"2","_age_months":"3","date_of_birth":"2999-01-01","birth_date_estimated":"exact"}
            before_age=scalar("SELECT COUNT(*) FROM patients")
            invalid_age=client.request("/modules/patients",{**client.form("/modules/patients/create"),**age_payload,"_age_years":"131"})
            check("Out-of-range age is rejected and draft remains available",invalid_age[3].endswith("/create") and "Age in years" in invalid_age[1] and scalar("SELECT COUNT(*) FROM patients")==before_age)
            age_saved=client.request("/modules/patients",{**client.form("/modules/patients/create"),**age_payload})
            age_id=scalar("SELECT id FROM patients WHERE name='Synthetic age entry test'")
            as_of=datetime.now(ZoneInfo("Asia/Kabul")).date()
            months=as_of.year*12+as_of.month-1-27
            year,month=divmod(months,12)
            month+=1
            expected=f"{year:04d}-{month:02d}-{min(as_of.day,calendar.monthrange(year,month)[1]):02d}"
            check("Age registration saves a server-calculated estimated birth date",age_saved[3]==f"/modules/patients/{age_id}" and scalar("SELECT date_of_birth FROM patients WHERE id=?",(age_id,))==expected and scalar("SELECT birth_date_estimated FROM patients WHERE id=?",(age_id,))=="estimated")
            check("Patient register shows age and estimated DOB together", 'patient-birth-summary' in client.request("/modules/patients?q=Synthetic+age+entry+test")[1] and expected in client.request("/modules/patients?q=Synthetic+age+entry+test")[1])
            age_review_fields=client.form("/modules/patients/create")
            age_review=json.loads(client.request("/intake/duplicates",{**age_review_fields,**age_payload})[1])
            check("Duplicate review uses the same normalized age input",any(c["id"]==age_id for c in age_review["candidates"]))
            changed=client.request("/modules/patients",{**age_review_fields,**age_payload,"_age_months":"4","_duplicate_token":age_review["token"],"_duplicate_ack":"1"})
            check("Changing age invalidates duplicate approval token",changed[3].endswith("/create") and "Possible duplicate patients found" in changed[1] and scalar("SELECT COUNT(*) FROM patients WHERE name='Synthetic age entry test'")==1)
            locale=client.request("/locale",{**client.form("/dashboard"),"locale":"ps"})
            check("Pashto switches document to RTL", 'dir="rtl"' in locale[1] and 'lang="ps"' in locale[1])
            token=client.form("/dashboard");out=client.request("/logout",token)
            check("Logout removes access to patient records", out[3]=="/login" and client.request("/modules/patients/1")[3]=="/login")
            server_log=(Path(temp)/"server.log").read_text(errors="replace")
            check("No request generated an internal server error", " 500 " not in server_log)
            check("No PHP warnings, notices or deprecations in HTTP suite",
                  not re.search(r"PHP (?:Warning|Notice|Deprecated|Fatal error):",server_log))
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
