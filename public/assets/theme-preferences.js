'use strict';
// A closed set of browser-local appearance preferences. Never stores record,
// identity, credential, URL or clinical state. Load before paint.
(() => {
    const themeKey='sehat-workspace-theme-v1', densityKey='sehat-display-density', extraKey='sehat-appearance-elements-v1';
    const allowed=Object.freeze({
        theme:['reference','cmyk','mediflex'],panel:['outlined','elevated','tinted'],
        corners:['soft','sharp','rounded'],buttons:['filled','soft'],
        density:['comfortable','compact'],text:['standard','large'],contrast:['standard','high'],
        table:['striped','plain'],scroll:['contained','page']
    });
    const defaults=Object.fromEntries(Object.entries(allowed).map(([key,values])=>[key,values[0]]));
    const clean=(key,value)=>allowed[key]?.includes(value)?value:defaults[key];
    const read=()=>{
        const result={...defaults};
        try {
            result.theme=clean('theme',localStorage.getItem(themeKey));
            result.density=clean('density',localStorage.getItem(densityKey));
            const stored=JSON.parse(localStorage.getItem(extraKey)||'{}');
            for(const key of Object.keys(allowed))if(key!=='theme'&&key!=='density')result[key]=clean(key,stored?.[key]);
        } catch (_) { /* private or invalid storage; defaults stay usable */ }
        return result;
    };
    let state=read();
    const root=document.documentElement;
    const apply=()=>{
        root.dataset.theme=state.theme;
        root.dataset.workspaceDensity=state.density;
        for(const key of ['panel','corners','buttons','text','contrast','table','scroll'])
            root.dataset['appearance'+key[0].toUpperCase()+key.slice(1)]=state[key];
        if(document.body)document.body.dataset.workspaceDensity=state.density;
        document.dispatchEvent(new CustomEvent('sehat:appearancechange'));
    };
    const save=()=>{
        try {
            localStorage.setItem(themeKey,state.theme);
            localStorage.setItem(densityKey,state.density);
            const extra=Object.fromEntries(Object.keys(allowed).filter(key=>key!=='theme'&&key!=='density').map(key=>[key,state[key]]));
            localStorage.setItem(extraKey,JSON.stringify(extra));
            return true;
        } catch (_) {return false;}
    };
    const set=(key,value)=>{
        if(!Object.hasOwn(allowed,key)||!allowed[key].includes(value))return false;
        state={...state,[key]:value};apply();return save();
    };
    const reset=()=>{state={...defaults};apply();return save();};
    window.SehatAppearance=Object.freeze({get:key=>state[key],set,reset});
    apply();
    document.addEventListener('DOMContentLoaded',()=>{
        apply();
        const settings=document.querySelector('[data-appearance-settings]');
        if(!settings)return;
        const radios=[...settings.querySelectorAll('input[name="workspace-theme"]')];
        const controls=[...settings.querySelectorAll('[data-appearance-key]')];
        const status=settings.querySelector('[data-theme-status]');
        const sync=()=>{
            radios.forEach(r=>r.checked=r.value===state.theme);
            controls.forEach(c=>{c.value=state[c.dataset.appearanceKey];});
        };
        const announce=(saved,restored=false)=>{if(status)status.textContent=saved?(restored?settings.dataset.reset:settings.dataset.saved):settings.dataset.unavailable;};
        document.addEventListener('sehat:appearancechange',sync);
        radios.forEach(r=>r.addEventListener('change',()=>{if(r.checked)announce(set('theme',r.value));}));
        controls.forEach(c=>c.addEventListener('change',()=>announce(set(c.dataset.appearanceKey,c.value))));
        settings.querySelector('[data-appearance-reset]')?.addEventListener('click',()=>announce(reset(),true));
        sync();settings.hidden=false;
    });
    const restore=()=>{state=read();apply();};
    window.addEventListener('storage',event=>{if(event.key===null||[themeKey,densityKey,extraKey].includes(event.key))restore();});
    window.addEventListener('pageshow',event=>{if(event.persisted)restore();});
})();
