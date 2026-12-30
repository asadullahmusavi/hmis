'use strict';
// Log the authenticated request first; never silently claim a completed print.
(() => {
    const form=document.querySelector('[data-print-request]');
    if(!form)return;
    const button=form.querySelector('button[type=submit]');
    const status=document.querySelector('[data-print-status]');
    form.addEventListener('submit',async event=>{
        event.preventDefault();
        if(button.disabled)return;
        button.disabled=true;
        status.textContent='Recording the print request…';
        try{
            const response=await fetch(form.action,{
                method:'POST',credentials:'same-origin',headers:{'Accept':'application/json'},
                body:new URLSearchParams(new FormData(form)),redirect:'error'
            });
            if(!response.ok)throw new Error('Request denied');
            const result=await response.json();
            if(result.ok!==true)throw new Error('Print not recorded');
            status.textContent=result.message;
            window.print();
        }catch(error){
            status.textContent='The print request could not be recorded. Reopen the source preview and try again.';
        }finally{button.disabled=false;}
    });
})();
