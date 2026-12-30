<?php use App\Support\AccountingView as FV; ?>
<div class="finance-paper-toolbar"><a class="back-link" href="/accounting/reconciliations">← Reconciliation register</a><button type="button" class="button" data-print><?=icon('print')?>Print paper / Save as PDF</button></div>
<?php if($reconciliation['changed_since_preparation']): ?><div class="notice warning">The book balance has changed since this paper was prepared. The historic paper remains unchanged. Prepare a fresh reconciliation before relying on it.</div><?php endif; ?>
<section class="panel finance-paper">
    <header class="finance-paper-heading"><div><div class="finance-paper-brand"><?=icon('cross')?> SEHAT HMIS</div><h2>Cash and bank reconciliation</h2><p><?=e($reconciliation['code'].' · '.$reconciliation['account_name'])?></p></div><div class="paper-status"><?=FV::state($reconciliation['status'])?><strong>REC-<?=$reconciliation['id']?></strong><small><?=e($reconciliation['as_of'])?></small></div></header>
    <dl class="finance-paper-meta"><div><dt>Statement reference</dt><dd><?=e($reconciliation['statement_reference'])?></dd></div><div><dt>As of</dt><dd><?=e($reconciliation['as_of'])?></dd></div><div><dt>Prepared by</dt><dd><?=e($reconciliation['prepared_name'])?></dd></div><div><dt>Reviewed by</dt><dd><?=e($reconciliation['approved_name']??'Not approved')?></dd></div></dl>
    <div class="table-scroll"><table class="finance-table paper-table"><thead><tr><th scope="col">Reconciliation item</th><th scope="col">Reference / explanation</th><th scope="col" class="money-cell">AFN</th></tr></thead><tbody>
        <tr><td>External statement balance</td><td><?=e($reconciliation['statement_reference'])?></td><td class="money-cell numeric"><?=e($fmt($reconciliation['statement_minor']))?></td></tr>
        <?php foreach($reconciliation['items'] as $item): ?><tr><td><?=e(ucwords(str_replace('_',' ',$item['kind'])))?></td><td><?=e($item['reference'])?><small class="cell-sub"><?=e($item['description'])?></small></td><td class="money-cell numeric"><?=e($fmt($item['amount_minor']))?></td></tr><?php endforeach; ?>
        <tr class="paper-row-subtotal"><td colspan="2">Adjusted statement balance</td><td class="money-cell numeric"><?=e($fmt($reconciliation['adjusted_statement']))?></td></tr>
        <tr><td colspan="2">Book balance at preparation</td><td class="money-cell numeric"><?=e($fmt($reconciliation['book_minor']))?></td></tr>
        <tr class="paper-row-check"><td colspan="2">Unreconciled difference</td><td class="money-cell numeric"><?=e($fmt($reconciliation['difference']))?></td></tr>
        <tr><td colspan="2">Current book balance at the same date</td><td class="money-cell numeric"><?=e($fmt($reconciliation['current_book']))?></td></tr>
    </tbody></table></div>
    <div class="finance-paper-section"><h3>Evidence</h3><p><?=nl2br(e($reconciliation['note']))?></p></div>
    <div class="finance-signatures"><div><span>Prepared</span><strong><?=e($reconciliation['prepared_name'])?></strong><small><?=e($reconciliation['prepared_at'])?></small></div><div><span>Independent review</span><strong><?=e($reconciliation['approved_name']??'Pending review')?></strong><small><?=e($reconciliation['approved_at']??'')?></small></div></div>
    <p class="finance-paper-foot">Internal reconciliation paper · Does not itself post any bank adjustment.</p>
</section>
<?php if($reconciliation['status']==='draft'): ?>
<section class="panel finance-panel no-print"><header class="finance-panel-heading"><div><h2>Review reconciliation</h2><p>Approval requires independent review, a zero difference and an unchanged book balance.</p></div></header>
    <div class="finance-form">
        <?php if($canPost&&(int)$reconciliation['prepared_by']!==$actorId): ?><form method="post" class="stack-form" action="/accounting/reconciliations/<?=$reconciliation['id']?>/approve"><?=csrf()?><label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I independently reviewed the statement, outstanding items and book balance.</span></label><button type="submit" class="button primary">Approve reconciliation</button></form><?php endif; ?>
        <?php if($canPrepare&&((int)$reconciliation['prepared_by']===$actorId||$canPost)): ?><form method="post" class="inline-review" action="/accounting/reconciliations/<?=$reconciliation['id']?>/void"><?=csrf()?><input type="hidden" name="confirm" value="1"><button type="submit" class="button" data-confirm="Void this unapproved reconciliation?">Void draft</button></form><?php endif; ?>
    </div>
</section>
<?php endif; ?>
