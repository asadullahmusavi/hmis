'use strict';
// UI Crux interaction patterns. Native dialog and genuine request states.
// No clinical data, query text or credentials are persisted here.
(() => {
    const dialog = document.querySelector('[data-crux-display-dialog]');
    const preferences = window.SehatDisplay;
    if (dialog && preferences && typeof dialog.showModal === 'function') {
        const form=dialog.querySelector('[data-crux-display-form]');
        const controls=[...form.querySelectorAll('[data-crux-pref]')];
        const live=document.querySelector('[data-crux-display-status]');
        const triggers=[...document.querySelectorAll('[data-crux-open="display"]')];
        let returnFocus=null;
        const open = trigger => {
            if(dialog.open)return;
            const palette=document.querySelector('[data-workspace-command][open]');
            returnFocus=palette?.contains(trigger)?document.querySelector('[data-workspace-launch]'):trigger;
            if(palette)palette.close();
            // The palette restores its own focus on close. Open this
            // dialog after that lifecycle so only one modal owns focus.
            const show=()=>{
                if(dialog.open||document.querySelector('dialog[open]'))return;
                controls.forEach(control=>{control.value=preferences.get(control.dataset.cruxPref);});
                dialog.showModal();
                controls[0]?.focus({preventScroll:true});
            };
            if(palette)requestAnimationFrame(show);else show();
        };
        triggers.forEach(trigger=>{
            trigger.setAttribute('aria-haspopup','dialog');
            trigger.setAttribute('aria-controls',dialog.id);
            trigger.addEventListener('click',event=>{
                if(event.defaultPrevented||event.button!==0||event.ctrlKey||event.metaKey||event.altKey||event.shiftKey)return;
                event.preventDefault();
                open(trigger);
            });
        });
        dialog.querySelectorAll('[data-crux-cancel]').forEach(button=>button.addEventListener('click',()=>dialog.close('cancel')));
        form.addEventListener('submit',event=>{
            event.preventDefault();
            let saved=true;
            controls.forEach(control=>{if(!preferences.set(control.dataset.cruxPref,control.value))saved=false;});
            dialog.close('apply');
            if(live)live.textContent=saved?dialog.dataset.saved:dialog.dataset.unavailable;
        });
        dialog.addEventListener('close',()=>{
            if(returnFocus?.isConnected&&returnFocus.getClientRects().length)returnFocus.focus({preventScroll:true});
            returnFocus=null;
        });
        window.addEventListener('pageshow',event=>{if(event.persisted&&dialog.open)dialog.close('cancel');});
    }
    // A compact activity strip is shown only by aria-busy on a real
    // reference request. Do not mask an existing selection with a skeleton.
    document.querySelectorAll('.reference-control[data-reference]').forEach(control=>{
        if(control.querySelector('.crux-reference-loader'))return;
        const indicator=document.createElement('span');
        indicator.className='crux-reference-loader';
        indicator.setAttribute('aria-hidden','true');
        for(let i=0;i<3;i++)indicator.append(document.createElement('span'));
        control.append(indicator);
    });
})();
