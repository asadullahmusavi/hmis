#!/usr/bin/env python3
"""Finance HTTP tests: isolated SQLite database and generated test accounts."""
from __future__ import annotations
import base64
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
from datetime import datetime
from zoneinfo import ZoneInfo
from http_smoke import Client

ROOT=Path(__file__).resolve().parents[1]
results=[]
def check(label, condition):
    results.append(bool(condition))
    print(("PASS " if condition else "FAIL ")+label, flush=True)

def run():
    php=os.environ.get("HMIS_PHP") or shutil.which("php")
    if not php: raise RuntimeError("PHP required")
    with tempfile.TemporaryDirectory(prefix="finance-http-") as temp:
        file=Path(temp)/"finance.sqlite"
        secret="Synthetic-"+secrets.token_hex(16)
        env={**os.environ,"APP_ENV":"testing","DB_DRIVER":"sqlite","DB_DATABASE":str(file),
             "APP_KEY":base64.b64encode(secrets.token_bytes(32)).decode(),"DEMO_MODE":"false",
             "SESSION_SECURE":"false","FIN_TEST_PASSWORD":secret}
        setup=r'''
require 'app/bootstrap.php';
\App\Support\Migrator::run();
$db=\App\Support\Database::get();
foreach(['admin','accountant','finance_controller','financial_auditor','doctor','cashier'] as $role) {
    $db->insert('users',['name'=>'Synthetic '.$role,'email'=>$role.'@example.test',
        'password_hash'=>password_hash(getenv('FIN_TEST_PASSWORD'),PASSWORD_DEFAULT),
        'role'=>$role,'active'=>1,'must_change_password'=>0,'created_at'=>now(),'updated_at'=>now()]);
}
$db->insert('suppliers',['name'=>'Synthetic supplier','status'=>'active','created_at'=>now(),'updated_at'=>now()]);
'''
        def php_run(code):
            subprocess.run([php,"-d","ffi.enable=true","-r",code],env=env,cwd=ROOT,check=True)
        php_run(setup)
        with socket.socket() as sock:
            sock.bind(("127.0.0.1",0));port=sock.getsockname()[1]
        base=f"http://127.0.0.1:{port}"
        logfile=Path(temp)/"http.log"
        with open(logfile,"wb") as log:
            server=subprocess.Popen([php,"-d","ffi.enable=true","-d","display_errors=1","-d","error_reporting=-1",
                 "-d","log_errors=1","-S",f"127.0.0.1:{port}","-t","public","public/router.php"],
                 cwd=ROOT,env=env,stdout=log,stderr=log)
            try:
                admin=Client(base)
                for _ in range(100):
                    try:
                        if admin.request("/health")[0]==200:break
                    except (OSError,urllib.error.URLError):pass
                    time.sleep(.05)
                else:raise RuntimeError("HTTP server did not start.")
                check("Anonymous finance access requires login",admin.request("/accounting")[3]=="/login")
                check("Admin login",admin.login("admin@example.test",secret)[0]==200)
                code,html,_,_=admin.request("/accounting")
                check("Finance setup page before migration",code==200 and "upgrade-accounting.ps1" in html)
                with sqlite3.connect(file) as conn:
                    check("GET does not create finance tables",conn.execute("SELECT COUNT(*) FROM sqlite_master WHERE name='accounting_accounts'").fetchone()[0]==0)
                check("Existing dashboard works without migration",admin.request("/dashboard")[0]==200)
                php_run(r"require 'app/bootstrap.php';\App\Support\AccountingMigrator::run();")
                preparer,reviewer,auditor,doctor,cashier=[Client(base) for _ in range(5)]
                for role,client in [("accountant",preparer),("finance_controller",reviewer),("financial_auditor",auditor),("doctor",doctor),("cashier",cashier)]:
                    result=client.login(role+"@example.test",secret)
                    check(role+" login",result[0]==200)
                    if role in ("accountant","finance_controller","financial_auditor"):
                        check(role+" opens finance",result[3]=="/accounting")
                check("Doctor denied finance",doctor.request("/accounting")[0]==403)
                check("Cashier denied general ledger",cashier.request("/accounting/accounts")[0]==403)
                check("Auditor denied preparation",auditor.request("/accounting/journals/create")[0]==403)
                check("Accountant denied patient register",preparer.request("/modules/patients")[0]==403)
                today=datetime.now(ZoneInfo("Asia/Kabul")).strftime("%Y-%m-%d");start=today[:7]+"-01"
                for route in ["/accounting","/accounting/review","/accounting/close","/accounting/accounts","/accounting/periods","/accounting/journals","/accounting/journals/create",
                    "/accounting/sources","/accounting/payables","/accounting/payables/create","/accounting/budgets",
                    "/accounting/reconciliations","/accounting/reconciliations/create","/accounting/notes","/accounting/reports"]:
                    code,html,_,_=admin.request(route)
                    check("Render "+route,code==200 and "finance-workspace" in html and "Warning:" not in html)
                result=reviewer.request("/accounting/periods",{**reviewer.form("/accounting/periods"),
                    "label":"HTTP current period","starts_on":start,"ends_on":today})
                check("Create period via form",result[0]==200 and "HTTP current period" in result[1])
                with sqlite3.connect(file) as conn:
                    period=conn.execute("SELECT id FROM accounting_periods").fetchone()[0]
                    ids=dict(conn.execute("SELECT code,id FROM accounting_accounts"))
                journal={**preparer.form("/accounting/journals/create"),"kind":"manual","journal_date":today,
                    "description":"Synthetic <script>test</script>","reference":"HTTP-1","evidence":"Synthetic evidence",
                    "lines[0][account_id]":ids["1000"],"lines[0][debit]":"12.34","lines[0][cash_class]":"operating",
                    "lines[1][account_id]":ids["4000"],"lines[1][credit]":"12.34"}
                check("Finance POST requires CSRF",preparer.request("/accounting/journals",{k:v for k,v in journal.items() if k!="_csrf"})[0]==419)
                result=preparer.request("/accounting/journals",{**journal,"lines[1][credit]":"12.35"})
                check("Unbalanced voucher rejected",result[3]=="/accounting/journals/create" and "equal" in result[1].lower())
                result=preparer.request("/accounting/journals",journal)
                match=re.fullmatch(r"/accounting/journals/(\d+)",result[3])
                check("Balanced voucher creates draft",bool(match) and result[0]==200)
                if not match:raise RuntimeError("Journal not created.")
                jid=int(match.group(1))
                check("Voucher description escaped","&lt;script&gt;test&lt;/script&gt;" in result[1])
                with sqlite3.connect(file) as conn:
                    check("Draft is not posted",conn.execute("SELECT status FROM accounting_journals WHERE id=?",(jid,)).fetchone()[0]=="draft")
                result=preparer.request(f"/accounting/journals/{jid}/post",{**preparer.form(f"/accounting/journals/{jid}"),"confirm":"1","review_note":"Unauthorized"})
                check("Accountant cannot post direct URL",result[0]==403)
                result=reviewer.request(f"/accounting/journals/{jid}/post",{**reviewer.form(f"/accounting/journals/{jid}"),"confirm":"1","review_note":"Independent review"})
                check("Reviewer posts actual voucher",result[0]==200 and "Posted" in result[1])
                with sqlite3.connect(file) as conn:
                    check("Posting records independent reviewer",conn.execute("SELECT status,posted_by<>prepared_by FROM accounting_journals WHERE id=?",(jid,)).fetchone()==("posted",1))
                check("Auditor reads posted voucher",auditor.request(f"/accounting/journals/{jid}")[0]==200)
                check("Auditor cannot void by direct URL",auditor.request(f"/accounting/journals/{jid}/void",{**auditor.form(f"/accounting/journals/{jid}"),"confirm":"1","review_note":"No"})[0]==403)
                bill={**preparer.form("/accounting/payables/create"),"supplier_id":"1","document_number":"HTTP-BILL-1",
                      "journal_date":today,"due_date":today,"description":"Synthetic bill","evidence":"Reviewed",
                      "confirm":"1","allocations[0][account_id]":ids["5000"],"allocations[0][amount]":"25.00"}
                result=preparer.request("/accounting/payables",bill)
                check("Supplier bill creates linked draft",bool(re.fullmatch(r"/accounting/payables/\d+",result[3])))
                if not re.fullmatch(r"/accounting/payables/\d+",result[3]):
                    print(result[1][-8000:]);log.flush();print(logfile.read_text(errors="replace")[-12000:]);raise RuntimeError("Bill not created.")
                bill_id=int(result[3].rsplit("/",1)[1])
                with sqlite3.connect(file) as conn:
                    bill_journal=conn.execute("SELECT journal_id FROM accounting_supplier_bills WHERE id=?",(bill_id,)).fetchone()[0]
                check("Supplier voucher links to allocated bill",f"/accounting/payables/{bill_id}" in reviewer.request(f"/accounting/journals/{bill_journal}")[1])
                result=reviewer.request(f"/accounting/journals/{bill_journal}/post",{**reviewer.form(f"/accounting/journals/{bill_journal}"),"confirm":"1","review_note":"Independent review"})
                check("Supplier bill posts through independent review",result[0]==200 and "Posted" in result[1])
                dashboard=admin.request("/accounting?start="+start+"&end="+today)[1]
                check("Finance groups, date shortcuts and signed chart", all(x in dashboard for x in ["finance-nav-groups","finance-period-shortcuts","finance-trend-chart","Monthly figures","Period performance","Financial position"]))
                check("Finance overview section links point to rendered sections", "workspace-jump-nav" in dashboard and all(('href="#'+target+'"') in dashboard and ('id="'+target+'"') in dashboard for target in ["finance-period","finance-performance","finance-position","finance-trend","finance-coverage","finance-recent"]))
                library=admin.request("/accounting/reports?start="+start+"&end="+today)[1]
                check("Report library retains selected period and provides searchable catalog", "data-report-search" in library and ("start="+start) in library and library.count("data-report-item")==15)
                check("Journal preparation exposes per-line preview", "data-line-status" in preparer.request("/accounting/journals/create")[1])
                check("Reconciliation preview is separate from approval", "data-recon-preview" in preparer.request("/accounting/reconciliations/create")[1])
                keys=["trial-balance","profit-loss","financial-position","cash-flow","equity","general-ledger","journal-register",
                      "source-coverage","receivables","payables","cash-register","inventory","department","budget","notes"]
                query=f"start={start}&end={today}&account_id={ids['1000']}&period_id={period}"
                for key in keys:
                    url=f"/accounting/reports/{key}?{query}"
                    code,html,_,_=auditor.request(url)
                    check("Print paper "+key,code==200 and "finance-report-paper" in html and "Unaudited" in html)
                    printed=auditor.request(url+"&print=1")
                    check("Unified printable accounting report "+key,printed[0]==200 and "print-sheet" in printed[1] and "Unaudited" in printed[1])
                    code,csv,headers,_=auditor.request(url+"&export=csv")
                    check("CSV "+key,code==200 and "text/csv" in headers.get("Content-Type","") and "AFN" in csv)
                check("Clinical role cannot export finance",doctor.request("/accounting/reports/trial-balance?export=csv")[0]==403)
                check("Finance stylesheet served",admin.request("/assets/hospital-finance.css")[0]==200)
                check("Finance JS served",admin.request("/assets/finance.js")[0]==200)
                check("Unknown finance route rejected",admin.request("/accounting/no-such-page")[0]==404)
                log.flush()
                check("No PHP warnings or server failures",not re.search(r"PHP (?:Warning|Notice|Deprecated|Fatal error):| 500 ",logfile.read_text(errors="replace")))
            finally:
                server.terminate()
                try:server.wait(timeout=5)
                except subprocess.TimeoutExpired:server.kill();server.wait()
    print(f"Finance HTTP: {sum(results)} passed; {len(results)-sum(results)} failed.")
    return 0 if all(results) else 1
if __name__=="__main__":sys.exit(run())
