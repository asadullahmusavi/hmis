'use strict';
// Measure actual sticky regions; keep focused controls and chart anchors visible.
(() => {
    const root=document.documentElement;
    const header=document.querySelector('.hospital-header');
    const patient=document.querySelector('.hospital-patient-banner');
    const measure=()=>{
        const stickyHeight=el=>el&&getComputedStyle(el).position==='sticky'?Math.ceil(el.getBoundingClientRect().height):0;
        const headerHeight=stickyHeight(header);
        root.style.setProperty('--hospital-header-height',headerHeight+'px');
        root.style.setProperty('--hospital-patient-height',stickyHeight(patient)+'px');
    };
    measure();
    if('ResizeObserver' in window){const observer=new ResizeObserver(measure);if(header)observer.observe(header);if(patient)observer.observe(patient);}
    window.addEventListener('resize',measure);window.addEventListener('pageshow',measure);document.addEventListener('sehat:displaychange',measure);
    // Native horizontal scroll; tell users only when columns actually overflow.
    document.querySelectorAll('.main .table-scroll,.main .hr-table,.main .finance-tall-table').forEach((region,index)=>{
        const table=region.querySelector('table'); if(!table)return;
        let hint=region.previousElementSibling;
        if(!hint?.classList.contains('table-hint')){
            hint=document.createElement('p');hint.className='hospital-scroll-hint no-print';
            hint.textContent=document.body.dataset.scrollColumns||'Scroll horizontally to see all columns';
            region.before(hint);
        }
        hint.dataset.hospitalManaged='';
        if(!hint.id){let id='hospital-scroll-hint-'+(index+1);while(document.getElementById(id))id+='x';hint.id=id;}
        const update=()=>{
            const head=table.querySelector('thead');
            const height=head&&getComputedStyle(head.querySelector('th')||head).position==='sticky'
                ?Math.ceil(head.getBoundingClientRect().height)+4:0;
            const offset=height+'px';
            if(region.style.getPropertyValue('--hmis-table-header-height')!==offset)
                region.style.setProperty('--hmis-table-header-height',offset);
            const overflowing=region.clientWidth>0&&region.scrollWidth>region.clientWidth+2;
            hint.hidden=!overflowing;
            const ids=(region.getAttribute('aria-describedby')||'').split(/\s+/).filter(id=>id&&id!==hint.id);
            if(overflowing)ids.push(hint.id);
            if(ids.length)region.setAttribute('aria-describedby',ids.join(' '));else region.removeAttribute('aria-describedby');
        };
        if('ResizeObserver' in window){const observer=new ResizeObserver(update);observer.observe(region);observer.observe(table);const head=table.querySelector('thead');if(head)observer.observe(head);}
        else window.addEventListener('resize',update);
        document.addEventListener('sehat:displaychange',update);
        window.addEventListener('pageshow',update);
        update();
    });
})();
