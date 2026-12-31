'use strict';
// Illustration zoom is ephemeral, local and never changes patient data.
(() => {
    document.querySelectorAll('[data-anatomy-panel]').forEach(panel => {
        const viewport=panel.querySelector('[data-anatomy-viewport]');
        const tools=panel.querySelector('[data-anatomy-tools]');
        const image=viewport?.querySelector('img');
        if(!viewport||!tools||!image)return;
        let zoom=1;
        const buttons=[...tools.querySelectorAll('[data-anatomy-zoom]')];
        const update=()=>{
            image.style.width=(zoom*100)+'%';
            image.style.maxWidth='none';
            viewport.scrollLeft=Math.max(0,(viewport.scrollWidth-viewport.clientWidth)/2);
            viewport.scrollTop=Math.max(0,(viewport.scrollHeight-viewport.clientHeight)/2);
            buttons.forEach(b=>b.disabled=b.dataset.anatomyZoom==='in'?zoom>=1.8:zoom<=1);
        };
        buttons.forEach(b=>b.addEventListener('click',()=>{
            zoom=Math.min(1.8,Math.max(1,Math.round((zoom+(b.dataset.anatomyZoom==='in'?.2:-.2))*10)/10));
            update();
        }));
        tools.hidden=false;update();
    });
})();
