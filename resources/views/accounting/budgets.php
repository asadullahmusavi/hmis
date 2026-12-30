<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<div class="finance-split">
    <section class="panel finance-panel">
        <header class="finance-panel-heading"><div><h2>Budget revisions</h2><p>Latest independently approved revision is used for actual comparison.</p></div><a class="button compact" href="/accounting/reports/budget">Budget vs actual</a></header>
        <div class="table-scroll"><table class="finance-table"><thead><tr><th scope="col">Period / account</th><th scope="col" class="money-cell">Budget AFN</th><th scope="col">Preparer / reviewer</th><th scope="col">Status</th><th scope="col">Review</th></tr></thead><tbody>
        <?php foreach($budgets as $budget): ?><tr id="budget-<?=$budget['id']?>">
            <td><strong><?=e($budget['period_label'])?></strong><small class="cell-sub"><?=e($budget['code'].' · '.$budget['account_name'])?></small><small class="cell-sub"><?=e($budget['note'])?></small></td>
            <td class="money-cell numeric"><?=e($fmt($budget['amount_minor']))?></td>
            <td><?=e($budget['prepared_name'])?><small class="cell-sub"><?=e($budget['approved_name']??'Not approved')?></small></td><td><?=FV::state($budget['status'])?></td>
            <td><?php if($budget['status']==='draft'): ?>
                <?php if($canPost&&(int)$budget['prepared_by']!==$actorId): ?><form class="inline-review" method="post" action="/accounting/budgets/<?=$budget['id']?>/approve"><?=csrf()?><input type="hidden" name="confirm" value="1"><button type="submit" class="button compact primary" data-confirm="Independently approve this budget revision?">Approve</button></form><?php endif; ?>
                <?php if($canPrepare&&((int)$budget['prepared_by']===$actorId||$canPost)): ?><form class="inline-review" method="post" action="/accounting/budgets/<?=$budget['id']?>/void"><?=csrf()?><input type="hidden" name="confirm" value="1"><button type="submit" class="button compact" data-confirm="Void the unapproved budget revision?">Void</button></form><?php endif; ?>
            <?php else: ?>—<?php endif; ?></td>
        </tr><?php endforeach; ?>
        <?php if(!$budgets): ?><tr><td colspan="5" class="empty-cell">No budget revisions prepared.</td></tr><?php endif; ?>
        </tbody></table></div>
    </section>
    <?php if($canPrepare): ?><section class="panel finance-panel finance-side-form">
        <header class="finance-panel-heading"><div><h2>Prepare budget revision</h2><p>Amounts represent the full selected period.</p></div></header>
        <form method="post" action="/accounting/budgets" class="finance-form stack-form">
            <?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
            <div class="field"><label for="budget-period">Period</label><select id="budget-period" name="period_id" required><?=FV::periods($periods,$oldValue('period_id'),true)?></select></div>
            <div class="field"><label for="budget-account">Income or expense account</label><select id="budget-account" name="account_id" required><?=FV::accounts($accounts,$oldValue('account_id'),fn($a)=>FI::isPerformance($a['section']))?></select></div>
            <div class="field"><label for="budget-amount">Budget amount (AFN)</label><input id="budget-amount" name="amount" type="text" inputmode="decimal" value="<?=e($oldValue('amount'))?>" required maxlength="12" placeholder="0.00"></div>
            <div class="field"><label for="budget-note">Basis and rationale</label><textarea id="budget-note" name="note" maxlength="500" rows="4" required><?=e($oldValue('note'))?></textarea></div>
            <button type="submit" class="button primary full">Prepare revision</button>
        </form>
    </section><?php endif; ?>
</div>
