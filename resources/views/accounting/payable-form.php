<?php use App\Support\AccountingView as FV; ?>
<a class="back-link" href="/accounting/payables">← Supplier bills</a>
<div class="notice info">Use the actual supplier invoice, not merely the purchase order. Allocate its reviewed cost to appropriate expense, inventory or asset accounts. The payable control credit is calculated automatically.</div>
<form method="post" action="/accounting/payables" class="panel finance-panel" data-payable-form>
    <?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
    <header class="finance-panel-heading"><div><h2><span class="finance-step-number">1</span> Supplier document</h2><p>Review supplier identity, reference, recognition date and payment terms.</p></div></header>
    <div class="finance-form finance-field-grid">
        <div class="field"><label for="ap-supplier">Supplier</label><select id="ap-supplier" name="supplier_id" required><option value="">Choose an active supplier</option><?php foreach($suppliers as $supplier):if($supplier['status']!=='active')continue; ?><option value="<?=$supplier['id']?>" <?=$oldValue('supplier_id')===(string)$supplier['id']?'selected':''?>><?=e($supplier['name'])?></option><?php endforeach; ?></select><small>Use the existing hospital supplier directory.</small></div>
        <div class="field"><label for="ap-reference">Supplier invoice number</label><input id="ap-reference" name="document_number" maxlength="150" value="<?=e($oldValue('document_number'))?>" required></div>
        <div class="field"><label for="ap-date">Recognition / bill date</label><input id="ap-date" type="date" name="journal_date" max="<?=date('Y-m-d')?>" value="<?=e($oldValue('journal_date',date('Y-m-d')))?>" required></div>
        <div class="field"><label for="ap-due">Payment due date</label><input id="ap-due" type="date" name="due_date" value="<?=e($oldValue('due_date',date('Y-m-d',strtotime('+30 days'))))?>" required></div>
        <div class="field span-two"><label for="ap-description">Description</label><input id="ap-description" name="description" maxlength="500" value="<?=e($oldValue('description'))?>" required></div>
        <div class="field span-two"><label for="ap-evidence">Review evidence and document references</label><textarea id="ap-evidence" name="evidence" maxlength="4000" rows="3" required><?=e($oldValue('evidence'))?></textarea></div>
    </div>
    <header class="finance-panel-heading finance-section-border"><div><h2><span class="finance-step-number">2</span> Supplier bill allocations</h2><p>Positive debit allocations. The supplier control account is credited by the sum.</p></div><button class="button compact" type="button" data-add-payable-line><?=icon('plus')?>Add allocation</button></header>
    <div class="finance-journal-lines" data-payable-lines><?php
        $allocations=is_array($old['allocations']??null)?array_slice(array_values($old['allocations']),0,49):array_fill(0,1,[]);
        if(!$allocations)$allocations=[[]];
        foreach($allocations as $lineIndex=>$line):if(!is_array($line))$line=[];require ROOT.'/resources/views/accounting/_payable-line.php';endforeach;
    ?></div>
    <template data-payable-template><?php $lineIndex=0;$line=[];require ROOT.'/resources/views/accounting/_payable-line.php';?></template>
    <div class="finance-form-section-label"><h2><span class="finance-step-number">3</span> Review & prepare</h2></div>
    <div class="finance-form stack-form">
        <div class="finance-source-total"><span>Preview supplier control credit</span><strong class="numeric" data-ap-total aria-live="polite">0.00 AFN</strong></div>
        <label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I reviewed the supplier invoice, goods/services, duplicate risk and the allocation basis.</span></label>
    </div>
    <footer class="finance-form-footer"><p><?=icon('shield')?> No liability is posted until independent journal approval.</p><div><a class="button" href="/accounting/payables">Cancel</a><button type="submit" class="button primary" data-save-button>Prepare supplier bill</button></div></footer>
</form>
