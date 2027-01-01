'use strict';

/*
 * Progressive enhancement shared by every HMIS screen.
 * No record data is transmitted or persisted here. Native validation,
 * authorization, CSRF, request keys, and database checks remain authoritative.
 */
(() => {
    const copy = (key, fallback) => document.body.dataset[key] || fallback;
    // A server-side rejection should be announced and keyboard-reachable.
    const summary = document.querySelector('[data-hci-error-summary]');
    if (summary) summary.focus();

    // Clear local module searches without navigating or submitting records.
    document.querySelectorAll('[data-clear-search]').forEach(button => {
        const input = button.closest('.search-input')?.querySelector('input');
        if (!input) return;
        const sync = () => { button.hidden = input.value.length === 0; };
        const clear = () => {
            input.value = '';
            input.dispatchEvent(new Event('input', {bubbles: true}));
            input.focus();
        };
        button.addEventListener('click', clear);
        input.addEventListener('input', sync);
        input.addEventListener('keydown', event => {
            if (event.key === 'Escape' && input.value) {
                event.preventDefault(); event.stopPropagation(); clear();
            }
        });
        sync();
    });

    // Make overflow regions reachable without adding a tab stop to every
    // small table. Keep explicit labels/roles already supplied by templates.
    const tables = [...document.querySelectorAll('.table-scroll,.hr-table')];
    const generatedTab = new WeakSet();
    const updateTable = region => {
        if (!region.getClientRects().length) return;
        const overflowing = region.scrollWidth > region.clientWidth + 2 ||
            region.scrollHeight > region.clientHeight + 2;
        if (overflowing) {
            if (!region.hasAttribute('role')) region.setAttribute('role', 'region');
            if (!region.hasAttribute('aria-label') && !region.hasAttribute('aria-labelledby')) {
                const section = region.closest('section,article,.panel');
                const heading = section?.querySelector('h1,h2,h3')?.textContent?.trim();
                region.setAttribute('aria-label', heading || copy('hciTable', 'Scrollable table'));
            }
            if (!region.hasAttribute('tabindex')) {
                region.tabIndex = 0;
                generatedTab.add(region);
            }
        } else if (generatedTab.has(region) && document.activeElement !== region) {
            region.removeAttribute('tabindex');
            generatedTab.delete(region);
        }
        region.classList.toggle('hci-overflow', overflowing);
    };
    const updateTables = () => tables.forEach(updateTable);
    if ('ResizeObserver' in window) {
        const observer = new ResizeObserver(updateTables);
        tables.forEach(region => {
            observer.observe(region);
            const table = region.querySelector('table');
            if (table) observer.observe(table);
        });
    }
    window.addEventListener('resize', updateTables);
    updateTables();

    // Add inline feedback only after native validation has failed. Do not
    // override browser validity, intercept invalid submission, or invent
    // server-side field mappings.
    const errors = new WeakMap();
    let errorSequence = 0;
    const validationField = field => field instanceof HTMLInputElement ||
        field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement;
    const describe = (field, invalid) => {
        if (!validationField(field) || !field.willValidate) return;
        const group = field.closest('.field') || field.closest('.checkbox-label');
        if (!group) return;
        let message = errors.get(field);
        if (!invalid) {
            if (!message) return;
            message.remove();
            const ids = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(id => id && id !== message.id);
            if (ids.length) field.setAttribute('aria-describedby', ids.join(' '));
            else field.removeAttribute('aria-describedby');
            field.removeAttribute('aria-invalid');
            errors.delete(field);
            return;
        }
        if (!message) {
            message = document.createElement('span');
            message.className = 'hci-field-error';
            message.dataset.hciFieldError = '';
            do { message.id = 'hci-error-' + (++errorSequence); } while (document.getElementById(message.id));
            // Do not insert inside a checkbox's label or change its name.
            if (group.matches('.checkbox-label')) group.after(message);
            else group.append(message);
            const ids = (field.getAttribute('aria-describedby') || '').split(/\s+/).filter(Boolean);
            field.setAttribute('aria-describedby', [...ids, message.id].join(' '));
            errors.set(field, message);
        }
        field.setAttribute('aria-invalid', 'true');
        message.textContent = field.validationMessage;
    };
    document.addEventListener('invalid', event => describe(event.target, true), true);
    const refreshError = event => {
        const field = event.target;
        if (errors.has(field)) describe(field, !field.validity.valid);
    };
    document.addEventListener('input', refreshError);
    document.addEventListener('change', refreshError);

    // Only editable POST forms are tracked. Use DOM references and initial
    // values in this page's memory, never localStorage/sessionStorage.
    // Ignore hidden request tokens and reference-search query fields.
    const fieldsOf = form => [...form.elements].filter(field =>
        validationField(field) && field.name && !field.disabled &&
        !['hidden','submit','button','reset','image'].includes(field.type));
    const signature = field => {
        if (field.type === 'checkbox' || field.type === 'radio') return field.checked;
        // No password value is copied into the baseline.
        if (field.type === 'password' || (field.autocomplete || '').includes('password')) return field.value.length > 0;
        if (field instanceof HTMLSelectElement && field.multiple)
            return JSON.stringify([...field.selectedOptions].map(option => option.value));
        return field.value;
    };
    const states = new Map();
    let submitting = false;
    const dirty = state => {
        const current = fieldsOf(state.form);
        return current.length !== state.initial.size ||
            current.some(field => !state.initial.has(field) || state.initial.get(field) !== signature(field));
    };
    const warn = event => {
        if (!submitting && [...states.values()].some(dirty)) {
            event.preventDefault(); event.returnValue = '';
        }
    };
    let listening = false;
    const sync = () => {
        let any = false;
        states.forEach(state => {
            const changed = dirty(state);
            state.indicator.hidden = !changed;
            state.form.toggleAttribute('data-hci-dirty', changed);
            any ||= changed;
        });
        if (any !== listening) {
            if (any) window.addEventListener('beforeunload', warn);
            else window.removeEventListener('beforeunload', warn);
            listening = any;
        }
    };
    document.querySelectorAll('form[method="post"]').forEach(form => {
        const path = new URL(form.action, location.href).pathname;
        if (['/login','/logout','/locale','/assistant/report'].includes(path) || !fieldsOf(form).length) return;
        const indicator = document.createElement('p');
        indicator.className = 'hci-unsaved';
        indicator.setAttribute('role','status');
        indicator.textContent = copy('hciUnsaved', 'Unsaved changes');
        indicator.hidden = true;
        const footer = form.querySelector('.form-footer,.finance-form-footer');
        if (footer) footer.before(indicator);
        else form.prepend(indicator);
        states.set(form, {form, indicator, initial: new Map(fieldsOf(form).map(field => [field, signature(field)]))});
        form.addEventListener('input', sync);
        form.addEventListener('change', sync);
        form.addEventListener('reset', () => requestAnimationFrame(sync));
        if ('MutationObserver' in window)
            new MutationObserver(sync).observe(form, {childList:true,subtree:true});
    });

    // One submit pipeline for POST forms and explicit read-only search/filter forms.
    // Downloads and ordinary links are not intercepted or given a permanent spinner.
    // aria-disabled is used instead of disabling the actual submitter:
    // named submit buttons must still be included in the HTTP form payload.
    const pending = new Map();
    const live = document.createElement('div');
    live.className = 'sr-only';
    live.setAttribute('role','status');
    live.setAttribute('aria-live','polite');
    document.body.append(live);
    document.addEventListener('submit', event => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
        const button = event.submitter;
        const method = (button?.getAttribute('formmethod') || form.method).toLowerCase();
        const target = button?.getAttribute('formtarget') || form.target;
        if (target && target !== '_self') return;
        const readOnly = method === 'get' && form.matches('.search-form,.global-search,.mobile-patient-search,.finance-filter-form,.hr-filter,.report-filters');
        if (method !== 'post' && !readOnly) return;
        // Explicit submitter actions and export parameters may initiate a file
        // download, which does not leave this document. Do not lock those.
        if (readOnly && (button?.hasAttribute('formaction') || button?.name === 'export' || form.querySelector('[name="export"]'))) return;
        if (submitting || pending.has(form)) { event.preventDefault(); return; }
        if ([...states.values()].some(state => state.form !== form && dirty(state)) &&
            !window.confirm(copy('hciDiscard', 'Discard unsaved changes in the other form?'))) {
            event.preventDefault(); return;
        }
        submitting = true;
        const status = document.createElement('span');
        status.className = 'hci-submit-status';
        status.setAttribute('aria-hidden', 'true');
        status.textContent = readOnly ? copy('hciLoading', 'Loading…') : copy('hciSaving', 'Submitting…');
        live.textContent = status.textContent;
        pending.set(form, {button,status,disabled:button?.getAttribute('aria-disabled'),busy:button?.getAttribute('aria-busy'),formBusy:form.getAttribute('aria-busy')});
        form.setAttribute('aria-busy','true');
        if (button) {
            button.setAttribute('aria-disabled','true');
            button.setAttribute('aria-busy','true');
            if (button instanceof HTMLButtonElement) button.dataset.hmisLoading = '';
            else button.after(status);
        } else form.append(status);
        // A later listener may cancel the submit (for example, an enhanced
        // workflow). Release only this canceled request, not a real save.
        queueMicrotask(() => { if (event.defaultPrevented && pending.has(form)) resetPending(); });
    });
    const resetPending = () => {
        pending.forEach(({button,status,disabled,busy,formBusy},form) => {
            if (formBusy === null) form.removeAttribute('aria-busy');
            else form.setAttribute('aria-busy',formBusy);
            status.remove();
            if (button) {
                if (disabled === null) button.removeAttribute('aria-disabled');
                else button.setAttribute('aria-disabled',disabled);
                if (busy === null) button.removeAttribute('aria-busy');
                else button.setAttribute('aria-busy',busy);
                delete button.dataset.hmisLoading;
            }
        });
        pending.clear(); live.textContent = ''; submitting = false; sync(); updateTables();
    };
    window.addEventListener('pageshow', resetPending);
    sync();
})();
