'use strict';
// Tab-scoped display state only: no patient data, search text, URLs or credentials.
(() => {
    const nav = document.getElementById('module-navigation');
    if (!nav) return;
    const search = document.getElementById('module-finder');
    const groups = [...nav.querySelectorAll('details[data-nav-group]')];
    const mobile = window.matchMedia('(max-width: 760px)');
    const key = 'sehat-sidebar-display-v1';
    let filtering = false, signingOut = false, memory = {};
    const read = () => {
        try {
            const raw = sessionStorage.getItem(key);
            if (raw) {
                const parsed = JSON.parse(raw);
                if (parsed && typeof parsed === 'object' && !Array.isArray(parsed)) memory = parsed;
            }
        } catch (_) {}
        return memory;
    };
    const mode = () => mobile.matches ? 'mobile' : 'desktop';
    const save = () => {
        if (filtering || signingOut || nav.clientHeight <= 0 || !document.body.classList.contains('sidebar-open')) return;
        const state = read();
        state[mode()] = {scroll: Math.max(0, nav.scrollTop),
            open: groups.filter(group => group.open).map(group => group.dataset.navGroup)};
        memory = state;
        try { sessionStorage.setItem(key, JSON.stringify(state)); } catch (_) {}
    };
    // Reveal the active item by moving only the sidebar, never the document.
    const revealCurrent = () => {
        const current = nav.querySelector('.nav-item[aria-current="page"]');
        if (!current || current.hidden || nav.clientHeight <= 0) return;
        const group = current.closest('details[data-nav-group]');
        if (group) group.open = true;
        const viewport = nav.getBoundingClientRect(), row = current.getBoundingClientRect();
        const top = viewport.top + 5, bottom = viewport.top + nav.clientHeight - 5;
        if (row.top < top) nav.scrollTop += row.top - top;
        else if (row.bottom > bottom) nav.scrollTop += row.bottom - bottom;
    };
    const restore = () => {
        if (filtering || nav.clientHeight <= 0 || !document.body.classList.contains('sidebar-open')) return;
        const stored = read()[mode()];
        if (stored && Array.isArray(stored.open)) {
            const opened = new Set(stored.open.filter(value => typeof value === 'string'));
            groups.forEach(group => { group.open = opened.has(group.dataset.navGroup); });
        }
        const currentGroup = nav.querySelector('.nav-item[aria-current="page"]')?.closest('details[data-nav-group]');
        if (currentGroup) currentGroup.open = true;
        if (stored && Number.isFinite(stored.scroll)) {
            nav.scrollTop = Math.min(Math.max(0, stored.scroll), Math.max(0, nav.scrollHeight - nav.clientHeight));
        }
        if (!stored || !Number.isFinite(stored.scroll)) revealCurrent();
    };
    restore();
    nav.addEventListener('scroll', save, {passive: true});
    groups.forEach(group => group.addEventListener('toggle', save));
    nav.addEventListener('click', event => {
        if (event.target instanceof Element && event.target.closest('a.nav-item[href]')) save();
    }, true);
    document.querySelector('[data-drawer-close]')?.addEventListener('click', save, true);
    document.querySelector('[data-sidebar-close]')?.addEventListener('click', save, true);
    document.addEventListener('keydown', event => { if(event.key==='Escape') save(); }, true);
    window.addEventListener('pagehide', save);
    window.addEventListener('pageshow', event => { if (event.persisted) restore(); });
    search?.addEventListener('input', () => {
        if (search.value.trim() && !filtering) { save(); filtering = true; }
    }, true);
    search?.addEventListener('input', () => {
        if (!search.value.trim() && filtering) { filtering = false; restore(); }
    });
    mobile.addEventListener('change', restore);
    const focus = document.querySelector('[data-workspace-focus]');
    focus?.addEventListener('click', save, true);
    focus?.addEventListener('click', () => {
        if (document.body.dataset.workspaceFocus !== 'true') restore();
    });
    document.querySelector('[data-sidebar-toggle]')?.addEventListener('click', () => {
        if (document.body.classList.contains('sidebar-open') && !filtering) restore();
    });
    document.querySelectorAll('form[action="/logout"]').forEach(form => form.addEventListener('submit', event => {
        // A canceled sign-out must not wipe the current navigation state.
        queueMicrotask(() => {
            if (event.defaultPrevented) return;
            signingOut = true; memory = {};
            try { sessionStorage.removeItem(key); } catch (_) {}
        });
    }));
})();
