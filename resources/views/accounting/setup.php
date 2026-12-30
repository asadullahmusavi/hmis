<section class="panel finance-setup">
    <span class="finance-setup-icon"><?=icon('shield')?></span>
    <h2>Prepare the accounting workspace</h2>
    <p>The reviewed accounting schema is an optional additive migration. Activation stops if an earlier finance ledger contains journal, period or budget history requiring a supervised conversion. Existing clinical records, invoices, receipts, expenses and accounts are preserved.</p>
    <div class="finance-setup-grid">
        <article><strong>1 · Review and back up</strong><p>Review the migration and create a protected database backup. Confirm the database name and original encryption key.</p></article>
        <article><strong>2 · Apply explicitly</strong><p>From the project directory, run the reviewed migration with the Apply flag. The web application does not apply it automatically.</p></article>
        <article><strong>3 · Configure accounting</strong><p>Create an accounting period and separate preparer/reviewer accounts. Review the starter chart and opening balances.</p></article>
    </div>
    <div class="finance-code"><code>powershell -NoProfile -ExecutionPolicy Bypass -File .\scripts\upgrade-accounting.ps1</code></div>
    <p class="muted">The command above prints the migration plan without changing data. Add <strong>-Apply</strong> only after approval and backup.</p>
    <a class="button" href="/dashboard"><?=icon('arrow')?>Return to hospital dashboard</a>
</section>
