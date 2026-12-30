'use strict';

/*
 * Native finance form enhancement. The browser never authorizes posting.
 * BigInt is used only for preview; PHP performs authoritative validation.
 * No patient/accounting values are written to browser storage.
 */
(() => {
    const page = document.querySelector('.finance-workspace');
    if (!page) return;

    const parseMinor = (text) => {
        const value = String(text).trim();
        if (value === '') return 0n;
        if (!/^\d{1,9}(?:\.\d{1,2})?$/.test(value)) return null;
        const [whole, fractional = ''] = value.split('.');
        return BigInt(whole) * 100n + BigInt(fractional.padEnd(2, '0'));
    };

    const formatMinor = (value) => {
        const negative = value < 0n;
        const absolute = negative ? -value : value;
        const digits = (absolute / 100n).toString();
        return (negative ? '-' : '') + digits.replace(/\B(?=(\d{3})+(?!\d))/g, ',') +
            '.' + (absolute % 100n).toString().padStart(2, '0');
    };

    // One shared helper supports numbered journal and reconciliation rows.
    const bindLines = ({ form, container, template, rowSelector, prefix, max, min, add, remove, changed }) => {
        if (!form || !container || !template) return;
        const rows = () => Array.from(container.querySelectorAll(rowSelector));
        const reindex = () => {
            const elements = rows();
            elements.forEach((row, index) => {
                row.querySelectorAll('[data-line-field]').forEach(field => {
                    const name = field.dataset.lineField;
                    const id = prefix + '-' + index + '-' + name;
                    const label = field.closest('.field')?.querySelector('label');
                    field.name = (prefix === 'jl' ? 'lines' : prefix === 'ap' ? 'allocations' : 'items') + '[' + index + '][' + name + ']';
                    field.id = id;
                    if (label) label.htmlFor = id;
                });
                const label = row.querySelector('[data-line-number]');
                if (label) label.textContent = String(index + 1);
                const button = row.querySelector(remove);
                if (button) {
                    button.disabled = elements.length <= min;
                    button.setAttribute('aria-label', 'Remove line ' + (index + 1));
                }
            });
            if (add) add.disabled = elements.length >= max;
            if (changed) changed(elements);
        };

        add?.addEventListener('click', () => {
            if (rows().length >= max) return;
            const fragment = template.content.cloneNode(true);
            const row = fragment.querySelector(rowSelector);
            container.append(fragment);
            reindex();
            row?.querySelector('[data-line-field]')?.focus();
        });
        container.addEventListener('click', event => {
            const button = event.target.closest(remove);
            if (!button || rows().length <= min) return;
            const row = button.closest(rowSelector);
            const index = rows().indexOf(row);
            row?.remove();
            reindex();
            const next = rows()[Math.max(0, index - 1)];
            if (next) next.querySelector('[data-line-field]')?.focus();
            else add?.focus();
        });
        container.addEventListener('input', () => changed?.(rows()));
        container.addEventListener('change', () => changed?.(rows()));
        reindex();
    };

    const journalForm = page.querySelector('[data-journal-form]');
    if (journalForm && typeof BigInt === 'function') {
        const totals = journalForm.querySelector('.journal-totals');
        const kind = journalForm.querySelector('#journal-kind');
        const recalculate = rows => {
            let debits = 0n;
            let credits = 0n;
            let invalid = false;
            let nonempty = 0;
            const accounts = new Set();

            for (const row of rows) {
                const account = row.querySelector('[data-account]');
                const debitField = row.querySelector('[data-debit]');
                const creditField = row.querySelector('[data-credit]');
                const cashField = row.querySelector('[data-cash-class]');
                const cash = account?.selectedOptions[0]?.dataset.cash === '1';
                const debit = parseMinor(debitField?.value ?? '');
                const credit = parseMinor(creditField?.value ?? '');
                const populated = Boolean(account?.value || debitField?.value || creditField?.value ||
                    row.querySelector('[data-line-field="department_id"]')?.value ||
                    row.querySelector('[data-line-field="memo"]')?.value || cashField?.value);

                const status = row.querySelector('[data-line-status]');
                if (!populated) {
                    row.removeAttribute('data-line-state');
                    if (status) { status.hidden = true; status.textContent = ''; }
                    continue;
                }
                const issues = [];
                if (!account?.value) issues.push('Select an account');
                if (debit === null || credit === null) issues.push('Use an exact amount (up to 2 decimal places)');
                else if ((debit > 0n) === (credit > 0n)) issues.push('Enter one positive debit or credit');
                if (cash && !cashField?.value) issues.push('Select the cash-flow class');
                if (!cash && cashField?.value) issues.push('Clear the cash-flow class for a noncash account');
                if (cash && kind?.value === 'opening' && cashField?.value !== 'opening') issues.push('Use opening cash for opening balances');
                if (cash && kind?.value !== 'opening' && cashField?.value === 'opening') issues.push('Opening cash is for opening balances only');
                row.dataset.lineState = issues.length ? 'check' : 'ready';
                if (status) {
                    status.hidden = false;
                    status.textContent = issues.length ? issues.join(' · ') : 'Line preview complete';
                }
                nonempty++;
                if (account?.value) accounts.add(account.value);
                if (!account?.value || debit === null || credit === null) invalid = true;
                if (debit !== null) debits += debit;
                if (credit !== null) credits += credit;
                if (debit !== null && credit !== null && (debit > 0n) === (credit > 0n)) invalid = true;
                if (cash && !cashField?.value) invalid = true;
                if (!cash && cashField?.value) invalid = true;
                if (cash && kind?.value === 'opening' && cashField?.value !== 'opening') invalid = true;
                if (cash && kind?.value !== 'opening' && cashField?.value === 'opening') invalid = true;
            }

            totals.querySelector('[data-total-debit]').textContent = formatMinor(debits);
            totals.querySelector('[data-total-credit]').textContent = formatMinor(credits);
            totals.querySelector('[data-total-difference]').textContent = formatMinor(debits - credits);
            const valid = !invalid && nonempty >= 2 && accounts.size >= 2 && debits > 0n && debits === credits;
            totals.dataset.state = valid ? 'balanced' : invalid ? 'invalid' : 'unbalanced';
            totals.querySelector('[data-journal-feedback]').textContent = valid
                ? 'Preview balanced. The server will validate accounts, dates, evidence and classification before saving.'
                : invalid
                    ? 'Check the selected accounts, exact amounts and cash classifications. Use one debit or credit per line.'
                    : 'Enter at least two accounts and equal nonzero debit and credit totals.';
        };

        bindLines({
            form: journalForm,
            container: journalForm.querySelector('[data-journal-lines]'),
            template: journalForm.querySelector('[data-journal-template]'),
            rowSelector: '[data-journal-line]', prefix: 'jl', max: 50, min: 2,
            add: journalForm.querySelector('[data-add-journal-line]'),
            remove: '[data-remove-journal-line]', changed: recalculate
        });
        kind?.addEventListener('change', () => recalculate(Array.from(journalForm.querySelectorAll('[data-journal-line]'))));
    }

    const payable = page.querySelector('[data-payable-form]');
    if (payable && typeof BigInt === 'function') {
        bindLines({
            form: payable, container: payable.querySelector('[data-payable-lines]'),
            template: payable.querySelector('[data-payable-template]'),
            rowSelector: '[data-payable-line]', prefix: 'ap', max: 49, min: 1,
            add: payable.querySelector('[data-add-payable-line]'), remove: '[data-remove-payable-line]',
            changed: rows => {
                let sum = 0n;
                let invalid = false;
                rows.forEach(row => {
                    const value = parseMinor(row.querySelector('[data-ap-amount]').value);
                    if (value === null) invalid = true;
                    else sum += value;
                });
                payable.querySelector('[data-ap-total]').textContent = invalid ? 'Check amounts' : formatMinor(sum) + ' AFN';
            }
        });
    }

    const recon = page.querySelector('[data-recon-form]');
    if (recon) {
        const preview = recon.querySelector('[data-recon-preview]');
        const statement = recon.querySelector('#recon-statement');
        const signedMinor = text => {
            const value = String(text).trim();
            const negative = value.startsWith('-');
            const amount = parseMinor(negative ? value.slice(1) : value);
            return amount === null ? null : negative ? -amount : amount;
        };
        const updatePreview = rows => {
            if (!preview || typeof BigInt !== 'function') return;
            preview.hidden = false;
            const external = statement.value.trim() ? signedMinor(statement.value) : null;
            let adjustments = 0n;
            let valid = true;
            for (const row of rows) {
                const type = row.querySelector('[data-line-field="kind"]').value;
                const raw = row.querySelector('[data-line-field="amount"]').value;
                const other = row.querySelector('[data-line-field="reference"]').value || row.querySelector('[data-line-field="description"]').value;
                if (!type && !raw && !other) continue;
                const value = signedMinor(raw);
                if (!type || value === null || value === 0n ||
                    (type === 'deposit_in_transit' && value <= 0n) ||
                    (type === 'outstanding_payment' && value >= 0n)) { valid = false; continue; }
                adjustments += value;
            }
            preview.querySelector('[data-recon-statement]').textContent = external === null ? '—' : formatMinor(external);
            preview.querySelector('[data-recon-adjustments]').textContent = valid ? formatMinor(adjustments) : 'Check items';
            preview.querySelector('[data-recon-adjusted]').textContent = valid && external !== null ? formatMinor(external + adjustments) : '—';
            preview.querySelector('[data-recon-feedback]').textContent = !valid
                ? 'Check adjustment types and signed amounts. Deposits are positive and outstanding payments negative.'
                : 'External-side preview only. The server calculates the book balance and checks the reconciliation.';
        };
        statement?.addEventListener('input', () => updatePreview(Array.from(recon.querySelectorAll('[data-recon-line]'))));
        bindLines({
            form: recon, container: recon.querySelector('[data-recon-lines]'),
            template: recon.querySelector('[data-recon-template]'), rowSelector: '[data-recon-line]',
            prefix: 'rl', max: 30, min: 0, add: recon.querySelector('[data-add-recon-line]'),
            remove: '[data-remove-recon-line]', changed: updatePreview
        });
    }

    const reportSearch = page.querySelector('[data-report-search]');
    if (reportSearch) {
        const input = reportSearch.querySelector('input');
        const count = reportSearch.querySelector('[data-report-count]');
        const empty = page.querySelector('[data-report-empty]');
        const groups = Array.from(page.querySelectorAll('[data-report-category]'));
        const reports = Array.from(page.querySelectorAll('[data-report-item]'));
        reportSearch.hidden = false;
        const filterReports = () => {
            const terms = input.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean);
            let shown = 0;
            reports.forEach(report => {
                const group = report.closest('[data-report-category]');
                const text = (group.querySelector('h2').textContent + ' ' + report.textContent).toLocaleLowerCase();
                report.hidden = !terms.every(term => text.includes(term));
                if (!report.hidden) shown++;
            });
            groups.forEach(group => {
                group.hidden = !group.querySelector('[data-report-item]:not([hidden])');
                const jump = Array.from(page.querySelectorAll('.finance-report-index a')).find(a => a.hash === '#' + group.id);
                if (jump) jump.hidden = group.hidden;
            });
            count.textContent = shown + ' of ' + reports.length + ' reports';
            empty.hidden = shown !== 0;
        };
        input.addEventListener('input', filterReports);
        reportSearch.querySelector('[data-report-clear]').addEventListener('click', () => {
            input.value = ''; filterReports(); input.focus();
        });
        filterReports();
    }

    const search = page.querySelector('[data-finance-search]');
    const table = page.querySelector('[data-search-table]');
    if (search && table) {
        const input = search.querySelector('[data-search-input]');
        const count = search.querySelector('[data-search-count]');
        const rows = Array.from(table.querySelectorAll('[data-search-row]'));
        search.hidden = false;
        const update = () => {
            const query = input.value.trim().toLocaleLowerCase();
            let visible = 0;
            rows.forEach(row => {
                row.hidden = !row.textContent.toLocaleLowerCase().includes(query);
                if (!row.hidden) visible++;
            });
            count.textContent = visible + ' / ' + rows.length + ' accounts';
        };
        input.addEventListener('input', update);
        update();
    }
})();
