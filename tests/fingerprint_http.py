#!/usr/bin/env python3
"""Real loopback HTTP regression for the fingerprint workspace and machine endpoint.
All users, device credentials and punch records are synthetic and temporary.
"""
from __future__ import annotations
import base64, json, os, re, secrets, shutil, socket, sqlite3, subprocess, tempfile, time
import urllib.request, urllib.error
from datetime import datetime, timedelta
from pathlib import Path
from zoneinfo import ZoneInfo
from http_smoke import Client

ROOT = Path(__file__).resolve().parents[1]
RESULTS = []
def check(label, ok):
    RESULTS.append(bool(ok))
    print(("PASS " if ok else "FAIL ") + label, flush=True)

def main():
    php = os.environ.get("HMIS_PHP") or shutil.which("php")
    if not php:
        raise RuntimeError("PHP required")
    with tempfile.TemporaryDirectory(prefix="hmis-fp-http-") as temp:
        db = Path(temp) / "test.sqlite"
        password = "Synthetic-" + secrets.token_hex(12)
        env = {**os.environ, "APP_ENV": "testing", "DB_DRIVER": "sqlite", "DB_DATABASE": str(db),
               "APP_KEY": base64.b64encode(secrets.token_bytes(32)).decode(), "DEMO_MODE": "false",
               "SESSION_SECURE": "false", "HMIS_FP_PASSWORD": password}
        setup = r'''
require 'app/bootstrap.php';
\App\Support\Migrator::run();
\App\Support\HrMigrator::migrate();
\App\Support\FingerprintMigrator::migrate();
$db=\App\Support\Database::get();
foreach(['admin','manager','doctor'] as $role)
    $db->insert('users',['name'=>'Synthetic '.$role,'email'=>$role.'@example.test','role'=>$role,'active'=>1,'must_change_password'=>0,'password_hash'=>password_hash(getenv('HMIS_FP_PASSWORD'),PASSWORD_DEFAULT),'created_at'=>now(),'updated_at'=>now()]);
$db->insert('staff',['name'=>'Synthetic employee','staff_code'=>'FP-HTTP-001','job_title'=>'Nurse','started_on'=>'2020-01-01','status'=>'active','created_at'=>now(),'updated_at'=>now(),'created_by'=>1]);
'''
        subprocess.run([php, "-r", setup], cwd=ROOT, env=env, check=True, capture_output=True)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1", 0)); port = sock.getsockname()[1]
        base = f"http://127.0.0.1:{port}"
        with open(Path(temp) / "server.log", "wb") as log:
            server = subprocess.Popen([php, "-d", "display_errors=0", "-d", "zend.exception_ignore_args=1", "-S",
                                       f"127.0.0.1:{port}", "-t", "public", "public/router.php"],
                                      cwd=ROOT, env=env, stdout=log, stderr=log)
            try:
                manager = Client(base)
                for _ in range(100):
                    try:
                        if manager.request("/health")[0] == 200: break
                    except OSError: pass
                    time.sleep(.05)
                else: raise RuntimeError("Test server did not start")
                check("Anonymous browser cannot view fingerprint workspace", manager.request("/hr/fingerprint")[3] == "/login")
                check("Manager sign-in", manager.login("manager@example.test", password)[0] == 200)
                for tab in ("review", "history", "devices", "mappings", "import"):
                    page = manager.request("/hr/fingerprint?tab=" + tab)
                    check("Fingerprint workspace renders: " + tab, page[0] == 200 and "Fingerprint attendance" in page[1])
                device_page = "/hr/fingerprint?tab=devices"
                check("Device registration requires CSRF", manager.request(device_page, {"action":"register"})[0] == 419)
                registration = manager.request(device_page, {**manager.form(device_page), "action":"register",
                    "code":"FP-HTTP", "name":"Synthetic clock", "location":"Test", "current_password":password})
                match = re.search(r'aria-label="Device API token" value="([a-f0-9]{64})"', registration[1])
                check("Device registration shows one-time token", registration[0] == 200 and match is not None)
                if not match: return 1
                token = match.group(1)
                with sqlite3.connect(db) as conn:
                    device = conn.execute("SELECT id FROM hr_fingerprint_devices WHERE code='FP-HTTP'").fetchone()[0]
                mapping = "/hr/fingerprint?tab=mappings"
                manager.request(mapping, {**manager.form(mapping), "action":"map", "device_id":device,
                                           "staff_id":1, "terminal_user_id":"00042","confirm":"1"})
                def api(events, credential=None, method="POST"):
                    headers = {"Content-Type":"application/json"}
                    if credential is not None: headers["Authorization"] = "Bearer " + credential
                    request = urllib.request.Request(base + "/api/hr/fingerprint/punches",
                        data=json.dumps({"events":events}).encode() if method=="POST" else None,
                        method=method, headers=headers)
                    try: response = urllib.request.urlopen(request, timeout=10)
                    except urllib.error.HTTPError as exc: response = exc
                    with response:
                        return response.code, json.loads(response.read()), dict(response.headers)
                date = (datetime.now(ZoneInfo("Asia/Kabul"))-timedelta(days=1)).date().isoformat()
                events = [
                    {"event_id":"HTTP-1","terminal_user_id":"00042","occurred_at":date+"T08:00:00+04:30","direction":"in","verification":"fingerprint"},
                    {"event_id":"HTTP-2","terminal_user_id":"00042","occurred_at":date+"T16:00:00+04:30","direction":"out","verification":"fingerprint"}]
                check("Machine endpoint rejects GET", api(events, token, "GET")[0] == 405)
                check("Machine endpoint rejects missing token", api(events)[0] == 401)
                code, result, headers = api(events, token)
                check("Machine endpoint accepts scoped token without browser session", code == 200 and result.get("inserted")==2 and result.get("unmapped")==0 and "Set-Cookie" not in headers)
                check("Identical HTTP retry is idempotent", api(events, token)[1].get("duplicates")==2)
                check("Machine endpoint rejects extra biometric fields", api([{**events[0],"template":"synthetic"}],token)[0]==422)
                with sqlite3.connect(db) as conn:
                    punch_ids = [r[0] for r in conn.execute("SELECT id FROM hr_fingerprint_punches ORDER BY id")]
                    check("Machine events are not yet HR attendance", conn.execute("SELECT COUNT(*) FROM hr_attendance").fetchone()[0]==0)
                if len(punch_ids)!=2: return 1
                review = "/hr/fingerprint?tab=review"
                check("Review screen displays actual synthetic device punches", "HTTP-1" in manager.request(review)[1])
                manager.request(review,{**manager.form(review),"action":"pair","in_id":punch_ids[0],"out_id":punch_ids[1],"confirm":"1"})
                with sqlite3.connect(db) as conn:
                    row=conn.execute("SELECT worked_minutes FROM hr_attendance").fetchone()
                    check("Reviewed HTTP pair becomes 480-minute attendance", row is not None and row[0]==480)
                attendance=manager.request("/hr/attendance?month="+date[:7])
                check("Attendance register includes fingerprint workspace and source", attendance[0]==200 and "Open fingerprint workspace" in attendance[1] and "Fingerprint device" in attendance[1])
                doctor = Client(base); doctor.login("doctor@example.test",password)
                check("Unprivileged role cannot view fingerprint workspace", doctor.request(review)[0]==403)
            finally:
                server.terminate()
                try: server.wait(timeout=5)
                except subprocess.TimeoutExpired: server.kill(); server.wait()
    print(f"{sum(RESULTS)}/{len(RESULTS)} fingerprint HTTP checks passed")
    return 0 if RESULTS and all(RESULTS) else 1

if __name__ == "__main__":
    raise SystemExit(main())
