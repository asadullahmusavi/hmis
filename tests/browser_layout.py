"""Optional actual browser layout/interaction smoke checks using ChromeDriver.

Runs against the temporary synthetic-data HTTP server. No external sites,
production credentials or screenshots of real patient records are involved.
If Chrome/ChromeDriver are absent, report the explicit verification gap.
"""
import json
import base64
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
        desktop=execute("""
            const nav=document.querySelector('#module-navigation'), sidebar=document.querySelector('.sidebar'), header=document.querySelector('.hospital-header');
            const metrics=document.querySelector('.command-metrics'), ops=document.querySelector('.command-operational'), main=document.querySelector('.main');
            const loaded=[...document.styleSheets].map(s=>s.href||'');
            return {selected:nav.querySelector('[aria-current="page"]')?.getAttribute('href'),
                rail:getComputedStyle(sidebar).visibility==='visible'&&!sidebar.inert&&getComputedStyle(sidebar).position==='fixed',
                header:getComputedStyle(header).backgroundColor,
                sidebar:getComputedStyle(sidebar).backgroundColor,
                canvas:getComputedStyle(document.body).backgroundColor,
                primary:getComputedStyle(document.querySelector('.command-heading .primary')).backgroundColor,
                surface:getComputedStyle(document.querySelector('.command-metric')).backgroundColor,
                radius:getComputedStyle(document.querySelector('.command-summary')).borderTopLeftRadius,
                metricRadius:getComputedStyle(document.querySelector('.command-metric')).borderTopLeftRadius,
                cards:getComputedStyle(metrics).gridTemplateColumns.split(' ').length,panels:getComputedStyle(ops).gridTemplateColumns.split(' ').length,
                mainWidth:main.getBoundingClientRect().width,
                theme:['crux-layout','crux-tokens','crux-components','crux-patterns'].every(n=>loaded.some(s=>s.includes('/assets/'+n+'.css')))&&!loaded.some(s=>['hospital-layout','hospital-ui','hospital-hero','hospital-compact','hospital-visits','reference-ui','appearance','workspace-2028','cmyk','ios-workspace','fluent-light'].some(n=>s.includes('/assets/'+n+'.css'))),
                fits:document.documentElement.scrollWidth<=innerWidth+2};
        """)
        check("Desktop hospital workstation: persistent navigation, solid surfaces and consistent design tokens",
              bool(desktop and desktop["selected"]=="/dashboard" and desktop["rail"] and desktop["header"]=="rgb(255, 255, 255)" and desktop["sidebar"]=="rgb(255, 255, 255)" and desktop["canvas"]=="rgb(245, 247, 246)" and desktop["primary"]=="rgb(23, 105, 93)" and desktop["surface"]=="rgb(255, 255, 255)" and desktop["radius"]=="12px" and desktop["metricRadius"]=="12px" and desktop["cards"]==4 and desktop["panels"]==2 and desktop["mainWidth"]>950 and desktop["theme"] and desktop["fits"]),str(desktop))
        check("Crux overview retains recorded activity context and a readable timestamp",bool(execute("""
            const hero=document.querySelector('#hospital-summary .crux-summary');
            if(!hero)return false;
            const time=hero.querySelector('time');
            const title=hero.querySelector('#summary-heading');
            return !!title && !!time?.dateTime && !!hero.querySelector('.crux-summary-description') &&
                [...document.styleSheets].some(s=>(s.href||'').includes('/assets/crux-patterns.css')) &&
                getComputedStyle(hero).backgroundImage==='none' &&
                hero.getBoundingClientRect().height<=76 &&
                Math.abs(hero.getBoundingClientRect().width-document.querySelector('.command-metrics').getBoundingClientRect().width)<2 &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Crux preferences modal opens, focuses its control and cancels without changing settings",bool(execute("""
            const trigger=document.querySelector('.crux-pref-launch'),dialog=document.querySelector('[data-crux-display-dialog]');
            if(!trigger||!dialog)return false;
            const previous=window.SehatDisplay.get('text');
            trigger.click();
            const field=dialog.querySelector('[data-crux-pref="text"]');
            const opened=dialog.open&&dialog.contains(document.activeElement);
            field.value=previous==='standard'?'large':'standard';
            dialog.querySelector('[data-crux-cancel]').click();
            return opened&&!dialog.open&&window.SehatDisplay.get('text')===previous;
        """)))
        check("Crux preferences modal applies browser settings without a server mutation",bool(execute("""
            const trigger=document.querySelector('.crux-pref-launch'),dialog=document.querySelector('[data-crux-display-dialog]');
            trigger.click();
            dialog.querySelector('[data-crux-pref="text"]').value='large';
            dialog.querySelector('[data-crux-pref="scroll"]').value='page';
            dialog.querySelector('form').requestSubmit();
            const applied=!dialog.open&&window.SehatDisplay.get('text')==='large'&&document.documentElement.dataset.displayScroll==='page';
            window.SehatDisplay.reset();
            return applied;
        """)))
        try:
            post("/goog/cdp/execute",{"cmd":"Emulation.setEmulatedMedia","params":{"features":[{"name":"prefers-reduced-motion","value":"reduce"}]}})
            check("Reduced motion disables Crux modal animation",bool(execute("""
                const trigger=document.querySelector('.crux-pref-launch'),dialog=document.querySelector('[data-crux-display-dialog]');
                trigger.click();const off=getComputedStyle(dialog).animationName==='none';dialog.close();return off;
            """)))
        finally:
            post("/goog/cdp/execute",{"cmd":"Emulation.setEmulatedMedia","params":{"features":[]}})
        # Real same-origin reporting through the new header dialog.
        check("HMIS AI opens a keyboard-focusable local report dialog",bool(execute("""
            const launch=document.querySelector('[data-assistant-launch]'),dialog=document.querySelector('[data-assistant-dialog]');
            if(!launch||!dialog)return false;
            launch.click();
            return dialog.open&&document.activeElement===dialog.querySelector('[data-assistant-query]')&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        assistant=post("/execute/async",{"script":"""
            const done=arguments[arguments.length-1],dialog=document.querySelector('[data-assistant-dialog]');
            if(!dialog?.open){done(false);return;}
            const form=dialog.querySelector('[data-assistant-query-form]'),input=dialog.querySelector('[data-assistant-query]'),button=dialog.querySelector('[data-assistant-submit]'),result=dialog.querySelector('[data-assistant-result]');
            input.value='gen report of 3 last day appointment and patent';form.requestSubmit(button);
            const busy=button.disabled&&button.hasAttribute('data-hmis-loading');
            const start=Date.now();
            const timer=setInterval(()=>{
                if(!button.disabled){
                    clearInterval(timer);
                    done(busy&&!result.hidden&&result.querySelectorAll('tbody tr').length===3&&result.querySelectorAll('.assistant-metric').length===2&&!result.querySelector('[data-assistant-download]').hidden);
                }else if(Date.now()-start>10000){clearInterval(timer);done(false);}
            },40);
        ""","args":[]})
        check("HMIS AI executes a real report request, shows loading and enables CSV",bool(assistant))
        check("Closing HMIS AI clears the transient report and query",bool(execute("""
            const dialog=document.querySelector('[data-assistant-dialog]');
            dialog.querySelector('[data-assistant-close]').click();
            return !dialog.open&&dialog.querySelector('[data-assistant-query]').value===''&&dialog.querySelector('[data-assistant-result]').hidden;
        """)))
        check("Hospital dashboard has a compact quick-action toolbar",bool(execute("""
            const hero=document.querySelector('.command-heading');
            const zone=hero?.querySelector('.command-action-zone');
            const links=[...zone?.querySelectorAll('.heading-actions a')||[]];
            return !!hero?.querySelector('.command-intro h1') && zone?.getAttribute('aria-label')==='Quick actions' &&
                !!hero.querySelector('.command-caption')&&!hero.querySelector('.command-greeting,.command-action-label') &&
                links.length>=1 && links.length<=3 && !hero.querySelector('.command-more-actions') &&
                links.every(a=>a.getAttribute('href')?.startsWith('/')) &&
                getComputedStyle(zone.querySelector('.heading-actions')).display==='flex';
        """)))
        check("Clinical workspace: visible keyboard focus and active navigation state", bool(execute("""
            const link=document.querySelector('#module-navigation [aria-current="page"]');
            if(!link)return false;
            link.focus();
            const style=getComputedStyle(link);
            return document.activeElement===link && style.outlineStyle!=='none' && parseFloat(style.outlineWidth)>=2;
        """)))
        check("Dashboard uses actual comparison graphics in all four summary metrics",bool(execute("""
            const cards=[...document.querySelectorAll('.command-metrics .command-metric')];
            return cards.length===4&&cards.every(card=>{
                const comparison=card.querySelector('.metric-comparison'),svg=comparison?.querySelector('svg');
                return !!svg?.getAttribute('aria-label')&&getComputedStyle(comparison).pointerEvents==='none'&&
                    !!card.querySelector('.metric-comparison-caption');
            })&&document.querySelector('[data-metric-kind="capacity"] .metric-distribution')!==null&&
                document.querySelectorAll('.metric-sparkline').length===3;
        """)))
        check("Patient activity replaces ward capacity and all primary panels collapse and expand",bool(execute("""
            const ops=document.querySelector('#daily-operations'),activity=ops?.querySelector('#patient-activity-chart');
            const button=ops?.querySelector('[data-dashboard-collapse-all]'),panels=[...ops?.querySelectorAll('.dashboard-collapse')||[]];
            if(!activity||!button||panels.length!==3||!activity.open)return false;
            const replaced=!document.querySelector('.bed-overview-panel')&&!!activity.querySelector('.activity-bars');
            button.click();const closed=panels.every(p=>!p.open)&&button.getAttribute('aria-expanded')==='false';
            button.click();const reopened=panels.every(p=>p.open)&&button.getAttribute('aria-expanded')==='true';
            return replaced&&closed&&reopened&&!document.querySelector('#work-queues').open;
        """)))
        check("Modern schedule shows exact times, semantic status and no clipped event cards",bool(execute("""
            const agenda=document.querySelector('.compact-agenda'),event=agenda?.querySelector('.schedule-event');
            return !!event?.querySelector('.event-time strong')&&!!event.querySelector('.event-state .badge')&&
                event.getBoundingClientRect().width<=agenda.getBoundingClientRect().width+2&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Priority-first dashboard keeps recorded attention before compact metrics and schedule",bool(execute("""
            const summary=document.querySelector('#hospital-summary');
            const attention=document.querySelector('#attention');
            const schedule=document.querySelector('.command-operational .schedule-panel');
            return !!summary && !!attention && !!schedule &&
                !document.querySelector('.care-anatomy,.care-dashboard-stage,[data-care-rail-toggle]') &&
                !!(attention.compareDocumentPosition(summary)&Node.DOCUMENT_POSITION_FOLLOWING) &&
                !document.querySelector('.segmented-gauge,.ward-column-chart') &&
                document.querySelector('#work-queues') instanceof HTMLDetailsElement &&
                !document.querySelector('#work-queues').open &&
                !!document.querySelector('.compact-agenda') &&
                getComputedStyle(schedule).gridColumnStart==='1' &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Daylight dashboard separates title and actions from visible priority queues",bool(execute("""
            const toolbar=document.querySelector('.command-priority-toolbar'),row=toolbar?.querySelector('.attention-single-row');
            const title=toolbar?.querySelector('h1'),tiles=[...row?.querySelectorAll('.attention-tile')||[]];
            const actions=[...toolbar?.querySelectorAll('.heading-actions a')||[]];
            if(!title||!row||!tiles.length||!actions.length)return false;
            const box=toolbar.getBoundingClientRect(),attention=toolbar.querySelector('.attention-strip').getBoundingClientRect();
            const bottom=Math.max(title.getBoundingClientRect().bottom,...actions.map(el=>el.getBoundingClientRect().bottom));
            return tiles.length===Number(row.dataset.attentionCount)&&tiles.length<=3&&actions.length<=3&&
                [...tiles,...actions].every(el=>{const r=el.getBoundingClientRect();return r.left>=box.left-2&&r.right<=box.right+2&&r.height>=32&&!!el.getAttribute('aria-label');})&&
                attention.top>=bottom-2&&toolbar.getBoundingClientRect().height<=160&&getComputedStyle(toolbar).overflowX==='visible'&&
                !document.querySelector('.attention-more,.attention-number,.command-more-actions')&&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Task navigation groups and dashboard jump links", bool(execute("""
            const groups=[...document.querySelectorAll('#module-navigation [data-nav-section]')].filter(g=>!g.hidden);
            const jumps=[...document.querySelectorAll('.command-center .workspace-jump-nav a')];
            return groups.length>=4 && groups.every(g=>g.querySelector('.nav-item')) &&
                jumps.length>=4 && jumps.every(a=>document.getElementById(a.hash.slice(1))) && !jumps.some(a=>a.hash==='#attention') &&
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
        check("Display density is reversible without hiding desktop navigation",bool(execute("""
            const launcher=document.querySelector('[data-workspace-launch]');
            const dialog=document.querySelector('[data-workspace-command]');
            launcher.click();
            const compact=dialog.querySelector('[data-workspace-density="compact"]');
            compact.click();
            const changed=document.body.dataset.workspaceDensity==='compact'&&compact.getAttribute('aria-pressed')==='true';
            dialog.querySelector('[data-workspace-density="comfortable"]').click();
            dialog.querySelector('[data-workspace-close]').click();
            const sidebar=document.querySelector('.sidebar');
            return changed&&document.body.dataset.workspaceDensity==='comfortable'&&
                !sidebar.inert&&getComputedStyle(sidebar).visibility==='visible'&&!document.querySelector('.app-shell').inert;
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
            const disclosure=document.querySelector('[data-schedule-group="1"] .schedule-timeline-disclosure');
            if(!disclosure||disclosure.open)return false;
            disclosure.querySelector('summary').click();
            const event=disclosure.querySelector('.timeline-event');
            if(!event)return false;
            const style=getComputedStyle(event);
            return style.gridColumnStart==='9'&&style.gridColumnEnd==='span 2'&&
                event.getBoundingClientRect().width>0;
        """)))

        sidebar_before=execute("""
            const nav=document.getElementById('module-navigation');
            const group=nav.querySelector('details[data-nav-group]');
            if(group)group.open=true;
            nav.scrollTop=nav.scrollHeight;
            return {scroll:nav.scrollTop,group:group?.dataset.navGroup};
        """)
        navigate("/users")
        sidebar_after=execute("""
            const nav=document.getElementById('module-navigation');
            const current=nav.querySelector('.nav-item[aria-current="page"]');
            const group=nav.querySelector('details[data-nav-group]');
            const bounds=nav.getBoundingClientRect(),row=current?.getBoundingClientRect();
            return {scroll:nav.scrollTop,group:group?.dataset.navGroup,open:group?.open,
                current:current?.getAttribute('href'),visible:!!row&&row.top>=bounds.top-3&&row.bottom<=bounds.bottom+3,pageScroll:window.scrollY};
        """)
        check("Department navigation retains expanded groups and keeps the active destination visible",
              bool(sidebar_before and sidebar_after and sidebar_before["group"]==sidebar_after["group"] and sidebar_after["open"] and sidebar_after["current"]=="/users" and sidebar_after["visible"] and sidebar_after["pageScroll"]<=2),str([sidebar_before,sidebar_after]))
        navigate("/dashboard")
        check("Navigation reveals the active module without moving the document",bool(execute("""
            const nav=document.getElementById('module-navigation'), active=nav.querySelector('.nav-item[aria-current="page"]');
            const row=active?.getBoundingClientRect(),bounds=nav.getBoundingClientRect();
            return active?.getAttribute('href')==='/dashboard'&&row.top>=bounds.top-3&&row.bottom<=bounds.bottom+3&&window.scrollY<=2;
        """)))
        navigate("/modules/patients/1/health")
        check("Patient chart: persistent identity, actual measurements and record-first layout",bool(execute("""
            const banner=document.querySelector('#patient-identity'), latest=document.querySelector('#latest-observations'), records=document.querySelector('#recorded-measurements');
            const chart=document.querySelector('.hospital-trend-section'), header=document.querySelector('.hospital-header');
            const links=[...document.querySelectorAll('.clinical-section-links a')];
            return !!banner&&!!latest&&!!records&&!!chart&&!!header&&
                !!banner.querySelector('.hospital-patient-identifiers')&&getComputedStyle(banner).position==='sticky'&&
                banner.getBoundingClientRect().top<latest.getBoundingClientRect().top&&
                records.getBoundingClientRect().top<chart.getBoundingClientRect().top&&
                !!document.querySelector('.clinical-chart-point')&&links.every(a=>!!document.querySelector(a.hash))&&
                !document.querySelector('.care-anatomy,.reference-pulse-gauge')&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        check("Patient identity remains visible while reviewing measurements",bool(execute("""
            const banner=document.querySelector('#patient-identity'), header=document.querySelector('.hospital-header');
            const target=document.querySelector('#recorded-measurements');
            target.scrollIntoView({block:'start'});
            const y=banner.getBoundingClientRect(),h=header.getBoundingClientRect(),t=target.getBoundingClientRect();
            const padding=parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop);
            return y.top>=h.bottom-2&&y.top<=h.bottom+3&&t.top>=y.bottom-2&&padding>=h.height+y.height;
        """)))
        navigate("/account")
        check("Display preferences: larger text, compact spacing and page scrolling without themes",bool(execute("""
            const set=(key,value)=>{const input=document.querySelector('[data-display-key="'+key+'"]');if(!input)return false;input.value=value;input.dispatchEvent(new Event('change',{bubbles:true}));return input.value===value;};
            return set('density','compact')&&set('text','large')&&set('scroll','page')&&document.documentElement.dataset.displayText==='large'&&document.body.dataset.workspaceDensity==='compact'&&!document.querySelector('[data-theme-selector]');
        """)))
        navigate("/modules/patients")
        check("Display preferences persist and page scroll disables nested vertical table scrolling",bool(execute("""
            const table=document.querySelector('.records-panel .table-scroll');
            return !!table&&document.documentElement.dataset.displayScroll==='page'&&getComputedStyle(table).maxHeight==='none'&&
                getComputedStyle(table.querySelector('th')).position==='static'&&getComputedStyle(table.querySelector('td')).fontSize==='16px'&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/account")
        check("Reset restores all accessibility preferences",bool(execute("""
            document.querySelector('[data-display-reset]').click();
            return document.documentElement.dataset.displayText==='standard'&&document.documentElement.dataset.displayScroll==='contained'&&document.body.dataset.workspaceDensity==='comfortable';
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
        check("Age/DOB segmented input defaults to age and disables inactive fields",bool(execute("""
            const group=document.querySelector('[data-patient-birth]'),age=group?.querySelector('input[value=age]'),dob=group?.querySelector('input[value=dob]');
            if(!age||!dob)return false;
            const years=group.querySelector('#field-age-years'),date=group.querySelector('#field-date_of_birth');
            const initial=age.checked&&!years.disabled&&date.disabled&&group.querySelector('[data-birth-panel=dob]').hidden;
            dob.click();const switched=dob.checked&&years.disabled&&!date.disabled&&!group.querySelector('[data-birth-panel=dob]').hidden;
            age.click();return initial&&switched&&age.checked&&!years.disabled&&date.disabled;
        """)))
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
                getComputedStyle(button,'::before').animationName==='crux-button-spin';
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
        navigate("/modules/appointments/create")
        check("Appointment end-time preview updates without saving and handles midnight",bool(execute("""
            const start=document.querySelector('#field-starts_at'),duration=document.querySelector('#field-duration_minutes');
            const preview=document.querySelector('[data-appointment-time-preview]'),end=preview?.querySelector('[data-appointment-end]');
            if(!start||!duration||!end)return false;
            const originalStart=start.value,originalDuration=duration.value;
            start.value='2027-01-01T23:50';duration.value='30';
            duration.dispatchEvent(new Event('input',{bubbles:true}));
            const midnight=end.textContent==='2027-01-02 · 00:20';
            duration.value='2';duration.dispatchEvent(new Event('input',{bubbles:true}));
            const invalid=end.textContent==='—';
            start.value=originalStart;duration.value=originalDuration;duration.dispatchEvent(new Event('input',{bubbles:true}));
            return midnight&&invalid&&!preview.hidden;
        """)))
        navigate("/modules/patients/1")
        check("Patient profile keeps care actions together and visible",bool(execute("""
            const bar=document.querySelector('#patient-care-actions');
            const links=[...bar?.querySelectorAll('.care-action-buttons a')||[]];
            return !!bar&&links.length>=2&&links.some(a=>a.getAttribute('href')==='/modules/encounters/create?patient_id=1')&&
                links.some(a=>a.getAttribute('href')==='/modules/appointments/create?patient_id=1')&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/modules/appointments")
        check("New appointment filters stay in the advanced filter disclosure",bool(execute("""
            const details=document.querySelector('[data-register-advanced]');
            if(!details||details.open)return false;
            details.querySelector('summary').click();
            return !!details.querySelector('#care-clinician')&&!!details.querySelector('input[name=from]')&&!!details.querySelector('input[name=through]')&&
                details.querySelector('#care-clinician').getClientRects().length>0&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        # A compact register remains a single row at a practical desktop width.
        viewport(1440, 900)
        for compact_path in ["/modules/patients","/modules/appointments","/modules/encounters"]:
            navigate(compact_path)
            check("Compact register: "+compact_path, bool(execute("""
                const form=document.querySelector('#clinical-record-list .search-form');
                if(!form)return false;
                const nodes=['.register-count','.register-query-field .search-input','.register-search-actions .primary','[data-register-view]','.register-advanced summary',(form.querySelector("[data-register-registry]")?"[data-register-registry]":(form.querySelector("#date-filter")?"#date-filter":"#status-filter"))].map(s=>form.querySelector(s));
                if(nodes.some(n=>!n))return false;
                const centers=nodes.map(n=>{const r=n.getBoundingClientRect();return r.top+r.height/2;});
                return Math.max(...centers)-Math.min(...centers)<4 &&
                    form.getBoundingClientRect().height<=62 && document.documentElement.scrollWidth<=innerWidth+2;
            """)))
        viewport(1366, 900)
        navigate("/modules/patients")
        check("Professional patient register combines identity and keeps actions on one row",bool(execute("""
            const table=document.querySelector('.register-data-table'),actions=[...table?.querySelectorAll('.record-actions a')||[]];
            if(!table||!actions.length)return false;
            const identity=table.querySelector('.register-identity'),rows=[...table.querySelectorAll('.register-row-actions')];
            const print=table.querySelector('.record-print'),bounds=table.closest('.records-table-region');
            return !!table.querySelector('.patient-birth-summary')&&!!identity?.querySelector('.record-code')&&
                !!identity?.querySelector('.register-name')&&!table.querySelector('th[data-col=mrn]')&&
                actions.every(a=>parseFloat(getComputedStyle(a).minHeight)>=36&&getComputedStyle(a).borderRadius==='8px')&&
                rows.every(row=>getComputedStyle(row).flexWrap==='nowrap'&&[...row.children].every(a=>Math.abs(a.getBoundingClientRect().top-row.children[0].getBoundingClientRect().top)<2))&&
                !!print?.getAttribute('aria-label')&&Math.abs(print.getBoundingClientRect().width-print.getBoundingClientRect().height)<=1&&
                getComputedStyle(table.querySelector('td[data-col=sex]')).whiteSpace==='nowrap'&&
                bounds.scrollWidth<=bounds.clientWidth+2&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/modules/invoices")
        check("Invoice table keeps amounts, status words and action groups intact",bool(execute("""
            const table=document.querySelector('.register-data-table'),status=table?.querySelector('.status-cell .badge');
            const amounts=[...table?.querySelectorAll('td[data-cell-kind=amount]')||[]],group=table?.querySelector('.register-row-actions');
            return !!status&&getComputedStyle(status).whiteSpace==='nowrap'&&amounts.length>=2&&
                amounts.every(td=>getComputedStyle(td).whiteSpace==='nowrap'&&getComputedStyle(td).textAlign==='end')&&
                !!group&&getComputedStyle(group).flexWrap==='nowrap'&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/modules/patients")
        search_disclosure=execute("""
            const form=document.querySelector('.records-panel .search-form'),advanced=form?.querySelector('[data-register-advanced]');
            const query=form?.querySelector('#list-search'),hint=document.querySelector('#list-search-help');
            if(!advanced||!query||!hint)return {found:false};
            const initialClosed=!advanced.open;
            const closed=form.querySelector('#page-size').getClientRects().length===0;
            advanced.querySelector('summary').click();
            const visible=advanced.open&&form.querySelector('#page-size').getClientRects().length>0;
            advanced.querySelector('summary').click();
            return {found:true,initialClosed,closed,visible,reclosed:!advanced.open,
                hint:hint.textContent.includes('MRN')&&hint.textContent.includes('phone'),
                described:query.getAttribute('aria-describedby')===hint.id,
                fits:document.documentElement.scrollWidth<=innerWidth+2};
        """)
        check("Register search is clear by default with optional advanced controls",
              bool(search_disclosure and all(search_disclosure.values())),str(search_disclosure))
        check("Register search has one border, one focus boundary and aligned actions",bool(execute("""
            const input=document.querySelector('#list-search'),shell=input?.closest('.search-input');
            const button=document.querySelector('.register-search-actions .primary');
            if(!input||!shell||!button)return false;
            input.focus();
            const a=getComputedStyle(input),b=getComputedStyle(shell);
            return a.borderTopWidth==='0px'&&a.boxShadow==='none'&&a.outlineStyle==='none'&&
                b.borderTopWidth==='1px'&&b.boxShadow!=='none'&&
                Math.abs(shell.getBoundingClientRect().height-button.getBoundingClientRect().height)<2;
        """)))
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
        navigate("/modules/payments/create?invoice_id=1")
        check("Cashier: explicit full balance action and amount bound",bool(execute("""
            const invoice=document.querySelector('#field-invoice_id'),amount=document.querySelector('#field-amount'),fill=document.querySelector('[data-pay-full]');
            const remaining=Number(invoice?.selectedOptions[0]?.dataset.remainingMinor);
            if(!invoice||!amount||!fill||!Number.isFinite(remaining)||remaining<=0||fill.disabled)return false;
            const initial=amount.value;
            fill.click();
            return initial===''&&amount.value===(remaining/100).toFixed(2)&&amount.max===(remaining/100).toFixed(2)&&document.activeElement===amount&&document.querySelector('[data-payment-after]').textContent==='0.00 AFN';
        """)))
        check("Cashier: refresh preserves selected invoice and draft amount",bool(post("/execute/async",{"script":"""
            const done=arguments[arguments.length-1],invoice=document.querySelector('#field-invoice_id'),amount=document.querySelector('#field-amount'),search=invoice?.closest('[data-reference]')?.querySelector('input[type=search]');
            if(!invoice||!amount||!search){done(false);return;}
            const selected=invoice.value,entered=amount.value;
            let finished=false,busy=false;
            const finish=value=>{if(!finished){finished=true;done(value);}};
            const wrapper=invoice.closest('[data-reference]'),loader=wrapper?.querySelector('.crux-reference-loader');
            const idle=!!loader&&getComputedStyle(loader).display==='none';
            invoice.addEventListener('hmis:reference-updated',event=>{
                const kept=!event.detail?.unavailable&&invoice.value===selected&&amount.value===entered&&!!invoice.selectedOptions[0]?.dataset.remainingMinor;
                setTimeout(()=>finish(idle&&busy&&kept&&!wrapper.hasAttribute('aria-busy')&&getComputedStyle(loader).display==='none'),0);
            },{once:true});
            search.value='nonexistent-billing-reference-xyz';
            document.querySelector('[data-pay-refresh]').click();
            busy=wrapper.getAttribute('aria-busy')==='true'&&!!loader&&getComputedStyle(loader).display==='flex';
            setTimeout(()=>finish(false),5000);
        ""","args":[]})))
        navigate("/modules/invoices/create")
        check("Invoice: clear subtotal and valid line estimate",bool(execute("""
            const service=document.querySelector('[data-service]'),qty=document.querySelector('[data-quantity]'),preview=document.querySelector('#invoice-preview'),subtotal=document.querySelector('[data-invoice-subtotal]');
            if(!service||!qty||!preview||!subtotal||service.options.length<2)return false;
            service.selectedIndex=1;qty.value='2';qty.dispatchEvent(new Event('input',{bubbles:true}));
            const expected=(Number(service.selectedOptions[0].dataset.price)*2/100).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})+' AFN';
            return preview.textContent===expected&&subtotal.textContent===expected&&document.querySelector('[data-line-total]').textContent===expected;
        """)))
        navigate("/printing/sample/invoice?p_paper=roll58")
        check("58 mm thermal invoice: stacked item lines fit narrow paper",bool(execute("""
            const paper=document.querySelector('.print-sheet'),lines=document.querySelector('.thermal-item-list');
            return !!paper&&!!lines&&paper.classList.contains('paper-roll58')&&paper.classList.contains('tone-mono')&&
                lines.querySelectorAll('li').length===2&&paper.scrollWidth<=paper.clientWidth+2&&
                !!document.querySelector('.print-presets a[aria-current="page"]');
        """)))
        navigate("/printing/sample/receipt?p_paper=roll80")
        check("80 mm thermal receipt: readable total fits paper",bool(execute("""
            const paper=document.querySelector('.print-sheet'),total=document.querySelector('.print-total-emphasis');
            return !!paper&&!!total&&paper.classList.contains('paper-roll80')&&paper.scrollWidth<=paper.clientWidth+2&&total.textContent.includes('200.00 AFN');
        """)))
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
        check("Print paper options hide irrelevant controls and reject unusable custom dimensions",bool(execute("""
            const paper=document.querySelector('#p-paper'),width=document.querySelector('#p-width-mm'),height=document.querySelector('#p-height-mm'),margin=document.querySelector('#p-margin');
            const change=(el,v)=>{el.value=v;el.dispatchEvent(new Event('change',{bubbles:true}));};
            if(!paper||!width||!height||!margin)return false;
            const original=paper.value,originalWidth=width.value,originalHeight=height.value,originalMargin=margin.value;
            const hidden=width.disabled&&width.closest('div').hidden&&height.disabled;
            change(paper,'custom');change(width,'70');change(margin,'20');
            const invalid=!width.disabled&&!width.validity.valid;
            change(width,'170');change(height,'240');
            const valid=width.validity.valid&&height.validity.valid;
            change(paper,original);change(width,originalWidth);change(height,originalHeight);change(margin,originalMargin);
            return hidden&&invalid&&valid&&width.disabled;
        """)))
        navigate("/printing/document/invoice/1?p_signatures=no")
        check("Print hides blank signature lines without omitting recorded staff identity",bool(execute("""
            return [...document.querySelectorAll('.print-signatures strong')].some(s=>s.textContent.trim())&&!document.querySelector('.print-signature-line');
        """)))
        navigate("/modules/patients")
        try:
            post("/goog/cdp/execute",{"cmd":"Emulation.setEmulatedMedia","params":{"media":"print"}})
            check("Native register printing releases scroll limits and omits action column",bool(execute("""
                const table=document.querySelector('.records-panel .table-scroll'),action=document.querySelector('.register-action-column');
                return !!table&&!!action&&getComputedStyle(table).maxHeight==='none'&&getComputedStyle(table).overflowY==='visible'&&getComputedStyle(action).display==='none'&&
                    getComputedStyle(table.querySelector('thead')).display==='table-header-group';
            """)))
        finally:
            post("/goog/cdp/execute",{"cmd":"Emulation.setEmulatedMedia","params":{"media":""}})
        # Real Chromium PDF of an isolated long synthetic sample, never patient data.
        navigate("/printing/sample/report?p_paper=a4")
        if execute("""
            const body=document.querySelector('.print-sheet tbody');if(!body)return false;
            for(let i=0;i<90;i++){const tr=document.createElement('tr');for(const text of ['Synthetic continuation '+i,'999.00']){const td=document.createElement('td');td.textContent=text;tr.append(td);}body.append(tr);}return true;
        """):
            result=post("/goog/cdp/execute",{"cmd":"Page.printToPDF","params":{"preferCSSPageSize":True,"printBackground":True,"displayHeaderFooter":False}})
            pdf=base64.b64decode(result["data"],validate=True)
            import re
            check("Chromium generates a multi-page PDF for a long synthetic report",pdf.startswith(b"%PDF-") and len(re.findall(rb"/Type\s*/Page\b",pdf))>=2)
            if shutil.which("pdftotext"):
                extracted=subprocess.run(["pdftotext","-","-"],input=pdf,check=True,capture_output=True).stdout.decode("utf-8",errors="replace")
                check("Long PDF includes final synthetic row and excludes preview controls","Synthetic continuation 89" in extracted and "Apply preview" not in extracted)
            else:
                print("SKIP PDF text extraction: pdftotext not available.")
        else:
            check("Long synthetic report table available for PDF verification",False)
        viewport(390, 844)
        navigate("/printing/sample/report?p_paper=a3&p_orientation=landscape")
        check("Wide paper fit preview stays inside mobile viewport",bool(execute("""
            const stage=document.querySelector('.print-paper-scroll'),paper=document.querySelector('.print-sheet');
            return !!stage&&!!paper&&paper.getBoundingClientRect().width<=stage.clientWidth+2&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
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
        check("HMIS AI opens within a narrow mobile viewport",bool(execute("""
            const launch=document.querySelector('[data-assistant-launch]'),dialog=document.querySelector('[data-assistant-dialog]');
            if(!launch||!dialog)return false;
            launch.click();const r=dialog.getBoundingClientRect();
            const fits=dialog.open&&r.left>=0&&r.right<=innerWidth+2&&r.bottom<=innerHeight+2&&document.documentElement.scrollWidth<=innerWidth+2;
            dialog.querySelector('[data-assistant-close]').click();return fits;
        """)))
        check("Mobile dashboard header fits and wraps quick actions",bool(execute("""
            const toolbar=document.querySelector('.command-priority-toolbar'),hero=document.querySelector('.crux-summary');
            return !!toolbar&&!!hero&&getComputedStyle(toolbar).flexWrap==='wrap'&&
                hero.getBoundingClientRect().right<=innerWidth+2&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/modules/patients/1/health")
        check("Mobile chart: readable identity and recorded values without decorative panels",bool(execute("""
            const identity=document.querySelector('#patient-identity'), latest=document.querySelector('#latest-observations'), records=document.querySelector('#recorded-measurements');
            return !!identity&&!!latest&&!!records&&getComputedStyle(identity).position==='static'&&identity.getBoundingClientRect().top<latest.getBoundingClientRect().top&&latest.getBoundingClientRect().top<records.getBoundingClientRect().top&&document.documentElement.scrollWidth<=innerWidth+2;
        """)))
        navigate("/modules/patients?view=cards")
        check("Browser mobile: patient cards stay within the viewport", bool(execute("""
            return !!document.querySelector('.module-record-card') &&
                document.documentElement.scrollWidth<=innerWidth+2;
        """)))

        # Verify the same register template at narrow phone/tablet widths and RTL.
        # Wide cells are intentionally scrollable within the table, not the page.
        for width in [320,768,1024]:
            viewport(width,844)
            for path in ["/modules/patients","/modules/appointments","/modules/encounters"]:
                navigate(path)
                check("Register viewport "+str(width)+" "+path,bool(execute("""
                    const main=document.querySelector('.main'),form=document.querySelector('.compact-register-toolbar .search-form');
                    if(!main||!form)return false;
                    const bounds=form.getBoundingClientRect();
                    const fields=[...form.querySelectorAll('input:not([type=hidden]),select,button,summary')].filter(el=>el.getClientRects().length&&el.clientWidth>0);
                    const region=document.querySelector('.records-table-region'),box=region?.getBoundingClientRect();
                    return document.documentElement.scrollWidth<=innerWidth+2&&(!box||box.left>=-2&&box.right<=innerWidth+2)&&fields.every(el=>{const r=el.getBoundingClientRect();return r.left>=bounds.left-2&&r.right<=bounds.right+2;});
                """)))
        viewport(390,844)
        navigate("/modules/patients")
        check("Mobile RTL register preserves readable controls and local scrolling",bool(execute("""
            document.documentElement.dir='rtl';
            return document.documentElement.scrollWidth<=innerWidth+2&&!!document.querySelector('.register-search-main input[type=search]');
        """)))

        # Opt-in capture ONLY from this isolated synthetic fixture browser.
        # Never capture the real installation or user-provided patient data.
        capture_dir=os.environ.get("HMIS_SYNTHETIC_SCREENSHOTS")
        if capture_dir:
            target=Path(capture_dir)
            target.mkdir(parents=True,exist_ok=True)
            for width,height,path,name in [
                (1440,1000,"/dashboard","01-dashboard"),
                (1440,1000,"/modules/patients","02-patient-register"),
                (1440,1000,"/modules/patients/1/health","03-patient-chart"),
                (1440,1000,"/modules/invoices","04-billing"),
                (1440,1000,"/modules/payments/create?invoice_id=1","05-cashier"),
                (1440,1000,"/printing/sample/invoice?p_paper=a4","06-a4-invoice"),
                (1000,1200,"/printing/sample/receipt?p_paper=roll80","07-thermal-receipt"),
                (390,844,"/dashboard","08-mobile-dashboard"),
            ]:
                viewport(width,height)
                navigate(path)
                png=request("GET",f"/session/{session}/screenshot")
                (target/(name+".png")).write_bytes(base64.b64decode(png,validate=True))
            check("Synthetic rendered UI review screenshots captured",len(list(target.glob("*.png")))==8)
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
