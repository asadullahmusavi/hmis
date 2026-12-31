'use strict';
// Allowlisted local accessibility preferences only. Old theme preferences
// are deliberately not read. Never store credentials, patients, or URLs.
(() => {
 const densityKey='sehat-display-density',optionsKey='sehat-display-options-v1';
 const allowed={density:['comfortable','compact'],text:['standard','large'],scroll:['contained','page']};
 const defaults={density:'comfortable',text:'standard',scroll:'contained'};
 const clean=(k,v)=>allowed[k]?.includes(v)?v:defaults[k];
 const read=()=>{const state={...defaults};try{state.density=clean('density',localStorage.getItem(densityKey));const stored=JSON.parse(localStorage.getItem(optionsKey)||'{}');state.text=clean('text',stored?.text);state.scroll=clean('scroll',stored?.scroll);}catch(_){}return state;};
 let state=read();
 const apply=()=>{const root=document.documentElement;root.dataset.workspaceDensity=state.density;root.dataset.displayText=state.text;root.dataset.displayScroll=state.scroll;if(document.body)document.body.dataset.workspaceDensity=state.density;document.dispatchEvent(new CustomEvent('sehat:displaychange'));};
 const save=()=>{try{localStorage.setItem(densityKey,state.density);localStorage.setItem(optionsKey,JSON.stringify({text:state.text,scroll:state.scroll}));return true;}catch(_){return false;}};
 const set=(key,value)=>{if(!Object.hasOwn(allowed,key)||!allowed[key].includes(value))return false;state={...state,[key]:value};apply();return save();};
 const reset=()=>{state={...defaults};apply();return save();};
 window.SehatDisplay=Object.freeze({get:key=>state[key],set,reset});
 apply();
 document.addEventListener('DOMContentLoaded',()=>{
  apply();
  const panel=document.querySelector('[data-display-settings]');if(!panel)return;
  const controls=[...panel.querySelectorAll('[data-display-key]')],status=panel.querySelector('[data-display-status]');
  const sync=()=>controls.forEach(c=>{c.value=state[c.dataset.displayKey];});
  document.addEventListener('sehat:displaychange',sync);
  const announce=(saved,restored=false)=>{if(status)status.textContent=saved?(restored?panel.dataset.reset:panel.dataset.saved):panel.dataset.unavailable;};
  controls.forEach(c=>c.addEventListener('change',()=>announce(set(c.dataset.displayKey,c.value))));
  panel.querySelector('[data-display-reset]')?.addEventListener('click',()=>announce(reset(),true));sync();panel.hidden=false;
 });
 const restore=()=>{state=read();apply();};
 window.addEventListener('storage',event=>{if(event.key===null||[densityKey,optionsKey].includes(event.key))restore();});
 window.addEventListener('pageshow',event=>{if(event.persisted)restore();});
})();
