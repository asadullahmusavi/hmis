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
    // All primary dashboard sections are native disclosures. Extra detail
    // (work queues and agenda timeline) remains collapsed by default.
    const collapseAll=document.querySelector('[data-dashboard-collapse-all]');
    if(collapseAll){
        const panels=[...document.querySelectorAll('#daily-operations .dashboard-collapse')];
        if(panels.length){
            const label=collapseAll.querySelector('[data-collapse-label]');
            const sync=()=>{
                const anyOpen=panels.some(panel=>panel.open);
                collapseAll.setAttribute('aria-expanded',String(anyOpen));
                label.textContent=anyOpen?collapseAll.dataset.collapse:collapseAll.dataset.expand;
            };
            collapseAll.setAttribute('aria-controls',panels.map(panel=>panel.id).join(' '));
            collapseAll.addEventListener('click',()=>{
                const open=!panels.some(panel=>panel.open);
                panels.forEach(panel=>{panel.open=open;});sync();
            });
            panels.forEach(panel=>panel.addEventListener('toggle',sync));
            collapseAll.hidden=false;sync();
        }
    }
    // Progressive age/DOB selector. Inactive inputs are disabled so hidden
    // values cannot block native validation or overwrite the selected mode.
    document.querySelectorAll('[data-patient-birth]').forEach(group=>{
        const modes=[...group.querySelectorAll('input[name="_birth_mode"]')];
        const panels=[...group.querySelectorAll('[data-birth-panel]')];
        const sync=()=>{
            const mode=modes.find(input=>input.checked)?.value||'age';
            panels.forEach(panel=>{
                const active=panel.dataset.birthPanel===mode;
                panel.hidden=!active;
                panel.querySelectorAll('input,select').forEach(field=>{field.disabled=!active;});
            });
        };
        modes.forEach(input=>input.addEventListener('change',sync));
        group.closest('form')?.addEventListener('reset',()=>requestAnimationFrame(sync));
        window.addEventListener('pageshow',sync);
        sync();
    });
    // Appointment end-time preview uses civil Kabul clock values. Interpret
    // the entered local date/time as a neutral clock for arithmetic, rather
    // than the browser's potentially different time zone. The server remains
    // authoritative for availability, validation and the persisted end time.
    const schedule=document.querySelector('[data-appointment-time-preview]');
    if(schedule){
        const form=schedule.closest('form');
        const start=form?.querySelector('#field-starts_at');
        const duration=form?.querySelector('#field-duration_minutes');
        const output=schedule.querySelector('[data-appointment-end]');
        if(start&&duration&&output){
            const refresh=()=>{
                const minutes=duration.valueAsNumber;
                const time=new Date(start.value+'Z');
                let value='—';
                if(start.value&&start.validity.valid&&duration.validity.valid&&Number.isInteger(minutes)&&minutes>=5&&minutes<=240&&!Number.isNaN(time.getTime())){
                    const end=new Date(time.getTime()+minutes*60000);
                    value=end.toISOString().slice(0,16).replace('T',' · ');
                }
                if(output.textContent!==value)output.textContent=value;
            };
            schedule.hidden=false;
            start.addEventListener('input',refresh);duration.addEventListener('input',refresh);
            start.addEventListener('change',refresh);duration.addEventListener('change',refresh);
            form.addEventListener('reset',()=>requestAnimationFrame(refresh));
            window.addEventListener('pageshow',refresh);
            refresh();
        }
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
