<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<div class="finance-paper-toolbar"><a class="back-link" href="/accounting/sources?type=<?=e($source['type'])?>">← Source register</a><button type="button" class="button" data-print><?=icon('print')?>Print source paper</button></div>
<section class="panel finance-paper">
    <header class="finance-paper-heading">
        <div><div class="finance-paper-brand"><?=icon('cross')?> SEHAT HMIS</div><h2><?=e(match($source['type']){'invoice'=>'Patient invoice','payment'=>'Patient receipt',default=>'Expense voucher'})?></h2><p><?=e($source['source_label'])?></p></div>
        <div class="paper-status"><?=$source['journal']?FV::state($source['journal']['status']):'<span class="badge amber">Unposted</span>'?><strong><?=e($fmt($source['source_amount']))?> AFN</strong><small><?=e($source['source_date'])?></small></div>
    </header>
    <dl class="finance-paper-meta">
        <div><dt>Source ID</dt><dd>#<?=$source['id']?></dd></div><div><dt>Document date</dt><dd><?=e($source['source_date'])?></dd></div>
        <?php if($source['type']==='invoice'): ?>
            <div><dt>Operational invoice status</dt><dd><?=e(ucfirst($source['status']))?></dd></div><div><dt>Patient record ID</dt><dd>#<?=$source['patient_id']?></dd></div>
            <div><dt>Subtotal</dt><dd><?=e($fmt($source['subtotal_minor']))?> AFN</dd></div><div><dt>Discount</dt><dd><?=e($fmt($source['discount_minor']))?> AFN</dd></div>
        <?php elseif($source['type']==='payment'): ?>
            <div><dt>Related invoice</dt><dd><?php if($invoice): ?><a class="text-link" href="/accounting/sources/invoice/<?=$invoice['id']?>"><?=e($invoice['number'])?></a><?php else: ?>—<?php endif; ?></dd></div>
            <div><dt>Method</dt><dd><?=e(ucwords(str_replace('_',' ',$source['method'])))?></dd></div>
            <div><dt>Payment reference</dt><dd><?=e($source['reference']??'—')?></dd></div>
        <?php else: ?>
            <div><dt>Expense category</dt><dd><?=e(ucwords(str_replace('_',' ',$source['category'])))?></dd></div><div><dt>Reference</dt><dd><?=e($source['reference']??'—')?></dd></div>
            <div class="paper-wide"><dt>Description</dt><dd><?=e($source['description'])?></dd></div>
        <?php endif; ?>
    </dl>
    <?php if($source['type']==='invoice'): ?><div class="table-scroll"><table class="finance-table paper-table"><thead><tr><th scope="col">Service description</th><th scope="col">Quantity</th><th scope="col" class="money-cell">Unit price</th><th scope="col" class="money-cell">Total</th></tr></thead><tbody>
        <?php foreach($items as $item): ?><tr><td><?=e($item['description'])?></td><td><?=e($item['quantity'])?></td><td class="money-cell numeric"><?=e($fmt($item['unit_price_minor']))?></td><td class="money-cell numeric"><?=e($fmt($item['total_minor']))?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php endif; ?>
    <div class="finance-source-total"><span>Document total</span><strong class="numeric"><?=e($fmt($source['source_amount']))?> AFN</strong></div>
    <?php if($source['journal']): ?><div class="finance-paper-section"><h3>Accounting voucher</h3><a class="text-link" href="/accounting/journals/<?=$source['journal']['id']?>"><?=e($source['journal']['number'])?></a> · <?=FV::state($source['journal']['status'])?></div><?php endif; ?>
    <p class="finance-paper-foot">Operational source document · Internal review copy · This is not evidence of independent accounting approval.</p>
</section>
<?php if(!$source['journal']&&$canPrepare): ?>
<section class="panel finance-panel no-print">
    <header class="finance-panel-heading"><div><h2>Prepare accounting voucher</h2><p>Posting date is the original document date. Review the selected accounting treatment.</p></div><?=icon('file')?></header>
    <form method="post" action="/accounting/sources/<?=e($source['type'])?>/<?=$source['id']?>/prepare" class="finance-form stack-form" data-source-form>
        <?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
        <?php if($source['type']==='invoice'): ?>
            <div class="notice info">Debit patient receivables. Credit earned service revenue only when the relevant service has been delivered, or credit deferred revenue when recognition is not yet appropriate.</div>
            <div class="finance-field-grid">
                <div class="field"><label for="revenue-treatment">Recognition treatment</label><select id="revenue-treatment" name="treatment" required><?=FV::choices(['earned'=>'Earned service revenue','deferred'=>'Deferred revenue / service obligation'],$oldValue('treatment'))?></select></div>
                <div class="field"><label for="revenue-account">Service revenue account</label><select id="revenue-account" name="revenue_code"><?=FV::choices(['4000'=>'4000 · Hospital services','4010'=>'4010 · Outpatient','4020'=>'4020 · Inpatient','4030'=>'4030 · Laboratory','4040'=>'4040 · Radiology','4050'=>'4050 · Pharmacy','4060'=>'4060 · Surgery','4070'=>'4070 · Maternity'],$oldValue('revenue_code','4000'),'For earned revenue')?></select></div>
            </div>
        <?php elseif($source['type']==='payment'): ?>
            <div class="notice info">Debit the mapped cash account and credit patient receivables. The related invoice must already be posted. Review the receipt, settlement account and actual payment evidence.</div>
            <dl class="finance-paper-meta compact-meta"><div><dt>Debit account</dt><dd><?=e(match($source['method']){'cash'=>'1000 · Cash on hand','bank_transfer'=>'1010 · Bank operating account','mobile_money'=>'1020 · Mobile money clearing',default=>'Unmapped'})?></dd></div><div><dt>Credit account</dt><dd>1100 · Patient receivables control</dd></div></dl>
        <?php else: ?>
            <div class="notice info">Choose the expense classification and actual settlement. Do not assume the operational expense record proves a cash payment or an outstanding supplier balance.</div>
            <div class="finance-field-grid">
                <div class="field"><label for="source-expense">Expense account</label><select id="source-expense" name="expense_account_id" required><?=FV::accounts($accounts,$oldValue('expense_account_id'),fn($a)=>FI::isExpense($a['section']))?></select></div>
                <div class="field"><label for="source-settlement">Settlement treatment</label><select id="source-settlement" name="settlement" required><?=FV::choices(['cash'=>'Paid in cash','bank'=>'Paid from bank','accrued'=>'Accrued / unpaid expense'],$oldValue('settlement'))?></select></div>
                <div class="field"><label for="source-department">Department / cost centre</label><select id="source-department" name="department_id"><?=FV::departments($departments,$oldValue('department_id'))?></select></div>
                <div class="field"><label for="source-cash-class">Cash-flow classification</label><select id="source-cash-class" name="cash_class"><?=FV::choices(['operating'=>'Operating','investing'=>'Investing','financing'=>'Financing'],$oldValue('cash_class','operating'),'Not a cash movement')?></select></div>
            </div>
        <?php endif; ?>
        <div class="field"><label for="source-evidence">Evidence and accounting rationale</label><textarea name="evidence" id="source-evidence" rows="4" maxlength="4000" required><?=e($oldValue('evidence'))?></textarea><small>Reference reviewed supporting documents. Do not include clinical notes or passwords.</small></div>
        <label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I reviewed the original source, posting date, amount and accounting treatment.</span></label>
        <button type="submit" class="button primary" data-save-button><?=icon('check')?>Prepare source voucher</button>
    </form>
</section>
<?php endif; ?>
