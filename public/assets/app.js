'use strict';
(() => {
  const toggle = document.querySelector('[data-sidebar-toggle]');
  const backdrop = document.querySelector('[data-sidebar-close]');
  const setSidebar = open => {
    document.body.classList.toggle('sidebar-open', open);
    toggle?.setAttribute('aria-expanded', String(open));
    if (backdrop) backdrop.hidden = !open;
  };
  toggle?.addEventListener('click', () => setSidebar(!document.body.classList.contains('sidebar-open')));
  backdrop?.addEventListener('click', () => setSidebar(false));
  document.addEventListener('keydown', event => { if (event.key === 'Escape') setSidebar(false); });
  document.querySelectorAll('[data-password-toggle]').forEach(button => {
    button.addEventListener('click', () => {
      const input = document.getElementById(button.dataset.passwordToggle);
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      button.textContent = show ? 'Hide' : 'Show';
      button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
      button.setAttribute('aria-pressed', String(show));
    });
  });
  document.querySelectorAll('[data-confirm]').forEach(button => {
    button.addEventListener('click', event => {
      if (!window.confirm(button.dataset.confirm)) event.preventDefault();
    });
  });
  const toast = document.querySelector('[data-toast]');
  document.querySelector('[data-dismiss-toast]')?.addEventListener('click', () => toast?.remove());
  if (toast) window.setTimeout(() => toast.remove(), 8000);
  document.querySelectorAll('[data-print]').forEach(button => button.addEventListener('click', () => window.print()));
  document.querySelectorAll('[data-reference]').forEach(wrapper => {
    const search = wrapper.querySelector('input');
    const select = wrapper.querySelector('select');
    const status = wrapper.querySelector('.reference-status');
    let timer;
    let activeRequest;
    search?.addEventListener('input', () => {
      window.clearTimeout(timer);
      timer = window.setTimeout(async () => {
        activeRequest?.abort();
        const controller = new AbortController(); activeRequest = controller;
        const query = new URLSearchParams({module: wrapper.dataset.module, field: wrapper.dataset.field, q: search.value});
        status.textContent = 'Searching…';
        try {
          const response = await fetch('/references?' + query, {signal: controller.signal, headers: {'Accept': 'application/json'}});
          if (!response.ok || !response.headers.get('content-type')?.includes('application/json')) throw new Error('Unable to search');
          const options = await response.json();
          if (!Array.isArray(options)) throw new Error('Unexpected search result');
          const previous = select.selectedOptions[0];
          const previousValue = select.value;
          const preserve = previousValue && !options.some(option => String(option.id) === previousValue);
          select.replaceChildren(new Option('Select a record', ''));
          if (preserve && previous) select.add(new Option(previous.textContent, previousValue));
          options.forEach(option => select.add(new Option(String(option.label), String(option.id))));
          select.value = previousValue;
          status.textContent = options.length ? `${options.length} matching records. Select a record below.` : 'No matches. Refine your search.';
        } catch (error) {
          if (error.name !== 'AbortError') status.textContent = 'Search failed. Your selection was preserved; try again.';
        }
      }, 300);
    });
  });
  const lines = document.getElementById('invoice-lines');
  const preview = document.getElementById('invoice-preview');
  const renumber = () => lines?.querySelectorAll('.invoice-line').forEach((line, index) => {
    line.querySelector('[data-service]').name = `items[${index}][service_id]`;
    line.querySelector('[data-quantity]').name = `items[${index}][quantity]`;
  });
  const updatePreview = () => {
    if (!lines || !preview) return;
    let total = 0;
    lines.querySelectorAll('.invoice-line').forEach(line => {
      const service = line.querySelector('[data-service]');
      const unit = Number(service.selectedOptions[0]?.dataset.price || 0);
      const quantity = Number(line.querySelector('[data-quantity]').value || 0);
      total += unit * quantity;
    });
    const discount = Math.round(Number(document.getElementById('discount')?.value || 0) * 100);
    preview.textContent = (Math.max(0, total - discount) / 100).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) + ' AFN';
  };
  document.querySelector('[data-add-line]')?.addEventListener('click', () => {
    if (!lines || lines.children.length >= 20) return;
    const line = lines.firstElementChild?.cloneNode(true);
    if (!line) return;
    line.querySelector('[data-service]').value = '';
    line.querySelector('[data-quantity]').value = '1';
    lines.append(line); renumber(); updatePreview();
  });
  lines?.addEventListener('click', event => {
    const remove = event.target.closest('[data-remove-line]');
    if (remove && lines.children.length > 1) { remove.closest('.invoice-line').remove(); renumber(); updatePreview(); }
  });
  lines?.addEventListener('input', updatePreview);
  document.getElementById('discount')?.addEventListener('input', updatePreview);
  updatePreview();
  // Native validation runs first. Disable only after a valid submit to prevent double clicks.
  document.querySelectorAll('form').forEach(form => form.addEventListener('submit', () => {
    const button = form.querySelector('[data-save-button]');
    if (button) { button.disabled = true; button.setAttribute('aria-busy', 'true'); }
  }));
  window.addEventListener('pageshow', () => document.querySelectorAll('[data-save-button]').forEach(button => { button.disabled = false; button.removeAttribute('aria-busy'); }));
})();
