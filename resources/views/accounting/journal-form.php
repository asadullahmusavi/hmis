<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<a class="back-link" href="/accounting/journals">← Journal register</a>
<div class="notice info">Prepare a balanced voucher and retain evidence. This form does not post to the ledger; a different authorized reviewer must post the draft.</div>
<?php if(!array_filter($periods,static fn($period)=>$period['status']==='open')): ?><div class="notice warning">No open accounting period. Ask a finance administrator to <a class="text-link" href="/accounting/periods">create a period</a> first.</div><?php endif; ?>
<form method="post" action="/accounting/journals" class="panel finance-panel finance-journal-form" data-journal-form>
    <?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
    <header class="finance-panel-heading"><div><h2><span class="finance-step-number">1</span> Voucher information</h2><p>Posting date, journal type and supporting documentation</p></div><?=icon('file')?></header>
    <div class="finance-form finance-field-grid">
        <div class="field"><label for="journal-date">Posting date</label><input id="journal-date" name="journal_date" type="date" value="<?=e($oldValue('journal_date',date('Y-m-d')))?>" max="<?=date('Y-m-d')?>" required></div>
        <div class="field"><label for="journal-kind">Journal type</label><select id="journal-kind" name="kind" required><option value="manual" <?=$oldValue('kind','manual')==='manual'?'selected':''?>>Manual adjustment</option><option value="opening" <?=$oldValue('kind')==='opening'?'selected':''?>>Opening balances</option></select></div>
        <div class="field span-two"><label for="journal-description">Voucher description</label><input id="journal-description" name="description" maxlength="500" value="<?=e($oldValue('description'))?>" required></div>
        <div class="field span-two"><label for="journal-reference">Supporting reference (optional)</label><input id="journal-reference" name="reference" maxlength="150" value="<?=e($oldValue('reference'))?>" placeholder="Approved document or file reference"></div>
        <div class="field span-two"><label for="journal-evidence">Accounting rationale and evidence</label><textarea id="journal-evidence" name="evidence" maxlength="4000" rows="3" required><?=e($oldValue('evidence'))?></textarea></div>
    </div>
    <header class="finance-panel-heading finance-section-border"><div><h2><span class="finance-step-number">2</span> Double-entry lines</h2><p>Enter a debit or a credit, never both. Blank lines are ignored.</p></div><button class="button compact" type="button" data-add-journal-line><?=icon('plus')?>Add line</button></header>
    <div class="finance-journal-lines" data-journal-lines>
        <?php
        $lines=is_array($old['lines']??null)?array_slice(array_values($old['lines']),0,50):array_fill(0,2,[]);
        while(count($lines)<2)$lines[]=[];
        foreach($lines as $lineIndex=>$line):
            if(!is_array($line))$line=[];
            require ROOT.'/resources/views/accounting/_journal-line.php';
        endforeach;
        ?>
    </div>
    <template data-journal-template><?php $lineIndex=0;$line=[];require ROOT.'/resources/views/accounting/_journal-line.php'; ?></template>
    <div class="finance-form-section-label"><h2><span class="finance-step-number">3</span> Review & prepare</h2><p>Check the totals before submitting your draft.</p></div>
    <div class="journal-totals">
        <div><span>Total debits</span><strong class="numeric" data-total-debit>0.00</strong></div>
        <div><span>Total credits</span><strong class="numeric" data-total-credit>0.00</strong></div>
        <div><span>Difference</span><strong class="numeric" data-total-difference>0.00</strong></div>
        <p data-journal-feedback aria-live="polite">The server checks every amount and account before saving.</p>
    </div>
    <footer class="finance-form-footer"><p><?=icon('shield')?> Saved drafts remain outside the posted ledger.</p><div><a class="button" href="/accounting/journals">Cancel</a><button type="submit" class="button primary" data-save-button><?=icon('check')?>Prepare voucher</button></div></footer>
</form>
