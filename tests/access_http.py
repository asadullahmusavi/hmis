#!/usr/bin/env python3
"""Real HTTP access-control checks using synthetic users in temporary SQLite."""
from __future__ import annotations
import base64, os, re, secrets, shutil, socket, sqlite3, subprocess, sys, tempfile, time
from pathlib import Path
from http_smoke import Client
ROOT=Path(__file__).resolve().parents[1]
results=[]
def check(label, value):
    results.append(bool(value)); print(('PASS ' if value else 'FAIL ')+label, flush=True)
def main():
    php=os.environ.get('HMIS_PHP') or shutil.which('php')
    if not php: raise RuntimeError('PHP required')
    with tempfile.TemporaryDirectory(prefix='hmis-access-http-') as temp:
        dbfile=Path(temp)/'access.sqlite'; secret='Synthetic-'+secrets.token_hex(12)
        env={**os.environ,'APP_ENV':'testing','DB_DRIVER':'sqlite','DB_DATABASE':str(dbfile),'APP_KEY':base64.b64encode(secrets.token_bytes(32)).decode(),'DEMO_MODE':'false','SESSION_SECURE':'false','HMIS_TEST_SECRET':secret}
        setup=r'''
require 'app/bootstrap.php';
\App\Support\Migrator::run();$db=\App\Support\Database::get();
foreach(['admin','doctor','financial_auditor'] as $role)$db->insert('users',['name'=>'Synthetic '.$role,'email'=>$role.'@example.test','role'=>$role,'active'=>1,'must_change_password'=>0,'password_hash'=>password_hash(getenv('HMIS_TEST_SECRET'),PASSWORD_DEFAULT),'created_at'=>now(),'updated_at'=>now()]);
'''
        def php_run(code): subprocess.run([php,'-d','ffi.enable=true','-r',code],cwd=ROOT,env=env,check=True,capture_output=True)
        php_run(setup)
        with socket.socket() as s: s.bind(('127.0.0.1',0));port=s.getsockname()[1]
        base=f'http://127.0.0.1:{port}';logfile=Path(temp)/'server.log'
        with open(logfile,'wb') as log:
            server=subprocess.Popen([php,'-d','ffi.enable=true','-d','display_errors=1','-d','error_reporting=-1','-S',f'127.0.0.1:{port}','-t','public','public/router.php'],cwd=ROOT,env=env,stdout=log,stderr=log)
            try:
                admin=Client(base)
                for _ in range(100):
                    try:
                        if admin.request('/health')[0]==200: break
                    except OSError: pass
                    time.sleep(.05)
                else: raise RuntimeError('Server did not start')
                check('Anonymous roles access requires login',admin.request('/roles')[3]=='/login')
                check('Admin login works',admin.login('admin@example.test',secret)[0]==200)
                for route in ['/users','/users/1','/roles','/audit']:
                    r=admin.request(route);check('Render '+route,r[0]==200 and 'Warning:' not in r[1])
                themed=admin.request('/users')[1]
                check('Latest shared palette loads after access stylesheet', '/assets/hospital-ui.css?v=9' in themed and themed.index('/assets/hospital-access.css') < themed.index('/assets/hospital-ui.css') and '/assets/appearance.css' not in themed)
                check('Custom-role migration is never applied by HTTP', 'not installed' in admin.request('/roles')[1])
                check('CSRF rejects privileged changes',admin.request('/roles',{'code':'custom_attack'})[0]==419)
                php_run(r"require 'app/bootstrap.php';\App\Support\AccessRoles::migrate();")
                role={**admin.form('/roles'),'code':'custom_finance','label':'Finance observer','active':'1','permissions[]':['accounting.view'],'current_password':secret,'version':''}
                r=admin.request('/roles',role);check('Create custom role through actual form',r[0]==200 and 'Finance observer' in r[1])
                with sqlite3.connect(dbfile) as conn: rid=conn.execute("SELECT id FROM access_roles WHERE code='custom_finance'").fetchone()[0]
                bad=admin.request('/roles',{**role,'version':'1','permissions[]':['*']})
                check('Forged permission rejected without losing edit form', 'reserved permission' in bad[1] and 'Edit custom role' in bad[1])
                password='Temporary-'+secrets.token_hex(12)
                form={**admin.form('/users'),'name':'<script>unsafe</script>','email':'observer@example.test','role':'custom_finance','password':password,'password_confirmation':password,'current_password':secret}
                r=admin.request('/users',form);check('Create named user and escape user-controlled name',r[0]==200 and '&lt;script&gt;unsafe&lt;/script&gt;' in r[1] and '<script>unsafe</script>' not in r[1])
                with sqlite3.connect(dbfile) as conn: uid=conn.execute("SELECT id FROM users WHERE email='observer@example.test'").fetchone()[0]
                observer=Client(base);check('New user forced to change temporary password',observer.login('observer@example.test',password)[3]=='/account')
                check('Password-change gate applies to direct finance requests',observer.request('/accounting')[3]=='/account')
                # Test subsequent access with a legitimately changed password through the HTTP route.
                chosen='Changed-'+secrets.token_hex(12)
                check('User can change own temporary password',observer.request('/account/password',{**observer.form('/account'),'current_password':password,'password':chosen,'password_confirmation':chosen})[3]=='/accounting')
                for role_name in ['doctor','financial_auditor']:
                    c=Client(base);c.login(role_name+'@example.test',secret)
                    check(role_name+' cannot manage roles',c.request('/roles')[0]==403)
                    check(role_name+' cannot submit user creation',c.request('/users',{**c.form('/account'),**form,'_csrf':c.form('/account')['_csrf']})[0]==403)
                auditor=Client(base);auditor.login('financial_auditor@example.test',secret)
                check('Auditor sees finance-only activity', 'Finance-only activity' in auditor.request('/audit')[1])
                check('Clinical activity cannot be retrieved through entity filter','No events match' in auditor.request('/audit?entity=patients')[1])
                r=admin.request('/users/'+str(uid),{**admin.form('/users/'+str(uid)),'name':'Observer','email':'observer@example.test','role':'accountant','active':'1','version':'2','current_password':secret})
                check('Role update succeeds through versioned form',r[0]==200 and 'settings saved' in r[1])
                check('Role update revokes existing browser session',observer.request('/account')[3]=='/login')
                r=admin.request('/users/'+str(uid),{**admin.form('/users/'+str(uid)),'name':'Stale edit','email':'observer@example.test','role':'accountant','active':'1','version':'2','current_password':secret})
                check('Stale HTTP edit is rejected','account changed' in r[1])
                code,csv,headers,_=admin.request('/audit?export=csv')
                check('Activity CSV export uses safe output and excludes passwords',code==200 and 'text/csv' in headers.get('Content-Type','') and secret not in csv and password not in csv)
                recovery='Recovery-'+secrets.token_hex(12)
                import json
                p=subprocess.run([php,'-d','ffi.enable=true','scripts/reset-admin-password.php'],cwd=ROOT,env=env,input=json.dumps({'email':'admin@example.test','password':recovery}),text=True,capture_output=True)
                check('CLI recovery consumes stdin without echoing password',p.returncode==0 and recovery not in p.stdout+p.stderr)
                check('Recovery revokes already signed-in administrator',admin.request('/users')[3]=='/login')
                recovered=Client(base);check('Recovered administrator must change password',recovered.login('admin@example.test',recovery)[3]=='/account')
                log.flush();
                errors=logfile.read_text(errors='replace');
                if re.search(r'PHP (?:Warning|Notice|Deprecated|Fatal error):| 500 ',errors): print(errors[-10000:])
                check('No PHP warnings or internal server errors',not re.search(r'PHP (?:Warning|Notice|Deprecated|Fatal error):| 500 ',logfile.read_text(errors='replace')))
            finally:
                server.terminate()
                try: server.wait(timeout=5)
                except subprocess.TimeoutExpired: server.kill();server.wait()
    print(f'Access HTTP: {sum(results)} passed; {len(results)-sum(results)} failed.')
    return 0 if all(results) else 1
if __name__=='__main__':sys.exit(main())
