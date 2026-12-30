'use strict';
// Only a display preference for the current page. Never store clinical data.
(() => {
    const button = document.querySelector('[data-care-rail-toggle]');
    if (!button) return;
    const body = document.body;
    const wide = window.matchMedia('(min-width: 1200px)');
    const links = document.querySelectorAll('#module-navigation a.nav-item');
    links.forEach(link => {
        const label = link.querySelector('span')?.textContent.trim();
        if (label) link.title = label;
    });
    const set = compact => {
        const enabled = wide.matches && compact;
        body.dataset.careRail = enabled ? 'compact' : 'expanded';
        button.setAttribute('aria-pressed', String(enabled));
        button.hidden = !wide.matches;
    };
    set(body.classList.contains('care-visual-page'));
    button.addEventListener('click', () => set(body.dataset.careRail !== 'compact'));
    wide.addEventListener('change', () => set(body.classList.contains('care-visual-page')));
})();
