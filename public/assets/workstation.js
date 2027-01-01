'use strict';
// Presentation only. No patient data, credentials, role data or navigation
// history is written to storage. The server remains the authority on access.
(() => {
    const body = document.body;
    const focus = document.querySelector('[data-workspace-focus]');
    const desktop = window.matchMedia('(min-width: 761px)');
    if (focus) {
        focus.hidden = false;
        const change = active => {
            body.dataset.workspaceFocus = String(active && desktop.matches);
            focus.setAttribute('aria-pressed', body.dataset.workspaceFocus);
        };
        focus.addEventListener('click', () => change(body.dataset.workspaceFocus !== 'true'));
        desktop.addEventListener('change', () => change(false));
    }

    const dialog = document.querySelector('[data-workspace-command]');
    const launch = document.querySelector('[data-workspace-launch]');
    if (dialog && launch && typeof dialog.showModal === 'function') {
        const query = dialog.querySelector('[data-workspace-query]');
        const modules = dialog.querySelector('[data-command-modules]');
        const results = dialog.querySelector('[data-workspace-result-list]');
        const count = dialog.querySelector('[data-workspace-count]');
        const empty = dialog.querySelector('[data-command-empty]');
        // Copy only the existing authorized sidebar destinations. No record
        // content or global patient-search text enters the command index.
        const seen = new Set([...dialog.querySelectorAll('[data-command-link]')].map(a => a.getAttribute('href')));
        document.querySelectorAll('#module-navigation a.nav-item[href]').forEach(source => {
            const href = source.getAttribute('href');
            if (!href || !href.startsWith('/') || href.startsWith('//') || seen.has(href)) return;
            seen.add(href);
            const link = document.createElement('a');
            link.className = 'workspace-command-link';
            link.setAttribute('href', href);
            link.dataset.commandLink = '';
            link.dataset.commandKeywords = source.dataset.searchLabel || '';
            const graphic = source.querySelector('svg');
            if (graphic) link.append(graphic.cloneNode(true));
            const label = document.createElement('span');
            label.textContent = source.querySelector('span')?.textContent.trim() || source.textContent.trim();
            link.append(label);
            if (source.getAttribute('aria-current') === 'page') link.setAttribute('aria-current', 'page');
            modules.append(link);
        });
        const links = [...results.querySelectorAll('[data-command-link]')];
        const groups = [...results.querySelectorAll('[data-command-group]')];
        const normalize = value => value.normalize('NFKC').toLocaleLowerCase().trim();
        const visible = () => links.filter(link => !link.hidden);
        const search = () => {
            const terms = normalize(query.value).split(/\s+/).filter(Boolean);
            links.forEach(link => {
                const haystack = normalize(link.textContent + ' ' + (link.dataset.commandKeywords || '') + ' ' + link.getAttribute('href'));
                link.hidden = !terms.every(term => haystack.includes(term));
            });
            groups.forEach(group => { group.hidden = !group.querySelector('[data-command-link]:not([hidden])'); });
            count.textContent = dialog.dataset.resultsLabel + ': ' + visible().length;
            empty.hidden = visible().length !== 0;
        };
        const densityButtons = [...dialog.querySelectorAll('[data-workspace-density]')];
        const updateDensity = () => {
            const safe = window.SehatDisplay?.get('density') === 'compact' ? 'compact' : 'comfortable';
            body.dataset.workspaceDensity = safe;
            densityButtons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.workspaceDensity === safe)));
        };
        document.addEventListener('sehat:displaychange',updateDensity);
        updateDensity();
        densityButtons.forEach(button => button.addEventListener('click', () => {
            window.SehatDisplay?.set('density',button.dataset.workspaceDensity);
            updateDensity();
        }));
        let returnFocus = null;
        const open = () => {
            if (dialog.open || document.querySelector('dialog[open]') || body.classList.contains('sidebar-open')) return;
            returnFocus = document.activeElement;
            query.value = '';
            search();
            dialog.showModal();
            query.focus();
        };
        launch.hidden = false;
        launch.addEventListener('click', open);
        dialog.querySelector('[data-workspace-close]').addEventListener('click', () => dialog.close());
        dialog.addEventListener('close', () => {
            query.value = '';
            if (returnFocus instanceof HTMLElement && returnFocus.isConnected && returnFocus.getClientRects().length) returnFocus.focus();
            else launch.focus();
        });
        query.addEventListener('input', search);
        dialog.addEventListener('keydown', event => {
            if (event.isComposing || event.altKey || event.metaKey || event.ctrlKey) return;
            const items = visible();
            const current = items.indexOf(document.activeElement);
            if (document.activeElement === query && event.key === 'Enter') {
                event.preventDefault(); items[0]?.click();
            } else if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && (current !== -1 || document.activeElement === query)) {
                event.preventDefault();
                if (!items.length) return;
                const next = current === -1 ? (event.key === 'ArrowDown' ? 0 : items.length - 1) : current + (event.key === 'ArrowDown' ? 1 : -1);
                if (next < 0 || next >= items.length) query.focus();
                else items[next].focus();
            }
        });
        document.addEventListener('keydown', event => {
            if ((event.ctrlKey || event.metaKey) && !event.altKey && !event.shiftKey && event.key.toLowerCase() === 'k' && !event.isComposing) {
                if (body.classList.contains('sidebar-open') || (document.querySelector('dialog[open]') && !dialog.open)) return;
                event.preventDefault();
                if (dialog.open) dialog.close(); else open();
            }
        });
    }

    // Expand constrained record tables without altering page size, rows,
    // columns, data filters, or accounting totals.
    document.querySelectorAll('.main .records-panel .table-scroll,.main .finance-tall-table,.main .hr-table').forEach((region, index) => {
        if (region.querySelector('input,select,textarea,[contenteditable]')) return;
        const table = region.querySelector('table');
        if (!table) return;
        const toolbar = document.createElement('div');
        toolbar.className = 'workspace-table-tools no-print';
        toolbar.hidden = true;
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'button compact';
        if (!region.id) {
            let id = 'workspace-table-' + (index + 1);
            while (document.getElementById(id)) id += '-x';
            region.id = id;
        }
        button.setAttribute('aria-controls', region.id);
        toolbar.append(button);
        region.before(toolbar);
        const update = () => {
            const pageMode=document.documentElement.dataset.displayScroll==='page'||window.matchMedia('(max-width:960px),(max-height:520px)').matches;
            const expanded = region.hasAttribute('data-workspace-expanded');
            const constrained = getComputedStyle(region).maxHeight !== 'none' && region.scrollHeight > region.clientHeight + 3;
            toolbar.hidden = pageMode || (!expanded && !constrained);
            button.setAttribute('aria-expanded', String(expanded));
            button.textContent = expanded ? (body.dataset.workspaceCollapse || 'Return to scrolling table') : (body.dataset.workspaceExpand || 'Expand table on this page');
        };
        button.addEventListener('click', () => {
            const before=toolbar.getBoundingClientRect().top;
            region.toggleAttribute('data-workspace-expanded');
            update();
            // Collapsing a long table must not strand the user far below it.
            if(!region.hasAttribute('data-workspace-expanded')&&before<0)
                toolbar.scrollIntoView({block:'nearest'});
        });
        if (typeof ResizeObserver !== 'undefined') {
            const observer = new ResizeObserver(update);
            observer.observe(region); observer.observe(table);
        }
        window.addEventListener('resize', update);
        window.addEventListener('pageshow', update);
        document.addEventListener('sehat:displaychange', update);
        update();
    });
})();
