'use strict';
(() => {
  const toggle = document.querySelector('[data-sidebar-toggle]');
  const backdrop = document.querySelector('[data-sidebar-close]');
  const drawer = document.getElementById('sidebar');
  const shell = document.querySelector('.app-shell');
  const close = document.querySelector('[data-drawer-close]');
  // Persistent department navigation on workstations; modal drawer only
  // on small viewports. No hidden desktop navigation or competing focus traps.
  const mobile=window.matchMedia('(max-width: 960px)');
  const skip=document.querySelector('.skip-link');
  let returnFocus=null;
  const setSidebar=(open,restore=false)=>{
    if(!drawer||!shell)return;
    open=Boolean(open&&mobile.matches);
    if(open&&!document.body.classList.contains('sidebar-open'))returnFocus=document.activeElement;
    document.body.classList.toggle('sidebar-open',open);
    if(toggle){toggle.hidden=!mobile.matches;toggle.setAttribute('aria-expanded',String(open));}
    if(backdrop)backdrop.hidden=!open;
    drawer.inert=mobile.matches&&!open;shell.inert=open;if(skip)skip.inert=open;
    if(open){drawer.setAttribute('role','dialog');drawer.setAttribute('aria-modal','true');close?.focus({preventScroll:true});}
    else {
      drawer.removeAttribute('role');drawer.removeAttribute('aria-modal');
      if(restore&&mobile.matches)(returnFocus instanceof HTMLElement&&returnFocus.isConnected&&returnFocus.getClientRects().length?returnFocus:toggle)?.focus({preventScroll:true});
      returnFocus=null;
    }
  };
  toggle?.addEventListener('click',()=>{toggle.focus({preventScroll:true});setSidebar(!document.body.classList.contains('sidebar-open'),true);});
  backdrop?.addEventListener('click',()=>setSidebar(false,true));
  close?.addEventListener('click',()=>setSidebar(false,true));
  mobile.addEventListener('change',()=>setSidebar(false));
  window.addEventListener('pageshow',event=>{if(event.persisted)setSidebar(false);});
  setSidebar(false);
  document.addEventListener('keydown', event => {
    if (event.defaultPrevented || !document.body.classList.contains('sidebar-open')) return;
    if (event.key === 'Escape') { event.preventDefault(); setSidebar(false, true); }
    if (event.key === 'Tab') {
      const items = [...drawer.querySelectorAll('a[href],button,input,summary')].filter(el => !el.disabled && el.tabIndex >= 0 && !el.closest('[hidden],[inert]') && getComputedStyle(el).visibility !== 'hidden' && el.getClientRects().length);
      if (!items.length) return;
      if (event.shiftKey && (document.activeElement === items[0] || !drawer.contains(document.activeElement))) {
        event.preventDefault(); items[items.length - 1].focus();
      } else if (!event.shiftKey && (document.activeElement === items[items.length - 1] || !drawer.contains(document.activeElement))) {
        event.preventDefault(); items[0].focus();
      }
    }
  });
  // Search only the links already authorized and rendered by the server.
  const finder = document.querySelector('[data-module-finder]');
  const nav = document.getElementById('module-navigation');
  if (finder && nav) {
    finder.hidden = false;
    const input = finder.querySelector('input');
    const groups = [...nav.querySelectorAll('.nav-group')];
    const links = [...nav.querySelectorAll('.nav-item')];
    const sections = [...nav.querySelectorAll('[data-nav-section]')];
    const empty = finder.querySelector('[data-module-empty]');
    const syncSections = () => sections.forEach(section => {
      section.hidden = !section.querySelector('.nav-item:not([hidden])');
    });
    syncSections();
    let previous = null;
    input.addEventListener('input', () => {
      const query = input.value.trim().toLocaleLowerCase();
      if (query && !previous) previous = new Map(groups.map(group => [group, group.open]));
      links.forEach(link => {
        const groupName = link.closest('.nav-group')?.querySelector('summary')?.textContent || '';
        const sectionName = link.closest('[data-nav-section]')?.querySelector('.nav-heading')?.textContent || '';
        link.hidden = Boolean(query) && !(link.textContent + ' ' + groupName + ' ' + sectionName + ' ' + (link.dataset.searchLabel || '')).toLocaleLowerCase().includes(query);
      });
      groups.forEach(group => {
        group.hidden = Boolean(query) && !group.querySelector('.nav-item:not([hidden])');
        if (query) group.open = !group.hidden;
        else if (previous) group.open = previous.get(group);
      });
      syncSections();
      if (empty) empty.hidden = links.some(link => !link.hidden);
      if (!query) previous = null;
    });
  }
  document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.setAttribute('aria-controls', button.dataset.passwordToggle);
    button.removeAttribute('aria-pressed');
    button.hidden = false;
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.passwordToggle);
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      const labels=document.body.dataset;
      button.textContent = show ? (labels.passwordHideShort || 'Hide') : (labels.passwordShowShort || 'Show');
      // A changing action label describes the next action, rather than mixing
      // an action label with a toggle state that has the opposite meaning.
      button.setAttribute('aria-label', show ? (labels.passwordHide || 'Hide password') : (labels.passwordShow || 'Show password'));
    });
  });
  document.querySelectorAll('[data-confirm]').forEach(button => {
    button.addEventListener('click', event => {
      if (!window.confirm(button.dataset.confirm)) event.preventDefault();
    });
  });
  const toast = document.querySelector('[data-toast]');
  document.querySelector('[data-dismiss-toast]')?.addEventListener('click', event => {
    const focused = document.activeElement === event.currentTarget;
    toast?.remove();
    // Do not strand keyboard users on the body when the focused button disappears.
    if (focused) document.getElementById('main')?.focus({preventScroll:true});
  });
  // Keep save confirmations available until dismissed or navigation.
  document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));
  document.querySelectorAll('[data-reference]').forEach(wrapper => {
    const search = wrapper.querySelector('input');
    const select = wrapper.querySelector('select');
    const status = wrapper.querySelector('.reference-status');
    if (!search || !select || !status) return;
    const copy=(key,fallback)=>wrapper.dataset[key]||fallback;
    let timer;
    let activeRequest;
    let sequence=0;
    search.addEventListener('input', () => {
      const version=++sequence;
      window.clearTimeout(timer);
      activeRequest?.abort();
      wrapper.setAttribute('aria-busy','true');
      status.textContent=copy('searchPending','Searching… Current selection is unchanged.');
      timer = window.setTimeout(async () => {
        const controller = new AbortController(); activeRequest = controller;
        let timedOut=false;
        const timeout=window.setTimeout(()=>{timedOut=true;controller.abort();},15000);
        const query = new URLSearchParams({module: wrapper.dataset.module, field: wrapper.dataset.field, q: search.value});
        const payable=wrapper.dataset.module==='payments'&&wrapper.dataset.field==='invoice_id';
        const selectedAtRequest=select.value;
        if(payable&&selectedAtRequest)query.set('selected',selectedAtRequest);
        status.textContent = copy('searchPending','Searching… Current selection is unchanged.');
        try {
          const intake = wrapper.closest('[data-intake="admissions"]');
          if (intake) query.set('_csrf', intake.querySelector('[name="_csrf"]').value);
          const response = intake
            ? await fetch('/intake/reference', {method:'POST',body:query,signal:controller.signal,headers:{'Accept':'application/json'}})
            : await fetch('/references?' + query, {signal: controller.signal, headers: {'Accept': 'application/json'}});
          if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Unable to search');
          const options = await response.json();
          if (controller.signal.aborted || activeRequest !== controller || version !== sequence) return;
          if (!Array.isArray(options)) throw new Error('Unexpected search result');
          const previous = select.selectedOptions[0];
          const previousValue = select.value;
          const missing=Boolean(previousValue)&&!options.some(option=>String(option.id)===previousValue);
          const unavailable=payable&&missing&&previousValue===selectedAtRequest;
          const preserve=missing&&!unavailable;
          select.replaceChildren(new Option(copy('chooseRecord','Select a record'), ''));
          if (preserve && previous) select.add(previous.cloneNode(true));
          options.forEach(option => {
              const item=new Option(String(option.label),String(option.id));
              if(Number.isSafeInteger(option.remaining_minor)&&option.remaining_minor>=0)item.dataset.remainingMinor=String(option.remaining_minor);
              select.add(item);
          });
          select.value = unavailable?'':previousValue;
          select.dispatchEvent(new CustomEvent('hmis:reference-updated',{bubbles:true,detail:{unavailable}}));
          const result=options.length ? String(options.length)+' '+copy('searchResults','matching records. Select a record below.') : copy('searchEmpty','No matches. Refine your search.');
          status.textContent = unavailable?copy('invoiceUnavailable','The selected invoice is no longer payable. Choose another invoice.'):result + (previousValue ? ' '+copy('selectionPreserved','Current selection is unchanged until you select another record.') : '');
        } catch (error) {
          if ((timedOut||error.name !== 'AbortError') && version === sequence) status.textContent = copy('searchFailed','Search failed. Your selection was preserved; try again.');
        } finally {
          window.clearTimeout(timeout);
          if(version === sequence) {wrapper.removeAttribute('aria-busy');activeRequest=null;}
        }
      }, 300);
    });
    window.addEventListener('pageshow', event=>{
      if(!event.persisted||!wrapper.hasAttribute('aria-busy'))return;
      ++sequence;window.clearTimeout(timer);activeRequest?.abort();activeRequest=null;
      wrapper.removeAttribute('aria-busy');
      status.textContent=copy('selectionPreserved','Current selection is unchanged until you select another record.');
    });
  });
  const paymentContext=document.querySelector('[data-payment-context]');
  if(paymentContext){
      const invoice=document.getElementById('field-invoice_id'),amount=document.getElementById('field-amount');
      const balance=paymentContext.querySelector('[data-payment-balance]'),full=paymentContext.querySelector('[data-pay-full]'),status=paymentContext.querySelector('[data-payment-status]');
      const refresh=paymentContext.querySelector('[data-pay-refresh]'),after=paymentContext.querySelector('[data-payment-after]');
      if(invoice&&amount&&balance&&full&&status){
          paymentContext.hidden=false;
          const current=()=>{const raw=invoice.selectedOptions[0]?.dataset.remainingMinor;return raw!==undefined&&/^\d+$/.test(raw)&&Number.isSafeInteger(Number(raw))?Number(raw):null;};
          const currency=minor=>(minor/100).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})+' AFN';
          const sync=()=>{
              const remaining=current();
              balance.textContent=remaining===null?'—':currency(remaining);
              full.disabled=remaining===null||remaining<=0;
              if(refresh)refresh.disabled=!invoice.value;
              if(remaining===null)amount.removeAttribute('max');else amount.max=(remaining/100).toFixed(2);
              const entered=amount.valueAsNumber;
              const minor=Number.isFinite(entered)?Math.round(entered*100):null;
              if(after)after.textContent=remaining!==null&&minor!==null&&minor>0&&minor<=remaining&&amount.validity.valid?currency(remaining-minor):'—';
              status.textContent=remaining===null?paymentContext.dataset.choose:minor!==null&&minor>remaining?paymentContext.dataset.exceeds:paymentContext.dataset.recheck;
          };
          invoice.addEventListener('change',()=>{amount.value='';amount.dispatchEvent(new Event('input',{bubbles:true}));sync();});
          invoice.addEventListener('hmis:reference-updated',event=>{
              if(event.detail?.unavailable){amount.value='';amount.dispatchEvent(new Event('input',{bubbles:true}));}
              sync();
              if(event.detail?.unavailable)status.textContent=paymentContext.dataset.unavailable;
          });
          refresh?.addEventListener('click',()=>invoice.closest('[data-reference]')?.querySelector('.reference-search')?.dispatchEvent(new Event('input',{bubbles:true})));
          amount.addEventListener('input',sync);
          full.addEventListener('click',()=>{const remaining=current();if(remaining===null||remaining<=0)return;amount.value=(remaining/100).toFixed(2);amount.dispatchEvent(new Event('input',{bubbles:true}));amount.focus();});
          sync();
      }
  }
  const lines = document.getElementById('invoice-lines');
  const preview = document.getElementById('invoice-preview');
  const renumber = () => {
    const rows = [...(lines?.querySelectorAll('.invoice-line') || [])];
    rows.forEach((line, index) => {
      const service = line.querySelector('[data-service]');
      const quantity = line.querySelector('[data-quantity]');
      service.name = `items[${index}][service_id]`;
      quantity.name = `items[${index}][quantity]`;
      service.id = 'invoice-service-' + index;
      quantity.id = 'invoice-quantity-' + index;
      service.closest('.field')?.querySelector('label')?.setAttribute('for', service.id);
      quantity.closest('.field')?.querySelector('label')?.setAttribute('for', quantity.id);
      const remove = line.querySelector('[data-remove-line]');
      remove.disabled = rows.length <= 1;
      remove.setAttribute('aria-label', 'Remove invoice line ' + (index + 1));
    });
    const add = document.querySelector('[data-add-line]');
    if (add) add.disabled = rows.length >= 20;
    const count = document.querySelector('[data-invoice-line-count]');
    if (count) count.textContent = rows.length + ' / 20';
  };
  const updatePreview = () => {
    if (!lines || !preview) return;
    let total=0,valid=true;
    lines.querySelectorAll('.invoice-line').forEach(line=>{
      const service=line.querySelector('[data-service]');
      const unit=Number(service.selectedOptions[0]?.dataset.price);
      const quantity=Number(line.querySelector('[data-quantity]').value);
      const output=line.querySelector('[data-line-total]');
      const lineValid=Boolean(service.value)&&Number.isSafeInteger(unit)&&unit>=0&&Number.isInteger(quantity)&&quantity>=1&&quantity<=10000&&Number.isSafeInteger(unit*quantity);
      if(output)output.textContent=lineValid?(unit*quantity/100).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})+' AFN':'—';
      if(!lineValid){valid=false;return;}
      total+=unit*quantity;
    });
    const raw=document.getElementById('discount')?.value||'0';
    const discount=/^\d{1,9}(?:\.\d{1,2})?$/.test(raw)?Math.round(Number(raw)*100):NaN;
    const currency=minor=>(minor/100).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2})+' AFN';
    const subtotal=document.querySelector('[data-invoice-subtotal]'),deduction=document.querySelector('[data-invoice-discount]'),note=document.querySelector('[data-invoice-estimate-note]');
    if(subtotal)subtotal.textContent=valid?currency(total):'—';
    if(deduction)deduction.textContent=Number.isFinite(discount)?currency(discount):'—';
    const withinLimit=Number.isSafeInteger(total)&&total<=99999999999;
    const complete=valid&&withinLimit&&Number.isFinite(discount)&&discount<=total;
    preview.textContent=complete?currency(total-discount):'—';
    if(note){const labels=note.closest('.invoice-summary-editor')?.dataset||{};note.textContent=complete?labels.estimateValid:valid&&!withinLimit?labels.estimateLimit:valid?labels.estimateDiscount:labels.estimateIncomplete;}
  };
  document.querySelector('[data-add-line]')?.addEventListener('click', () => {
    if (!lines || lines.children.length >= 20) return;
    const line = lines.firstElementChild?.cloneNode(true);
    if (!line) return;
    // A duplicated row must not inherit the previous row's validation state.
    line.querySelectorAll('[data-hci-field-error]').forEach(el => el.remove());
    line.querySelectorAll('[aria-invalid]').forEach(el => el.removeAttribute('aria-invalid'));
    line.querySelectorAll('[aria-describedby]').forEach(el => el.removeAttribute('aria-describedby'));
    line.querySelector('[data-service]').value = '';
    line.querySelector('[data-quantity]').value = '1';
    lines.append(line); renumber(); updatePreview();
    line.querySelector('[data-service]').focus();
  });
  lines?.addEventListener('click', event => {
    const remove = event.target.closest('[data-remove-line]');
    if (remove && lines.children.length > 1) {
      const line = remove.closest('.invoice-line');
      const target = line.nextElementSibling || line.previousElementSibling;
      line.remove(); renumber(); updatePreview();
      target?.querySelector('[data-service]')?.focus();
    }
  });
  lines?.addEventListener('input', updatePreview);
  document.getElementById('discount')?.addEventListener('input', updatePreview);
  renumber();
  updatePreview();
})();
