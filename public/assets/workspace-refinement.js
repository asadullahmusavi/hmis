'use strict';
// Progressive enhancement: native details and POST buttons work without JS.
(() => {
    const menu = document.querySelector('[data-language-menu]');
    if (!menu) return;
    const summary = menu.querySelector('summary');
    document.addEventListener('pointerdown', event => {
        if (menu.open && !menu.contains(event.target)) menu.open = false;
    });
    document.addEventListener('keydown', event => {
        if (!menu.open) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            menu.open = false;
            summary.focus();
        }
    });
    const launch = document.querySelector('[data-workspace-launch]');
    if (launch) launch.addEventListener('click', () => { menu.open = false; });
})();
