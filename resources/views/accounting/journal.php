<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<div class="finance-paper-toolbar"><a class="back-link" href="/accounting/journals">← Journal register</a><button type="button" class="button" data-print><?=icon('print')?>Print voucher / Save as PDF</button></div>
<section class="panel finance-paper">
    <header class="finance-paper-heading">
        <div><div class="finance-paper-brand"><?=icon('cross')?> SEHAT HMIS</div><h2>Journal voucher</h2><p><?=e($journal['number'])?></p></div>
        <div class="paper-status"><?=FV::state($journal['status'])?><strong><?=e(ucwords(str_replace('_',' ',$journal['kind'])))?></strong><small>AFN · <?=e($journal['journal_date'])?></small></div>
    </header>
    <dl class="finance-paper-meta">
        <div><dt>Posting date</dt><dd><?=e($journal['journal_date'])?></dd></div><div><dt>Accounting period</dt><dd><?=e($journal['period_label'])?></dd></div>
        <div><dt>Prepared by</dt><dd><?=e($journal['prepared_name'])?></dd></div><div><dt>Prepared at</dt><dd><?=e($journal['prepared_at'])?></dd></div>
        <div><dt>Reference</dt><dd><?=e($journal['reference']??'—')?></dd></div><div><dt>Posted by</dt><dd><?=e($journal['posted_name']??'Not posted')?></dd></div>
        <div class="paper-wide"><dt>Description</dt><dd><?=e($journal['description'])?></dd></div>
    </dl>
    <?php
    $debits=$credits=0;
    foreach($journal['lines'] as $line){$debits+=(int)$line['debit_minor'];$credits+=(int)$line['credit_minor'];}
    ?>
    <div class="table-scroll"><table class="finance-table paper-table"><thead><tr><th scope="col">Line</th><th scope="col">Account</th><th scope="col">Department</th><th scope="col">Cash class</th><th scope="col" class="money-cell">Debit</th><th scope="col" class="money-cell">Credit</th></tr></thead><tbody>
        <?php foreach($journal['lines'] as $line): ?><tr><td><?=$line['line_no']?></td><td><strong><?=e($line['code'].' · '.$line['account_name'])?></strong><?php if($line['memo']): ?><small class="cell-sub"><?=e($line['memo'])?></small><?php endif; ?></td><td><?=e($line['department_name']??'Unallocated')?></td><td><?=e($line['cash_class']??'—')?></td><td class="money-cell numeric"><?=e($fmt($line['debit_minor']))?></td><td class="money-cell numeric"><?=e($fmt($line['credit_minor']))?></td></tr><?php endforeach; ?>
    </tbody><tfoot><tr><th colspan="4">Totals (AFN)</th><th class="money-cell numeric"><?=e($fmt($debits))?></th><th class="money-cell numeric"><?=e($fmt($credits))?></th></tr></tfoot></table></div>
    <div class="finance-paper-section"><h3>Accounting rationale and evidence</h3><p><?=nl2br(e($journal['evidence']))?></p></div>
    <?php if($journal['review_note']): ?><div class="finance-paper-section"><h3>Review record</h3><p><?=nl2br(e($journal['review_note']))?></p><p class="muted"><?=e($journal['posted_at']??$journal['voided_at']??'')?></p></div><?php endif; ?>
    <?php if($journal['source_key']||$journal['invoice_id']||$journal['payment_id']||$journal['expense_id']): ?>
        <div class="finance-paper-section"><h3>Source document</h3><?php foreach(['invoice','payment','expense'] as $type): if(!empty($journal[$type.'_id'])): ?><a class="text-link" href="/accounting/sources/<?=$type?>/<?=$journal[$type.'_id']?>"><?=e(ucfirst($type))?> #<?=$journal[$type.'_id']?></a><?php endif;endforeach; ?></div>
    <?php endif; ?>
    <?php if(!empty($journal['payable_link'])): ?><div class="finance-paper-section"><h3>Supplier allocation</h3><a class="text-link" href="/accounting/payables/<?=$journal['payable_link']['bill_id']?>">Supplier bill #<?=$journal['payable_link']['bill_id']?></a></div><?php endif; ?>
    <?php if($journal['reversal_of']): ?><div class="finance-paper-section">Reverses <a class="text-link" href="/accounting/journals/<?=$journal['reversal_of']?>">voucher #<?=$journal['reversal_of']?></a>.</div><?php endif; ?>
    <?php if($journal['reversal']): ?><div class="finance-paper-section">Linked reversal: <a class="text-link" href="/accounting/journals/<?=$journal['reversal']['id']?>"><?=e($journal['reversal']['number'])?></a> · <?=FV::state($journal['reversal']['status'])?></div><?php endif; ?>
    <div class="finance-signatures"><div><span>Prepared by</span><strong><?=e($journal['prepared_name'])?></strong></div><div><span>Reviewed / posted by</span><strong><?=e($journal['posted_name']??'Pending independent review')?></strong></div></div>
    <p class="finance-paper-foot">Internal journal voucher · <?=e(strtoupper($journal['status']))?> · A draft is not an accounting posting.</p>
