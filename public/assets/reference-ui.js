'use strict';
// Display-only HCI enhancements. No clinical state, storage, or network access.
(() => {
    const root=document.documentElement;
    const header=document.querySelector('.reference-header');
    const nav=document.querySelector('[data-primary-navigation]');
    const measureHeader=()=>{
        if(!header)return;
        const height=getComputedStyle(header).position==='sticky'?Math.ceil(header.getBoundingClientRect().height):0;
        root.style.setProperty('--reference-header-height',height+'px');
    };
    measureHeader();
    if(header&&'ResizeObserver' in window)new ResizeObserver(measureHeader).observe(header);
    window.addEventListener('resize',measureHeader);
    window.addEventListener('pageshow',measureHeader);
    // Reveal the active pill horizontally, never jump the document.
    if(nav){
        const current=nav.querySelector('[aria-current="page"]');
        if(current){
            const region=nav.getBoundingClientRect(), item=current.getBoundingClientRect();
            if(item.left<region.left)nav.scrollLeft+=item.left-region.left-6;
            else if(item.right>region.right)nav.scrollLeft+=item.right-region.right+6;
        }
    }
    // Native horizontal scroll; tell users only when columns actually overflow.
    document.querySelectorAll('.main .table-scroll,.main .hr-table').forEach((region,index)=>{
        const table=region.querySelector('table'); if(!table)return;
        let hint=region.previousElementSibling;
        if(!hint?.classList.contains('table-hint')){
            hint=document.createElement('p');hint.className='reference-scroll-hint no-print';
            hint.textContent=document.body.dataset.scrollColumns||'Scroll horizontally to see all columns';
            region.before(hint);
        }
        hint.dataset.referenceManaged='';
        if(!hint.id){let id='reference-scroll-hint-'+(index+1);while(document.getElementById(id))id+='x';hint.id=id;}
        const update=()=>{
            const overflowing=region.clientWidth>0&&region.scrollWidth>region.clientWidth+2;
            hint.hidden=!overflowing;
            const ids=(region.getAttribute('aria-describedby')||'').split(/\s+/).filter(id=>id&&id!==hint.id);
            if(overflowing)ids.push(hint.id);
            if(ids.length)region.setAttribute('aria-describedby',ids.join(' '));else region.removeAttribute('aria-describedby');
        };
        if('ResizeObserver' in window){const observer=new ResizeObserver(update);observer.observe(region);observer.observe(table);}
        else window.addEventListener('resize',update);
        update();
    });
    document.querySelectorAll('[data-anatomy-panel]').forEach(panel=>{
        const viewport=panel.querySelector('[data-anatomy-viewport]');
        const tools=panel.querySelector('[data-anatomy-tools]');
        const image=viewport?.querySelector('img');
        if(!viewport||!tools||!image)return;
        let zoom=1;
        const level=tools.querySelector('[data-zoom-level]');
        const buttons=[...tools.querySelectorAll('[data-anatomy-zoom]')];
        const update=(center=false)=>{
            image.style.width=(zoom*100)+'%';image.style.maxWidth='none';
            if(center){viewport.scrollLeft=Math.max(0,(viewport.scrollWidth-viewport.clientWidth)/2);viewport.scrollTop=Math.max(0,(viewport.scrollHeight-viewport.clientHeight)/2);}
            if(level)level.textContent=Math.round(zoom*100)+'%';
            buttons.forEach(b=>{
                const disabled=b.dataset.anatomyZoom==='in'?zoom>=1.8:zoom<=1;
                b.disabled=disabled;
                // Focus must not disappear when the focused button reaches a limit.
                if(disabled&&document.activeElement===b)buttons.find(other=>other!==b&&!other.disabled)?.focus({preventScroll:true});
            });
        };
        buttons.forEach(b=>b.addEventListener('click',()=>{zoom=Math.min(1.8,Math.max(1,Math.round((zoom+(b.dataset.anatomyZoom==='in'?.2:-.2))*10)/10));update(true);}));
        tools.hidden=false;update();
    });
})();
