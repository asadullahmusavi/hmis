'use strict';
/* Presentation-only progressive enhancements. No persisted data, no
 * authorization changes, no hiding of selected permissions on submission. */
(() => {
    const sectionNav = document.querySelector('.record-form .form-section-nav');
    if (sectionNav && 'IntersectionObserver' in window) {
        const links = Array.from(sectionNav.querySelectorAll('a[href^="#"]'));
        const pairs = links.map(link => [link,document.getElementById(link.hash.slice(1))]).filter(pair => pair[1]);
        const active = new Set();
        let observer;
        const observe=()=>{
            observer?.disconnect();active.clear();
            const top=Math.max(0,Math.min(window.innerHeight-80,parseFloat(getComputedStyle(document.documentElement).scrollPaddingTop)||0));
            observer = new IntersectionObserver(entries => {
                entries.forEach(entry => entry.isIntersecting ? active.add(entry.target) : active.delete(entry.target));
                const visible = pairs.find(pair => active.has(pair[1]));
                if (!visible) return;
                links.forEach(link => link === visible[0] ? link.setAttribute('aria-current','location') : link.removeAttribute('aria-current'));
            },{rootMargin:'-'+top+'px 0px -35% 0px'});
            pairs.forEach(pair => observer.observe(pair[1]));
        };
        observe();
        window.addEventListener('resize',observe);
        document.addEventListener('sehat:displaychange',observe);
    }
    const tools = document.querySelector('[data-permission-tools]');
    const grid = document.querySelector('[data-permission-grid]');
    if (tools && grid) {
        const input = tools.querySelector('input');
        const labels = Array.from(grid.querySelectorAll('label'));
        const groups = Array.from(grid.querySelectorAll('fieldset'));
        const count = tools.querySelector('[data-permission-count]');
        const render = () => {
            const terms = input.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
            let visible = 0;
            let selected = 0;
            for (const label of labels) {
                const group = label.closest('fieldset');
                const checked = label.querySelector('input[type=checkbox]').checked;
                if (checked) selected++;
                const text = (group.querySelector('legend').textContent + ' ' + label.textContent).toLocaleLowerCase();
                label.hidden = !terms.every(term => text.includes(term));
                if (!label.hidden) visible++;
            }
            groups.forEach(group => group.hidden = !group.querySelector('label:not([hidden])'));
            count.textContent = visible + ' / ' + labels.length + ' shown · ' + selected + ' selected overall';
        };
        tools.hidden = false;
        input.addEventListener('input',render);
        grid.addEventListener('change',render);
        tools.querySelector('[data-clear-permission-search]').addEventListener('click',() => { input.value='';render();input.focus(); });
        render();
    }
})();
