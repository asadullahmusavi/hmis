<?php use App\Support\AccountingView as FV; ?>
<a class="back-link" href="/accounting/reconciliations">← Reconciliation register</a>
<div class="notice info">A reconciliation is a review paper, not a journal. Record external balance evidence and reconciling items. Missing bank charges, interest or other book-side corrections require separately posted journals.</div>
<form method="post" action="/accounting/reconciliations" class="panel finance-panel" data-recon-form>
    <?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
    <header class="finance-panel-heading"><div><h2><span class="finance-step-number">1</span> External statement</h2><p>The book balance is calculated from posted ledger entries.</p></div></header>
    <div class="finance-form finance-field-grid">
        <div class="field"><label for="recon-account">Cash / bank account</label><select id="recon-account" name="account_id" required><?=FV::accounts($accounts,$oldValue('account_id'))?></select></div>
        <div class="field"><label for="recon-date">As-of date</label><input id="recon-date" name="as_of" type="date" value="<?=e($oldValue('as_of',date('Y-m-d')))?>" required></div>
        <div class="field"><label for="recon-statement">External statement balance (AFN)</label><input id="recon-statement" name="statement" value="<?=e($oldValue('statement'))?>" inputmode="decimal" maxlength="13" required></div>
        <div class="field"><label for="recon-reference">Statement reference</label><input id="recon-reference" name="statement_reference" maxlength="150" value="<?=e($oldValue('statement_reference'))?>" required></div>
        <div class="field span-two"><label for="recon-note">Evidence and review note</label><textarea id="recon-note" name="note" maxlength="4000" rows="3" required><?=e($oldValue('note'))?></textarea></div>
    </div>
    <header class="finance-panel-heading finance-section-border"><div><h2><span class="finance-step-number">2</span> Bank-side reconciling items</h2><p>Add deposits in transit; subtract outstanding payments.</p></div><button type="button" class="button compact" data-add-recon-line><?=icon('plus')?>Add item</button></header>
    <div class="finance-journal-lines" data-recon-lines><?php
        $items=is_array($old['items']??null)?array_slice(array_values($old['items']),0,30):array_fill(0,1,[]);
        foreach($items as $lineIndex=>$line):if(!is_array($line))$line=[];require ROOT.'/resources/views/accounting/_reconciliation-line.php';endforeach;
    ?></div>
    <template data-recon-template><?php $lineIndex=0;$line=[];require ROOT.'/resources/views/accounting/_reconciliation-line.php';?></template>
    <div class="finance-form-section-label"><h2><span class="finance-step-number">3</span> Review & prepare</h2></div>
    <div class="journal-totals" data-recon-preview hidden>
        <div><span>External statement · AFN</span><strong class="numeric" data-recon-statement>—</strong></div>
        <div><span>Bank-side adjustments · AFN</span><strong class="numeric" data-recon-adjustments>—</strong></div>
        <div><span>Adjusted external balance · AFN</span><strong class="numeric" data-recon-adjusted>—</strong></div>
        <p data-recon-feedback role="status">The ledger book balance is calculated on the server; this preview is not a reconciliation approval.</p>
    </div>
    <footer class="finance-form-footer"><p><?=icon('shield')?> The paper requires independent review and a zero difference.</p><div><a class="button" href="/accounting/reconciliations">Cancel</a><button class="button primary" type="submit" data-save-button>Prepare reconciliation</button></div></footer>
</form>