</section>
<?php if($journal['status']==='draft'): ?>
    <div class="finance-review-grid">
        <?php if($canPost&&(int)$journal['prepared_by']!==$actorId): ?>
        <section class="panel finance-panel"><header class="finance-panel-heading"><div><h2>Independent review</h2><p>Confirm the date, evidence, accounts and classification.</p></div></header>
            <form method="post" action="/accounting/journals/<?=$journal['id']?>/post" class="finance-form stack-form"><?=csrf()?>
                <div class="field"><label for="post-note">Review conclusion</label><textarea id="post-note" name="review_note" maxlength="4000" rows="3" required><?=e($oldValue('review_note'))?></textarea></div>
                <label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I independently reviewed the supporting evidence and approve this posting.</span></label>
                <button type="submit" class="button primary" data-save-button><?=icon('check')?>Post journal</button>
            </form>
        </section>
        <?php else: ?><section class="panel finance-panel finance-form"><h2>Awaiting independent review</h2><p class="muted">A different authorized finance reviewer must post this draft. Preparation does not change any financial balance.</p></section><?php endif; ?>
        <?php if($canPrepare&&((int)$journal['prepared_by']===$actorId||$canPost)): ?>
        <section class="panel finance-panel"><header class="finance-panel-heading"><div><h2>Void an unposted draft</h2><p>Retain the original evidence and cancellation trail.</p></div></header>
            <form method="post" action="/accounting/journals/<?=$journal['id']?>/void" class="finance-form stack-form"><?=csrf()?>
                <div class="field"><label for="void-note">Reason for voiding</label><textarea id="void-note" name="review_note" maxlength="4000" rows="3" required></textarea></div>
                <label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>Void this draft without posting.</span></label><button class="button danger-outline" type="submit">Void draft</button>
            </form>
        </section>
        <?php endif; ?>
    </div>
<?php elseif($journal['status']==='posted'&&$journal['kind']==='manual'&&!$journal['reversal']&&$canPrepare): ?>
    <section class="panel finance-panel no-print"><header class="finance-panel-heading"><div><h2>Prepare an exact reversal</h2><p>The original journal remains posted. A new opposite-entry voucher requires independent review.</p></div></header>
        <form method="post" action="/accounting/journals/<?=$journal['id']?>/reverse" class="finance-form stack-form">
            <?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
            <div class="field"><label for="reverse-date">Reversal posting date</label><input id="reverse-date" type="date" name="journal_date" value="<?=e($oldValue('journal_date',date('Y-m-d')))?>" required></div>
            <div class="field"><label for="reverse-reason">Reason and evidence</label><textarea id="reverse-reason" name="evidence" maxlength="4000" rows="3" required><?=e($oldValue('evidence'))?></textarea></div><button class="button" type="submit">Prepare reversal</button>
        </form>
    </section>
<?php endif; ?>
