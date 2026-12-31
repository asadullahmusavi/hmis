'use strict';

/**
 * Progressive enhancement. All navigation, record filtering, and saves work
 * without JavaScript. No patient fields are persisted to browser storage.
 */
(() => {
    // Jumping to an optional dashboard section reveals it, without altering data.
    const revealDetails=hash=>{
        if(!hash||hash.length<2)return;
        const target=document.getElementById(hash.slice(1));
        if(target instanceof HTMLDetailsElement)target.open=true;
    };
    document.querySelectorAll('.workspace-jump-nav a[href^="#"]').forEach(link=>link.addEventListener('click',()=>revealDetails(link.hash)));
    window.addEventListener('hashchange',()=>revealDetails(location.hash));
    revealDetails(location.hash);
    // The schedule is usable without scripting: all permitted groups are
    // initially visible. Tabs only enhance the view, never alter records.
    const tabs = document.querySelector('[data-schedule-tabs]');
    if (tabs) {
        const buttons = [...tabs.querySelectorAll('[data-schedule-select]')];
        const groups = [...document.querySelectorAll('[data-schedule-group]')];
        if (buttons.length > 1 && buttons.length === groups.length) {
            const show = id => {
                buttons.forEach(button => button.setAttribute('aria-pressed', String(button.dataset.scheduleSelect === id)));
                groups.forEach(group => { group.hidden = group.dataset.scheduleGroup !== id; });
            };
            tabs.hidden = false;
            buttons.forEach(button => button.addEventListener('click', () => show(button.dataset.scheduleSelect)));
            show(buttons[0].dataset.scheduleSelect);
        }
    }

    const directory = document.querySelector('[data-module-directory]');
    const search = document.querySelector('[data-directory-search]');

    if (directory && search) {
        search.hidden = false;
        const input = search.querySelector('input');
        const count = search.querySelector('[data-directory-count]');
        const groups = [...directory.querySelectorAll('[data-directory-group]')];
        const items = [...directory.querySelectorAll('[data-directory-item]')];
        const empty = directory.querySelector('[data-directory-empty]');

        const update = () => {
            const query = input.value.trim().toLocaleLowerCase();
            let visible = 0;

            items.forEach(item => {
                const group = item.closest('[data-directory-group]');
                const groupName = group.querySelector('h2')?.textContent || '';
                const haystack = (groupName + ' ' + item.textContent).toLocaleLowerCase();
                item.hidden = Boolean(query) && !haystack.includes(query);
                if (!item.hidden) visible++;
            });

            groups.forEach(group => {
                group.hidden = !group.querySelector('[data-directory-item]:not([hidden])');
            });

            // A concise result count, not a list of hidden patient data.
            count.textContent = visible + ' / ' + items.length;
            empty.hidden = visible !== 0;
        };

        input.addEventListener('input', update);
        update();
    }

    document.querySelectorAll('.record-form').forEach(form => {
        const indicator = form.querySelector('[data-form-progress]');
        if (!indicator) return;

        const bar = indicator.querySelector('[data-form-progress-bar]');
        const label = indicator.querySelector('[data-form-progress-label]');
        let last = '';

        const update = () => {
            const fields = [...form.querySelectorAll('input[required], select[required], textarea[required]')]
                .filter(field => field.type !== 'hidden' && !field.disabled);
            const total = fields.length;
            const filled = fields.filter(field => {
                if (field.type === 'checkbox' || field.type === 'radio') {
                    return field.checked && field.validity.valid;
                }
                return field.value.trim() !== '' && field.validity.valid;
            }).length;

            indicator.hidden = total === 0;
            if (!total) return;
            bar.max = total;
            bar.value = filled;
            const value = filled + ' / ' + total;

            // Avoid duplicate announcements on unrelated keystrokes.
            if (last !== value) {
                label.textContent = value;
                last = value;
            }
        };

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('reset', () => window.requestAnimationFrame(update));

        const lines = form.querySelector('#invoice-lines');
        if (lines && typeof MutationObserver !== 'undefined') {
            // Only monitor invoice line insert/remove operations; changes to
            // the progress text itself must not trigger a feedback loop.
            new MutationObserver(update).observe(lines, {childList:true});
        }

        window.addEventListener('pageshow', update);
        update();
    });
})();
