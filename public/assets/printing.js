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
    const paper = options?.querySelector('#p-paper');
    const width = options?.querySelector('#p-width-mm');
    const height = options?.querySelector('#p-height-mm');
    const margin = options?.querySelector('#p-margin');
    const hint = options?.querySelector('[data-paper-hint]');
    const syncPaper = () => {
        if (!paper) return;
        const custom=paper.value==='custom';
        const thermal=paper.value==='roll58'||paper.value==='roll80';
        const field=(control,visible)=>{
            if (!control) return;
            control.disabled=!visible;
            control.closest('div').hidden=!visible;
        };
        field(width,custom);field(height,custom);
        field(options.querySelector('#p-orientation'),!thermal&&!custom);
        for(const id of ['p-margin','p-tone','p-logo_width'])field(options.querySelector('#'+id),!thermal);
        width?.setCustomValidity('');height?.setCustomValidity('');
        if(custom&&width&&height&&margin) {
            if(width.value&&Number(width.value)-2*Number(margin.value)<45)width.setCustomValidity('Choose a larger width or smaller margins (at least 45 mm printable width).');
            if(height.value&&Number(height.value)-2*Number(margin.value)<50)height.setCustomValidity('Choose a larger height or smaller margins (at least 50 mm printable height).');
        }
        if(hint){
            hint.hidden=!thermal&&!custom;
            hint.textContent=thermal?'Thermal paper uses portrait, 5 mm margins, monochrome and an 18 mm logo.':'Custom dimensions define the orientation.';
        }
    };
    syncPaper();
    const fingerprint = () => options ? new URLSearchParams(new FormData(options)).toString() : '';
    const initial = fingerprint();
    let pending = false;
    let dirty = false;
    const updateDraft = () => {
        syncPaper();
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
        const controller=new AbortController();
        const timeout=window.setTimeout(()=>controller.abort(),15000);
        try {
            const response = await fetch(form.action, {
                method:'POST', credentials:'same-origin', headers:{'Accept':'application/json'},
                body:new URLSearchParams(new FormData(form)), redirect:'error', signal:controller.signal
            });
            if (!response.ok) throw new Error('Request denied');
            const result = await response.json();
            if (result.ok !== true) throw new Error('Print not recorded');
            status.textContent = result.message;
            delete button.dataset.hmisLoading;button.removeAttribute('aria-busy');form.removeAttribute('aria-busy');
            window.print();
        } catch (error) {
            status.textContent = error.name==='AbortError'
                ? 'Print confirmation timed out. No print dialog was opened. Reopen the source preview before retrying.'
                : 'The print request could not be confirmed. Reopen the source preview and try again.';
        } finally {
            window.clearTimeout(timeout);
            pending = false;
            delete button.dataset.hmisLoading;button.removeAttribute('aria-busy');form.removeAttribute('aria-busy');
            dirty = fingerprint() !== initial;
            button.disabled = dirty;
            if (dirty) updateDraft();
        }
    });
    const stage = document.querySelector('.print-stage');
    const paperScroll = stage?.querySelector('.print-paper-scroll');
    const sheet = paperScroll?.querySelector('.print-sheet');
    const zoom = document.querySelector('[data-print-zoom]');
    const toolbar = document.querySelector('[data-print-zoom-toolbar]');
    if (stage && paperScroll && sheet && zoom && toolbar && CSS.supports('zoom','75%')) {
        toolbar.hidden = false;
        const levels = [10,15,20,25,30,35,40,45,50,55,60,65,70,75,80,85,90,95,100];
        let previous = '';
        const updateZoom = () => {
            // offsetWidth is the unscaled layout width, unlike the visual
            // bounding rectangle. Never change @page or the preview token.
            const styles = getComputedStyle(paperScroll);
            const available = paperScroll.clientWidth - parseFloat(styles.paddingLeft) - parseFloat(styles.paddingRight) - 4;
            const fit = available / Math.max(1,sheet.offsetWidth) * 100;
            const percent = zoom.value === 'fit' ? ([...levels].reverse().find(value => value <= fit) || 10) : Number(zoom.value);
            const next = 'preview-scale-' + (levels.includes(percent) ? percent : 100);
            if (next !== previous) {
                if (previous) sheet.classList.remove(previous);
                sheet.classList.add(next);
                previous = next;
            }
            const overflow=paperScroll.scrollWidth>paperScroll.clientWidth+2;
            if(overflow){paperScroll.tabIndex=0;paperScroll.setAttribute('role','region');paperScroll.setAttribute('aria-label','Scrollable document preview');}
            else if(document.activeElement!==paperScroll){paperScroll.removeAttribute('tabindex');paperScroll.removeAttribute('role');paperScroll.removeAttribute('aria-label');}
        };
        zoom.addEventListener('change', updateZoom);
        window.addEventListener('resize', updateZoom);
        window.addEventListener('pageshow', updateZoom);
        if('ResizeObserver' in window)new ResizeObserver(updateZoom).observe(paperScroll);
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
