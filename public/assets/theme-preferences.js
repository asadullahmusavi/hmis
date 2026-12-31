'use strict';
// Only a two-value appearance preference, never credentials, patient data or navigation history.
(() => {
    const key='sehat-workspace-theme-v1';
    const normalize=value=>value==='mediflex'?'mediflex':'reference';
    const read=()=>{try{return normalize(localStorage.getItem(key));}catch(_){return 'reference';}};
    const set=value=>{document.documentElement.dataset.theme=normalize(value);};
    set(read()); // runs before paint; CSP-compatible local script
    document.addEventListener('DOMContentLoaded',()=>{
        const selector=document.querySelector('[data-theme-selector]');
        const choices=[...(selector?.querySelectorAll('input[type="radio"]')||[])];
        const status=selector?.querySelector('[data-theme-status]');
        const sync=()=>choices.forEach(choice=>{choice.checked=choice.value===document.documentElement.dataset.theme;});
        if(selector){selector.hidden=false;sync();}
        choices.forEach(choice=>choice.addEventListener('change',()=>{
            if(!choice.checked)return;
            set(choice.value);
            let saved=true;
            try{localStorage.setItem(key,normalize(choice.value));}catch(_){saved=false;}
            if(status)status.textContent=saved?selector.dataset.saved:selector.dataset.unavailable;
        }));
        window.addEventListener('storage',event=>{if(event.key===key||event.key===null){set(read());sync();}});
        window.addEventListener('pageshow',event=>{if(event.persisted){set(read());sync();}});
    });
})();
