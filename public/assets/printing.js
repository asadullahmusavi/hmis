'use strict';
// The paper, audit token and source document are server-generated. Zoom is
// screen-only; draft layout changes must be applied before an audited request.
(() => {
    const form = document.querySelector('[data-print-request]');
    if (!form) return;
    const button = form.querySelector('button[type=submit]');
    const status = document.querySelector('[data-print-status]');
    const options = document.querySelector('.print-options');
    const readyMessage = status.textContent;
    const fingerprint = () => options ? new URLSearchParams(new FormData(options)).toString() : '';
    const initial = fingerprint();
    let pending = false;
    let dirty = false;
    const updateDraft = () => {
        dirty = fingerprint() !== initial;
        button.disabled = pending || dirty || applying;
        if (!pending) status.textContent = dirty ? 'Layout changed. Apply preview before printing or saving a PDF.' : readyMessage;
        status.classList.toggle('print-draft-warning', dirty);
    };
    let applying = false;
    document.querySelectorAll('[data-print-preset]').forEach(link=>link.addEventListener('click',event=>{
        if(pending||applying){event.preventDefault();return;}
        if(dirty&&!window.confirm('Replace unapplied layout changes with this paper preset?'))event.preventDefault();
    }));
    const applyButton = options?.querySelector('button');
    if (options) {
        options.addEventListener('submit', event => {
            if (event.defaultPrevented) return;
            if (applying || pending) { event.preventDefault();return; }
            applying = true;
            options.setAttribute('aria-busy','true');
            if (applyButton) {
                applyButton.dataset.hmisLoading='';applyButton.setAttribute('aria-busy','true');
                applyButton.setAttribute('aria-disabled','true');
            }
            button.disabled=true;
        });
        options.addEventListener('input', updateDraft);
        options.addEventListener('change', updateDraft);
    }
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (pending || dirty || applying || button.disabled) return;
        pending = true;
        button.disabled = true;
        button.dataset.hmisLoading = '';button.setAttribute('aria-busy','true');
        form.setAttribute('aria-busy','true');
        status.textContent = 'Recording the print request…';
        try {
            const response = await fetch(form.action, {
                method:'POST', credentials:'same-origin', headers:{'Accept':'application/json'},
                body:new URLSearchParams(new FormData(form)), redirect:'error'
            });
            if (!response.ok) throw new Error('Request denied');
            const result = await response.json();
            if (result.ok !== true) throw new Error('Print not recorded');
            status.textContent = result.message;
            delete button.dataset.hmisLoading;button.removeAttribute('aria-busy');form.removeAttribute('aria-busy');
            window.print();
        } catch (error) {
            status.textContent = 'The print request could not be recorded. Reopen the source preview and try again.';
        } finally {
            pending = false;
            delete button.dataset.hmisLoading;button.removeAttribute('aria-busy');form.removeAttribute('aria-busy');
            dirty = fingerprint() !== initial;
            button.disabled = dirty;
            if (dirty) updateDraft();
        }
    });
    const stage = document.querySelector('.print-stage');
    const sheet = stage?.querySelector('.print-sheet');
    const zoom = document.querySelector('[data-print-zoom]');
    const toolbar = document.querySelector('[data-print-zoom-toolbar]');
    if (stage && sheet && zoom && toolbar && CSS.supports('zoom','75%')) {
        toolbar.hidden = false;
        const levels = [25,35,50,60,75,90,100];
        let previous = '';
        const updateZoom = () => {
            // offsetWidth is the unscaled layout width, unlike the visual
            // bounding rectangle. Never change @page or the preview token.
            const styles = getComputedStyle(stage);
            const available = stage.clientWidth - parseFloat(styles.paddingLeft) - parseFloat(styles.paddingRight) - 4;
            const fit = available / Math.max(1,sheet.offsetWidth) * 100;
            const percent = zoom.value === 'fit' ? ([...levels].reverse().find(value => value <= fit) || 25) : Number(zoom.value);
            const next = 'preview-scale-' + (levels.includes(percent) ? percent : 100);
            if (next === previous) return;
            if (previous) sheet.classList.remove(previous);
            sheet.classList.add(next);
            previous = next;
        };
        zoom.addEventListener('change', updateZoom);
        window.addEventListener('resize', updateZoom);
        window.addEventListener('pageshow', updateZoom);
        updateZoom();
    }
    window.addEventListener('pageshow', () => {
        pending=false;applying=false;
        delete button.dataset.hmisLoading;button.removeAttribute('aria-busy');form.removeAttribute('aria-busy');
        options?.removeAttribute('aria-busy');
        if(applyButton){delete applyButton.dataset.hmisLoading;applyButton.removeAttribute('aria-busy');applyButton.removeAttribute('aria-disabled');}
        updateDraft();
    });
})();
