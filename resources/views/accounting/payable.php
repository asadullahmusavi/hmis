<?php use App\Support\AccountingView as FV; ?>
<div class="finance-paper-toolbar"><a class="back-link" href="/accounting/payables">← Supplier bill register</a><button type="button" class="button" data-print><?=icon('print')?>Print / Save as PDF</button></div>
<section class="panel finance-paper">
    <header class="finance-paper-heading"><div><div class="finance-paper-brand"><?=icon('cross')?> SEHAT HMIS</div><h2>Supplier bill working paper</h2><p><?=e($bill['document_number'])?></p></div><div class="paper-status"><?=FV::state($bill['status'])?><strong>AP-<?=$bill['id']?></strong><small>AFN · <?=e($bill['bill_date'])?></small></div></header>
    <dl class="finance-paper-meta"><div><dt>Supplier</dt><dd><?=e($bill['supplier_name'])?></dd></div><div><dt>Invoice reference</dt><dd><?=e($bill['document_number'])?></dd></div><div><dt>Bill date</dt><dd><?=e($bill['bill_date'])?></dd></div><div><dt>Due date</dt><dd><?=e($bill['due_date'])?></dd></div><div><dt>Accounting voucher</dt><dd><a class="table-link" href="/accounting/journals/<?=$bill['journal_id']?>"><?=e($bill['voucher_number'])?></a></dd></div><div class="paper-wide"><dt>Description</dt><dd><?=e($bill['description'])?></dd></div></dl>
    <div class="table-scroll"><table class="finance-table paper-table"><thead><tr><th scope="col">Account / allocation</th><th scope="col">Department</th><th scope="col" class="money-cell">Debit AFN</th><th scope="col" class="money-cell">Credit AFN</th></tr></thead><tbody>
    <?php foreach($bill['lines'] as $line): ?><tr><td><?=e($line['code'].' · '.$line['account_name'])?><small class="cell-sub"><?=e($line['memo']??'')?></small></td><td><?=e($line['department_name']??'Unallocated')?></td><td class="money-cell numeric"><?=e($fmt($line['debit_minor']))?></td><td class="money-cell numeric"><?=e($fmt($line['credit_minor']))?></td></tr><?php endforeach; ?>
    </tbody><tfoot><tr><th colspan="2">Bill total</th><th class="money-cell"><?=e($fmt($bill['amount']))?></th><th class="money-cell"><?=e($fmt($bill['amount']))?></th></tr></tfoot></table></div>
    <div class="finance-paper-section"><h3>Allocated payment vouchers</h3><div class="table-scroll"><table class="finance-table"><thead><tr><th>Payment reference</th><th>Date</th><th>Voucher</th><th class="money-cell">Amount</th><th>Status</th></tr></thead><tbody>
    <?php foreach($bill['payments'] as $payment): ?><tr><td><?=e($payment['external_reference'])?></td><td><?=e($payment['journal_date'])?></td><td><a class="table-link" href="/accounting/journals/<?=$payment['journal_id']?>"><?=e($payment['number'])?></a></td><td class="money-cell numeric"><?=e($fmt($payment['amount_minor']))?></td><td><?=FV::state($payment['status'])?></td></tr><?php endforeach; ?>
    <?php if(!$bill['payments']): ?><tr><td colspan="5" class="empty-cell">No allocated payment vouchers.</td></tr><?php endif; ?>
    </tbody></table></div></div>
    <div class="finance-source-total"><span>Posted payments / outstanding liability</span><strong class="numeric"><?=e($fmt($bill['paid']))?> / <?=$bill['status']==='posted'?e($fmt($bill['balance'])):'—'?> AFN</strong></div>
    <p class="finance-paper-foot">Internal supplier subledger · Only posted vouchers affect balances.</p>
</section>
<?php if($bill['status']==='posted'&&$bill['balance']>0&&$canPrepare): ?>
<section class="panel finance-panel no-print"><header class="finance-panel-heading"><div><h2>Prepare a supplier payment</h2><p>Allocate an actual payment to this posted bill. Review concurrent settlements before posting.</p></div></header>
<form method="post" action="/accounting/payables/<?=$bill['id']?>/payment" class="finance-form stack-form">
    <?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
    <div class="finance-field-grid">
        <div class="field"><label for="ap-pay-date">Payment posting date</label><input id="ap-pay-date" name="journal_date" type="date" value="<?=e($oldValue('journal_date',date('Y-m-d')))?>" required></div>
        <div class="field"><label for="ap-pay-amount">Amount (AFN)</label><input id="ap-pay-amount" name="amount" value="<?=e($oldValue('amount'))?>" maxlength="12" inputmode="decimal" required></div>
        <div class="field"><label for="ap-pay-cash">Cash or bank account</label><select id="ap-pay-cash" name="cash_account_id" required><?=FV::accounts($cashAccounts,$oldValue('cash_account_id'))?></select></div>
        <div class="field"><label for="ap-pay-class">Cash-flow class</label><select id="ap-pay-class" name="cash_class" required><?=FV::choices(['operating'=>'Operating','investing'=>'Investing','financing'=>'Financing'],$oldValue('cash_class','operating'))?></select></div>
        <div class="field span-two"><label for="ap-pay-reference">External payment reference</label><input id="ap-pay-reference" name="reference" maxlength="150" value="<?=e($oldValue('reference'))?>" required></div>
        <div class="field span-two"><label for="ap-pay-evidence">Payment evidence and allocation rationale</label><textarea id="ap-pay-evidence" name="evidence" maxlength="4000" rows="3" required><?=e($oldValue('evidence'))?></textarea></div>
    </div>
    <label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I reviewed the actual supplier payment and its allocation to this bill.</span></label><button type="submit" class="button primary" data-save-button>Prepare payment voucher</button>
</form></section>
<?php endif; ?>
