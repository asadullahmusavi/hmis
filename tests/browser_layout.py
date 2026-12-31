"""Optional actual browser layout/interaction smoke checks using ChromeDriver.

Runs against the temporary synthetic-data HTTP server. No external sites,
production credentials or screenshots of real patient records are involved.
If Chrome/ChromeDriver are absent, report the explicit verification gap.
"""
import json
import os
import shutil
import socket
import subprocess
import time
import urllib.request
import urllib.error
from pathlib import Path


def run_browser_checks(base, cookies, check):
    chrome = shutil.which("google-chrome") or shutil.which("chromium") or shutil.which("chromium-browser")
    driver = shutil.which("chromedriver")
    if not driver and os.environ.get("CHROMEWEBDRIVER"):
        candidate = Path(os.environ["CHROMEWEBDRIVER"]) / "chromedriver"
        if candidate.is_file():
            driver = str(candidate)
    if not chrome or not driver:
        print("SKIP Browser layout checks: Chrome/ChromeDriver not available.")
        return

    with socket.socket() as sock:
        sock.bind(("127.0.0.1", 0))
        port = sock.getsockname()[1]
    server = f"http://127.0.0.1:{port}"
    process = subprocess.Popen([driver, f"--port={port}"], stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    session = None

    def request(method, path, body=None):
        data = json.dumps(body).encode() if body is not None else None
        req = urllib.request.Request(server + path, data=data, method=method, headers={"Content-Type": "application/json"})
        with urllib.request.urlopen(req, timeout=25) as response:
            result = json.load(response)
        return result["value"]

    def post(path, body):
        return request("POST", f"/session/{session}" + path, body)

    def execute(script):
        return post("/execute/sync", {"script": script, "args": []})

    def navigate(path):
        post("/url", {"url": base + path})

    def viewport(width, height):
        post("/goog/cdp/execute", {"cmd": "Emulation.setDeviceMetricsOverride", "params": {
            "width": width, "height": height, "deviceScaleFactor": 1, "mobile": False,
        }})

    try:
        try:
            for _ in range(50):
                try:
                    request("GET", "/status")
                    break
                except (OSError, urllib.error.URLError):
                    time.sleep(.1)
            result = request("POST", "/session", {"capabilities": {"alwaysMatch": {
                "browserName": "chrome",
                "goog:chromeOptions": {"binary": chrome, "args": [
                    "--headless=new", "--no-sandbox", "--disable-dev-shm-usage", "--disable-gpu",
                    "--window-size=1366,900",
                ]},
            }}})
            session = result["sessionId"]
        except Exception as exc:
            print("SKIP Browser layout checks: driver could not start:", type(exc).__name__)
            return

        navigate("/login")
        for cookie in cookies:
            post("/cookie", {"cookie": {"name": cookie.name, "value": cookie.value, "path": cookie.path or "/"}})
        viewport(1366, 900)
        navigate("/dashboard")
        check("Default theme remains Clinical Glass",bool(execute("return document.documentElement.dataset.theme==='reference';")))
        desktop = execute("""
            const nav=document.querySelector('.reference-primary-nav');
            const sidebar=document.querySelector('.sidebar');
            const metrics=document.querySelector('.command-metrics');
            const ops=document.querySelector('.command-operational');
            const main=document.querySelector('.main');
            const selected=nav?.querySelector('[aria-current="page"]');
            const loaded=[...document.styleSheets].map(s=>s.href||'');
            return {nav:!!nav,selected:selected?.getAttribute('href'),
                horizontal:nav&&getComputedStyle(nav).display==='flex',
                drawerClosed:getComputedStyle(sidebar).visibility==='hidden'&&sidebar.inert,
                surface:getComputedStyle(document.querySelector('.command-heading')).backgroundImage,
                cards:getComputedStyle(metrics).gridTemplateColumns.split(' ').length,
                panels:getComputedStyle(ops).gridTemplateColumns.split(' ').length,
                mainWidth:main.getBoundingClientRect().width,
                theme:loaded.some(s=>s.includes('/assets/reference-ui.css'))&&!loaded.some(s=>['ios-workspace','cmyk','imperial-fluent','fluent-light','clinical-glass'].some(n=>s.includes('/assets/'+n+'.css'))),
                fits:document.documentElement.scrollWidth<=innerWidth+2};
        """)
        check("Reference desktop: horizontal navigation, hidden module drawer and full-width glass workspace",
              bool(desktop and desktop["nav"] and desktop["selected"]=="/dashboard" and desktop["horizontal"] and desktop["drawerClosed"] and "gradient" in desktop["surface"] and desktop["cards"]==4 and desktop["panels"]==2 and desktop["mainWidth"]>1150 and desktop["theme"] and desktop["fits"]),str(desktop))
        check("2026 dashboard has a dedicated quick-action group and greeting",bool(execute("""
            const hero=document.querySelector('.command-heading');
            const zone=hero?.querySelector('.command-action-zone');
            const links=[...zone?.querySelectorAll('.heading-actions a')||[]];
            return !!hero?.querySelector('.command-intro h1') && !!zone?.querySelector('.command-action-label') &&
                links.length>=1 && links.every(a=>a.getAttribute('href')?.startsWith('/')) &&
                getComputedStyle(zone.querySelector('.heading-actions')).display==='grid';
        """)))
        check("Clinical workspace: visible keyboard focus and active navigation state", bool(execute("""
            const link=document.querySelector('.reference-primary-nav [aria-current="page"]');
            if(!link)return false;
            link.focus();
            const style=getComputedStyle(link);
            return document.activeElement===link && style.outlineStyle!=='none' && parseFloat(style.outlineWidth)>=2;
        """)))
        check("Operational dashboard has no anatomy and gives the schedule a full-width row",bool(execute("""
            const summary=document.querySelector('#hospital-summary');
            const attention=document.querySelector('#attention');
            const schedule=document.querySelector('.command-operational .schedule-panel');
            return !!summary && !!attention && !!schedule &&
                !document.querySelector('.care-anatomy,.care-dashboard-stage,[data-care-rail-toggle]') &&
                !!(summary.compareDocumentPosition(attention)&Node.DOCUMENT_POSITION_FOLLOWING) &&
                getComputedStyle(schedule).gridColumnStart==='1' &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Task navigation groups and dashboard jump links", bool(execute("""
            const groups=[...document.querySelectorAll('#module-navigation [data-nav-section]')].filter(g=>!g.hidden);
            const jumps=[...document.querySelectorAll('.command-center .workspace-jump-nav a')];
            return groups.length>=4 && groups.every(g=>g.querySelector('.nav-item')) &&
                jumps.length>=4 && jumps.every(a=>document.getElementById(a.hash.slice(1))) &&
                !!document.querySelector('.command-heading a[href="/modules/patients/create"]') &&
                !!document.querySelector('.command-heading a[href="/modules/admissions/create"]');
        """)))
        check("Grouped module search hides empty headings and restores navigation",bool(execute("""
            const input=document.querySelector('#module-finder');
            const groups=[...document.querySelectorAll('#module-navigation [data-nav-section]')];
            input.value='no-such-module-2031';input.dispatchEvent(new Event('input',{bubbles:true}));
            const hidden=groups.every(g=>g.hidden);
            input.value='';input.dispatchEvent(new Event('input',{bubbles:true}));
            return hidden&&groups.filter(g=>!g.hidden).length>=4;
        """)))
        check("2028 command launcher searches authorized destinations and restores focus", bool(execute("""
            const launch=document.querySelector('[data-workspace-launch]');
            const dialog=document.querySelector('[data-workspace-command]');
            if(!launch||!dialog)return false;
            launch.focus();
            document.dispatchEvent(new KeyboardEvent('keydown',{key:'k',ctrlKey:true,bubbles:true,cancelable:true}));
            const query=dialog.querySelector('[data-workspace-query]');
            if(!dialog.open||document.activeElement!==query)return false;
            query.value='printing';query.dispatchEvent(new Event('input',{bubbles:true}));
            const links=[...dialog.querySelectorAll('[data-command-link]:not([hidden])')];
            const found=links.some(a=>a.getAttribute('href')==='/printing')&&links.every(a=>a.getAttribute('href').includes('printing')||a.textContent.toLowerCase().includes('printing'));
            query.dispatchEvent(new KeyboardEvent('keydown',{key:'ArrowDown',bubbles:true,cancelable:true}));
            const moved=document.activeElement===links[0];
            query.value='no-module-matches-xyz';query.dispatchEvent(new Event('input',{bubbles:true}));
            const empty=!dialog.querySelector('[data-command-empty]').hidden;
            dialog.querySelector('[data-workspace-close]').click();
            return found&&moved&&empty&&!dialog.open&&document.activeElement===launch;
        """)))
        check("Display density and complete module drawer are reversible",bool(execute("""
            const launcher=document.querySelector('[data-workspace-launch]');
            const dialog=document.querySelector('[data-workspace-command]');
            launcher.click();
            const compact=dialog.querySelector('[data-workspace-density="compact"]');
            compact.click();
            const changed=document.body.dataset.workspaceDensity==='compact'&&compact.getAttribute('aria-pressed')==='true';
            dialog.querySelector('[data-workspace-density="comfortable"]').click();
            dialog.querySelector('[data-workspace-close]').click();
            const button=document.querySelector('[data-sidebar-toggle]');
            const sidebar=document.querySelector('.sidebar');
            button.click();
            const opened=button.getAttribute('aria-expanded')==='true'&&!sidebar.inert&&document.querySelector('.app-shell').inert;
            document.querySelector('[data-drawer-close]').click();
            return changed&&document.body.dataset.workspaceDensity==='comfortable'&&opened&&sidebar.inert&&!document.querySelector('.app-shell').inert&&document.activeElement===button;
        """)))
        tab = execute("""
            const buttons=document.querySelectorAll('[data-schedule-select]');
            if(buttons.length!==2)return false;
            buttons[1].click();
            return buttons[1].getAttribute('aria-pressed')==='true' &&
                document.querySelector('[data-schedule-group="0"]').hidden &&
                !document.querySelector('[data-schedule-group="1"]').hidden;
        """)
        check("Browser schedule switches to the authorized surgery tab", bool(tab))
        check("Browser schedule timeline positions recorded events on the grid", bool(execute("""
            const event=document.querySelector('[data-schedule-group="1"] .timeline-event');
            if(!event)return false;
            const style=getComputedStyle(event);
            return style.gridColumnStart==='9'&&style.gridColumnEnd==='span 2'&&
                event.getBoundingClientRect().width>0;
        """)))

        sidebar_before=execute("""
            document.querySelector('[data-sidebar-toggle]').click();
            const nav=document.getElementById('module-navigation');
            const group=nav.querySelector('details[data-nav-group]');
            if(group)group.open=true;
            nav.scrollTop=nav.scrollHeight;
            return {scroll:nav.scrollTop, group:group?.dataset.navGroup};
        """)
        navigate("/users")
        sidebar_after=execute("""
            document.querySelector('[data-sidebar-toggle]').click();
            const nav=document.getElementById('module-navigation');
            const selected=nav.querySelector('.nav-item[aria-current="page"]');
            const group=nav.querySelector('details[data-nav-group]');
            const bounds=nav.getBoundingClientRect(),row=selected?.getBoundingClientRect();
            return {scroll:nav.scrollTop,group:group?.dataset.navGroup,open:group?.open,
                current:selected?.getAttribute('href'),visible:!!row&&row.top>=bounds.top-2&&row.bottom<=bounds.bottom+2,
                pageScroll:window.scrollY};
        """)
        check("Sidebar restores scroll and expanded group on a full page navigation",
              bool(sidebar_before and sidebar_after and sidebar_before["scroll"]>0 and
                   abs(sidebar_after["scroll"]-sidebar_before["scroll"])<=12 and
                   sidebar_before["group"]==sidebar_after["group"] and sidebar_after["open"] and
                   sidebar_after["current"]=="/users" and sidebar_after["visible"] and
                   sidebar_after["pageScroll"]<=2),str([sidebar_before,sidebar_after]))
        navigate("/users")
        check("Sidebar preserves selected destination and scroll after reload",bool(execute("""
            document.querySelector('[data-sidebar-toggle]').click();
            const nav=document.getElementById('module-navigation');
            const active=nav.querySelector('.nav-item[aria-current="page"]');
            const row=active?.getBoundingClientRect(),bounds=nav.getBoundingClientRect();
            return active?.getAttribute('href')==='/users' && nav.scrollTop>0 &&
                !!row&&row.top>=bounds.top-2&&row.bottom<=bounds.bottom+2;
        """)))
        scroll_before=execute("""
            const nav=document.getElementById('module-navigation');
            nav.scrollTop=nav.scrollHeight;
            return nav.scrollTop;
        """)
        navigate("/dashboard")
        check("Sidebar retains the user's scroll even when active item is outside the viewport",bool(execute("""
            document.querySelector('[data-sidebar-toggle]').click();
            const nav=document.getElementById('module-navigation');
            return nav.scrollTop>0 && document.querySelector('.nav-item[aria-current="page"]')?.getAttribute('href')==='/dashboard' &&
                window.scrollY<=2;
        """)) and scroll_before>0)
        navigate("/modules/patients/1/health")
        check("Reference health: anatomy at left, real measurements at right, and usable zoom controls",bool(execute("""
            const art=document.querySelector('.care-health-stage .care-anatomy-art img');
            const left=document.querySelector('.reference-health-left'),right=document.querySelector('.care-observation-column');
            const zoomIn=document.querySelector('[data-anatomy-zoom="in"]'),zoomOut=document.querySelector('[data-anatomy-zoom="out"]');
            if(!art||!left||!right||!zoomIn||!zoomOut)return false;
            const loaded=art.complete&&art.naturalWidth>0;
            const layout=left.getBoundingClientRect().left<right.getBoundingClientRect().left;
            zoomIn.click();
            const zoomed=parseFloat(art.style.width)>100&&!zoomOut.disabled;
            zoomOut.click();
            return loaded&&layout&&zoomed&&zoomOut.disabled&&
                document.querySelector('.care-art-note')?.textContent.includes('Not patient imaging')&&
                !!document.querySelector('[data-care-mini-plot]')&&!!document.querySelector('.reference-pulse-gauge')&&
                !!document.querySelector('.reference-pulse-range')&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Health HCI: neutral pulse gauge, section destinations and measured header offset",bool(execute("""
            const header=document.querySelector('.reference-header');
            const jump=document.querySelector('.reference-health-jumps');
            const lines=[...document.querySelectorAll('.reference-pulse-gauge line')];
            const offset=parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop);
            const level=document.querySelector('[data-zoom-level]');
            return !!jump&&[...jump.querySelectorAll('a')].every(a=>!!document.querySelector(a.hash))&&
                lines.length===60&&new Set(lines.map(l=>l.getAttribute('stroke'))).size===1&&
                offset>=header.getBoundingClientRect().height&&level?.textContent==='100%';
        """)))
        navigate("/account")
        check("Settings: native theme controls and immediate appearance change",bool(execute("""
            const group=document.querySelector('[data-theme-selector]');
            const original=group?.querySelector('input[value="reference"]');
            const concept=group?.querySelector('input[value="mediflex"]');
            if(!original||!concept||!original.checked)return false;
            concept.click();
            return concept.checked&&document.documentElement.dataset.theme==='mediflex'&&
                localStorage.getItem('sehat-workspace-theme-v1')==='mediflex'&&
                !!document.querySelector('[data-theme-status]').textContent;
        """)))
        navigate("/modules/patients/1/health")
        check("Violet Analytics theme persists across pages and fits desktop",bool(execute("""
            const root=document.documentElement;
            return root.dataset.theme==='mediflex'&&!!document.querySelector('.reference-health-grid')&&
                !!document.querySelector('.reference-pulse-gauge')&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        viewport(390,844)
        navigate("/modules/patients/1/health")
        check("Violet Analytics mobile: clinical data precedes illustration and no page overflow",bool(execute("""
            const a=document.querySelector('.care-observation-column'),b=document.querySelector('.reference-health-left');
            return !!a&&!!b&&a.getBoundingClientRect().top<b.getBoundingClientRect().top&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        viewport(1366,900)
        navigate("/account")
        check("Settings: restore default theme",bool(execute("""
            const r=document.querySelector('[data-theme-selector] input[value="reference"]');
            if(!r)return false;r.click();
            return r.checked&&document.documentElement.dataset.theme==='reference'&&localStorage.getItem('sehat-workspace-theme-v1')==='reference';
        """)))
        check("Appearance: select CMYK and independent element preferences",bool(execute("""
            const root=document.documentElement;
            const theme=document.querySelector('[data-theme-selector] input[value="cmyk"]');
            const select=(key,value)=>{
                const input=document.querySelector('[data-appearance-key="'+key+'"]');
                if(!input)return false;input.value=value;input.dispatchEvent(new Event('change',{bubbles:true}));return input.value===value;
            };
            if(!theme)return false;
            theme.click();
            const preview=document.querySelector('.appearance-demo-panel');
            if(!select('panel','tinted')||getComputedStyle(preview).backgroundColor!=='rgb(238, 246, 249)')return false;
            if(!select('panel','elevated')||getComputedStyle(preview).boxShadow==='none')return false;
            const ok=select('corners','sharp')&&select('buttons','soft')&&
                select('density','compact')&&select('text','large')&&select('contrast','high')&&
                select('table','plain')&&select('scroll','page');
            const primary=document.querySelector('.appearance-sample-primary');
            const state=JSON.parse(localStorage.getItem('sehat-appearance-elements-v1')||'{}');
            return ok&&root.dataset.theme==='cmyk'&&root.dataset.appearanceCorners==='sharp'&&
                root.dataset.appearanceContrast==='high'&&root.dataset.appearanceText==='large'&&
                document.body.dataset.workspaceDensity==='compact'&&state.scroll==='page'&&
                getComputedStyle(preview).borderTopLeftRadius==='4px'&&
                getComputedStyle(primary).color==='rgb(0, 100, 127)'&&
                getComputedStyle(root).getPropertyValue('--primary').trim()==='#00647f'&&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/modules/patients")
        check("Appearance: CMYK, large text, plain rows and page scrolling persist",bool(execute("""
            const root=document.documentElement, table=document.querySelector('.records-panel .table-scroll');
            const control=document.querySelector('.main .search-form input[name=q]');
            const rows=[...table?.querySelectorAll('tbody tr')||[]].filter(row=>!row.matches(':hover,:focus-within'));
            const equalRows=rows.length<2||getComputedStyle(rows[0].querySelector('td')).backgroundColor===getComputedStyle(rows[1].querySelector('td')).backgroundColor;
            return root.dataset.theme==='cmyk'&&root.dataset.appearanceScroll==='page'&&root.dataset.appearancePanel==='elevated'&&
                !!table&&getComputedStyle(table).maxHeight==='none'&&
                getComputedStyle(table.querySelector('th')).position==='static'&&equalRows&&
                !!control&&document.body.dataset.workspaceDensity==='compact'&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        viewport(390,844)
        navigate("/account")
        check("Appearance settings fit mobile with high contrast and larger text",bool(execute("""
            return document.documentElement.dataset.theme==='cmyk'&&
                document.querySelector('[data-appearance-key="text"]').value==='large'&&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        viewport(1366,900)
        navigate("/account")
        check("Appearance: reset restores every default, including existing density setting",bool(execute("""
            const button=document.querySelector('[data-appearance-reset]');
            if(!button)return false;button.click();
            const root=document.documentElement;
            return root.dataset.theme==='reference'&&root.dataset.appearancePanel==='outlined'&&root.dataset.appearanceCorners==='soft'&&
                root.dataset.appearanceButtons==='filled'&&root.dataset.appearanceText==='standard'&&
                root.dataset.appearanceContrast==='standard'&&root.dataset.appearanceTable==='striped'&&root.dataset.appearanceScroll==='contained'&&
                document.body.dataset.workspaceDensity==='comfortable'&&localStorage.getItem('sehat-display-density')==='comfortable';
        """)))
        navigate("/modules/beds")
        bed_directory = execute("""
            const cards=[...document.querySelectorAll('.status-summary-card')];
            const search=document.querySelector('.global-search');
            const input=search?.querySelector('input[name=q]');
            input?.focus();
            const selected=cards.find(c=>c.getAttribute('aria-current')==='true');
            const marker=selected?.querySelector('.status-card-selected');
            const banner=document.querySelector('.demo-message');
            return {
                count:cards.length,
                selected:!!selected,
                notice:!!document.querySelector('.bed-directory-notice'),
                radius:selected?getComputedStyle(selected).borderTopLeftRadius:null,
                marker:marker?getComputedStyle(marker).display:null,
                focused:document.activeElement===input,
                outline:input?getComputedStyle(input).outlineStyle:null,
                border:input?getComputedStyle(input).borderTopWidth:null,
                shadow:search?getComputedStyle(search).boxShadow:null,
                banner:!!banner&&banner.getBoundingClientRect().height>0,
                disclaimer:!!banner&&banner.textContent.includes('Not validated for live clinical use'),
                fits:document.documentElement.scrollWidth<=innerWidth+2
            };
        """)
        check("Refined bed directory: status cards, action hierarchy, warning and single search focus",
              bool(bed_directory and bed_directory["count"]>=2 and bed_directory["selected"] and
                   bed_directory["notice"] and bed_directory["radius"]=="12px" and
                   bed_directory["marker"] not in (None,"none") and bed_directory["focused"] and
                   bed_directory["outline"]=="none" and bed_directory["border"]=="0px" and
                   bed_directory["shadow"] not in (None,"none") and bed_directory["banner"] and
                   bed_directory["disclaimer"] and bed_directory["fits"]), str(bed_directory))
        check("Refined command palette: one search boundary and keyboard-accessible language menu", bool(execute("""
            const menu=document.querySelector('[data-language-menu]');
            menu.querySelector('summary').click();
            const opened=menu.open&&menu.querySelectorAll('button[name=locale]').length===3;
            document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));
            const closed=!menu.open;
            document.querySelector('[data-workspace-launch]').click();
            const dialog=document.querySelector('[data-workspace-command]');
            const input=dialog.querySelector('[data-workspace-query]');
            const wrapper=input.parentElement;
            const focused=dialog.open&&document.activeElement===input&&getComputedStyle(input).outlineStyle==='none'&&getComputedStyle(wrapper).boxShadow!=='none';
            dialog.querySelector('[data-workspace-close]').click();
            return opened&&closed&&focused&&!dialog.open;
        """)))
        navigate("/modules/beds?status=available")
        check("Refined status selection still filters server records", bool(execute("""
            return document.querySelector('.status-summary-card[data-status=available]')?.getAttribute('aria-current')==='true';
        """)))
        navigate("/bed-board")
        check("Browser bed board fits desktop and retains actual draggable cards", bool(execute("""
            return !!document.querySelector('[data-bed-drag]') &&
                document.documentElement.scrollWidth<=innerWidth+2 &&
                getComputedStyle(document.querySelector('.bed-card')).backgroundColor==='rgb(255, 255, 255)';
        """)))
        check("Browser bed map: refined cards, real ward summary, and compact transfer selector", bool(execute("""
            const disclosure=document.querySelector('.transfer-disclosure');
            const art=document.querySelector('.bed-art');
            if(!disclosure||!art)return false;
            const closed=!disclosure.open;
            disclosure.querySelector('summary').click();
            const opened=disclosure.open&&document.querySelector('#source-admission').getClientRects().length>0;
            disclosure.querySelector('summary').click();
            return closed&&opened&&!disclosure.open&&
                !!document.querySelector('.ward-nav-card')&&
                getComputedStyle(art).backgroundColor!=='rgb(255, 255, 255)'&&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/bed-board?view=list")
        check("Browser bed list: real illustrated rows and no horizontal page overflow", bool(execute("""
            const list=document.querySelector('.ward-board-list .bed-card');
            return !!list&&getComputedStyle(list).display==='grid'&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/workspace")
        check("Browser module search clears and restores permitted results",bool(execute("""
            const input=document.querySelector('#directory-query');
            const clear=input.closest('.search-input').querySelector('[data-clear-search]');
            input.value='no-such-module-xyz'; input.dispatchEvent(new Event('input',{bubbles:true}));
            const filtered=!clear.hidden && !document.querySelector('[data-directory-empty]').hidden;
            clear.click();
            return filtered && clear.hidden && input.value==='' && document.querySelector('[data-directory-empty]').hidden;
        """)))
        navigate("/modules/patients/create")
        check("Desktop editing workbench and valid section links",bool(execute("""
            const workbench=document.querySelector('.form-workbench.has-form-rail');
            const rail=workbench?.querySelector('.form-rail');
            return !!rail && getComputedStyle(workbench).gridTemplateColumns.split(' ').length===2 &&
                getComputedStyle(rail).position==='sticky' &&
                [...rail.querySelectorAll('a[href^="#"]')].every(a=>!!document.getElementById(a.hash.slice(1))) &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Loading rings preserve named submitters and prevent duplicate submissions",bool(execute("""
            const form=document.querySelector('.record-form');
            const button=form.querySelector('button[name="_next"]');
            if(!button)return false;
            // Synthetic event exercises feedback only: dispatchEvent does not send a request.
            const event=new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button});
            form.dispatchEvent(event);
            const busy=button.hasAttribute('data-hmis-loading')&&button.getAttribute('aria-busy')==='true'&&
                form.getAttribute('aria-busy')==='true'&&!button.disabled&&new FormData(form,button).get('_next')==='admit'&&
                getComputedStyle(button,'::before').animationName==='hmis-progress-ring';
            const again=new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button});
            form.dispatchEvent(again);
            window.dispatchEvent(new Event('pageshow'));
            return busy&&!event.defaultPrevented&&again.defaultPrevented&&!button.hasAttribute('data-hmis-loading')&&
                !button.hasAttribute('aria-busy')&&!form.hasAttribute('aria-busy');
        """)))
        check("A later submit cancellation releases the shared loading state", bool(post("/execute/async",{"script":"""
            const done=arguments[arguments.length-1];
            const form=document.querySelector('.record-form');
            const button=form.querySelector('button[name="_next"]');
            if(!button){done(false);return;}
            const cancel=event=>event.preventDefault();
            document.addEventListener('submit',cancel,{once:true});
            const event=new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button});
            form.dispatchEvent(event);
            setTimeout(()=>done(event.defaultPrevented&&!button.hasAttribute('data-hmis-loading')&&!form.hasAttribute('aria-busy')),0);
        ""","args":[]})))
        check("Duplicate patient lookup shows and clears its loading ring on cancellation",bool(execute("""
            const form=document.querySelector('[data-intake="patients"]');
            const name=form?.querySelector('#field-name');
            const button=form?.querySelector('[data-duplicate-check]');
            if(!name||!button)return false;
            const original=name.value, fetchOriginal=window.fetch;
            window.fetch=(url,opts)=>new Promise((resolve,reject)=>{
                opts.signal.addEventListener('abort',()=>reject(new DOMException('Aborted','AbortError')),{once:true});
            });
            try {
                name.value='Synthetic spinner check';name.dispatchEvent(new Event('input',{bubbles:true}));
                button.click();
                const busy=button.disabled&&button.hasAttribute('data-hmis-loading')&&button.getAttribute('aria-busy')==='true';
                name.value=original;name.dispatchEvent(new Event('input',{bubbles:true}));
                return busy&&!button.hasAttribute('data-hmis-loading')&&!button.hasAttribute('aria-busy');
            } finally {window.fetch=fetchOriginal;}
        """)))
        check("Browser form: section jumps, inline validation and reversible unsaved state",bool(execute("""
            const form=document.querySelector('.record-form');
            const field=form.querySelector('#field-name');
            if(!field||!form.querySelector('.form-section-nav a'))return false;
            const original=field.value;
            field.value=''; field.checkValidity();
            const invalid=field.getAttribute('aria-invalid')==='true' && !!form.querySelector('[data-hci-field-error]');
            field.value='Synthetic HCI check'; field.dispatchEvent(new Event('input',{bubbles:true}));
            const changed=form.hasAttribute('data-hci-dirty') && !form.querySelector('.hci-unsaved').hidden &&
                !field.hasAttribute('aria-invalid');
            field.value=original; field.dispatchEvent(new Event('input',{bubbles:true}));
            return invalid&&changed&&!form.hasAttribute('data-hci-dirty');
        """)))
        navigate("/modules/patients")
        check("Search/filter loading feedback is reversible",bool(execute("""
            const form=document.querySelector('.records-panel .search-form');
            const button=form?.querySelector('button[type="submit"]');
            if(!button)return false;
            form.dispatchEvent(new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button}));
            const busy=button.hasAttribute('data-hmis-loading')&&form.getAttribute('aria-busy')==='true';
            window.dispatchEvent(new Event('pageshow'));
            return busy&&!button.hasAttribute('data-hmis-loading')&&!form.hasAttribute('aria-busy');
        """)))
        navigate("/modules/admissions/create?patient_id=1")
        check("Browser admission: selected identity and explicit review controls",bool(execute("""
            const form=document.querySelector('[data-intake="admissions"]');
            return !!form && !!form.querySelector('[data-selected-patient] strong') &&
                !!form.querySelector('[name="_admission_confirm"][required]') &&
                form.querySelector('[data-selected-patient]').textContent.includes('HTTP synthetic') &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        # New reference-inspired screens are rendered using actual fixture data.
        for path, selector, label in [
            ("/modules/staff", ".clinical-staff-card", "staff cards"),
            ("/modules/labs", ".clinical-diagnostic-table", "diagnostics table"),
            ("/modules/staff", ".clinical-coverage-row", "staff employment overview"),
            ("/modules/patients/1", ".clinical-patient-overview", "patient profile"),
            ("/modules/patients/1/health", ".clinical-chart-point", "health measurements"),
        ]:
            navigate(path)
            check("Browser desktop: "+label+" fits", bool(execute(
                "return !!document.querySelector("+json.dumps(selector)+") && document.documentElement.scrollWidth<=innerWidth+2;")))
        navigate("/printing/sample/invoice")
        check("2028 print zoom and unapplied layout protection",bool(execute("""
            const zoom=document.querySelector('[data-print-zoom]');
            const sheet=document.querySelector('.print-sheet');
            const button=document.querySelector('[data-print-request] button');
            const paper=document.querySelector('#p-paper');
            if(!zoom||!sheet||!button||!paper)return false;
            zoom.value='75';zoom.dispatchEvent(new Event('change',{bubbles:true}));
            const scaled=sheet.classList.contains('preview-scale-75')&&!button.disabled;
            const previous=paper.value;
            paper.value=previous==='a4'?'a5':'a4';
            paper.dispatchEvent(new Event('change',{bubbles:true}));
            const blocked=button.disabled;
            paper.value=previous;paper.dispatchEvent(new Event('change',{bubbles:true}));
            return scaled&&blocked&&!button.disabled;
        """)))
        check("Print request spinner clears on a rejected request",bool(post("/execute/async",{"script":"""
            const done=arguments[arguments.length-1];
            const form=document.querySelector('[data-print-request]');
            const button=form?.querySelector('button[type=submit]');
            if(!button||button.disabled){done(false);return;}
            const originalFetch=window.fetch;
            let rejectRequest;
            window.fetch=()=>new Promise((resolve,reject)=>{rejectRequest=reject;});
            form.dispatchEvent(new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button}));
            const busy=button.disabled&&button.hasAttribute('data-hmis-loading')&&form.getAttribute('aria-busy')==='true';
            window.fetch=originalFetch;
            if(!rejectRequest){done(false);return;}
            rejectRequest(new Error('Synthetic test rejection'));
            setTimeout(()=>done(busy&&!button.disabled&&!button.hasAttribute('data-hmis-loading')&&!form.hasAttribute('aria-busy')),0);
        ""","args":[]})))
        viewport(390, 844)
        navigate("/modules/beds")
        check("Refined mobile: search remains available, safety text visible and cards fit", bool(execute("""
            const mobile=document.querySelector('.mobile-patient-search');
            const desktop=document.querySelector('.global-search');
            const cards=document.querySelector('.module-status-summary');
            return !!mobile&&getComputedStyle(mobile).display==='flex'&&getComputedStyle(desktop).display==='none'&&
                getComputedStyle(cards).gridTemplateColumns.split(' ').length===2&&
                document.querySelector('.demo-message').getBoundingClientRect().height>0&&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        for path, selector, label in [
            ("/modules/staff", ".clinical-staff-card", "staff cards"),
            ("/modules/labs", ".clinical-diagnostic-table", "diagnostics table"),
            ("/modules/patients/1", ".clinical-patient-overview", "patient profile"),
            ("/modules/patients/1/health", ".clinical-chart-point", "health measurements"),
        ]:
            navigate(path)
            check("Browser mobile: "+label+" fits", bool(execute(
                "return !!document.querySelector("+json.dumps(selector)+") && document.documentElement.scrollWidth<=innerWidth+2;")))
        navigate("/modules/patients/create")
        check("Browser patient registration: grouped intake fits phone viewport",bool(execute("""
            const form=document.querySelector('[data-intake="patients"]');
            return !!form && !!form.querySelector('[data-duplicate-review]') &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/bed-board")
        check("Browser mobile: bed map fits the viewport", bool(execute("""
            return !!document.querySelector('.bed-drawing')&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/dashboard")
        mobile = execute("""
            const c=document.querySelector('.command-center');
            if(!c)return false;
            const sidebar=document.querySelector('.sidebar');
            const closed=getComputedStyle(sidebar).visibility==='hidden';
            document.querySelector('[data-sidebar-toggle]').click();
            const opened=document.body.classList.contains('sidebar-open') && !sidebar.inert;
            document.querySelector('[data-drawer-close]').click();
            return closed&&opened&&!document.body.classList.contains('sidebar-open')&&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)
        check("Browser mobile: responsive dashboard and working navigation drawer", bool(mobile))
        navigate("/modules/patients/1/health")
        check("Default mobile: clinical data precedes illustration",bool(execute("""
            const a=document.querySelector('.care-observation-column'),b=document.querySelector('.reference-health-left');
            return !!a&&!!b&&a.getBoundingClientRect().top<b.getBoundingClientRect().top&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/modules/patients?view=cards")
        check("Browser mobile: patient cards stay within the viewport", bool(execute("""
            return !!document.querySelector('.module-record-card') &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
    except Exception as exc:
        check("Browser interaction and layout checks execute", False, type(exc).__name__+": "+str(exc)[:300])
    finally:
        if session:
            try:
                request("DELETE", "/session/"+session)
            except Exception:
                pass
        process.terminate()
        try:
            process.wait(timeout=5)
        except subprocess.TimeoutExpired:
            process.kill()
            process.wait()
