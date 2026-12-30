<?php use App\Support\AccountingView as FV; ?>
<div class="finance-split">
    <section class="panel finance-panel">
        <header class="finance-panel-heading"><div><h2>Accounting calendar</h2><p>Posting dates must belong to a unique, open accounting period.</p></div><button type="button" class="button compact" data-print><?=icon('print')?>Print register</button></header>
        <div class="finance-period-list">
            <?php foreach($periods as $period): ?>
                <article class="finance-period">
                    <div class="finance-period-top"><span class="icon-tile soft"><?=icon('calendar')?></span><div><h3><?=e($period['label'])?></h3><p><?=e($period['starts_on'])?> through <?=e($period['ends_on'])?></p></div><?=FV::state($period['status'])?></div>
                    <?php if($period['status']==='closed'): ?><div class="finance-closed-note"><strong>Closed <?=e($period['closed_at'])?></strong><p><?=nl2br(e($period['close_note']))?></p></div>
                    <?php elseif($canClose): ?>
                        <details class="finance-disclosure"><summary>Review period-close checklist <?=icon('chevron')?></summary>
                            <form method="post" action="/accounting/periods/<?=$period['id']?>/close" class="stack-form finance-close-form">
                                <?=csrf()?>
                                <div class="finance-checklist">
                                    <p><?=icon('check')?> Review opening balances and source coverage.</p>
                                    <p><?=icon('check')?> Complete cash, receivable and inventory reconciliation.</p>
                                    <p><?=icon('check')?> Review accruals, prepayments, impairment and depreciation.</p>
                                    <p><?=icon('check')?> Resolve draft vouchers and budget revisions.</p>
                                    <p><?=icon('check')?> Review financial statements and disclosure notes.</p>
                                </div>
                                <div class="field"><label>Close review and supporting evidence<textarea name="close_note" required maxlength="4000" rows="4"><?=e($oldValue('close_note'))?></textarea></label></div>
                                <label class="checkbox-label"><input type="checkbox" name="confirm" value="1" required><span>I completed the checklist and understand that this ledger period cannot be reopened in this release.</span></label>
                                <button class="button danger-outline" type="submit" data-confirm="Close this accounting period?"><?=icon('shield')?>Close period</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php if(!$periods): ?><div class="empty-state"><h3>No accounting periods</h3><p>Create the first period before preparing financial journals.</p></div><?php endif; ?>
        </div>
    </section>
    <?php if($canAdmin): ?><section class="panel finance-panel finance-side-form">
        <header class="finance-panel-heading"><div><h2>Create accounting period</h2><p>Choose non-overlapping dates.</p></div></header>
        <form method="post" action="/accounting/periods" class="finance-form stack-form">
            <?=csrf()?>
            <div class="field"><label for="period-label">Period label</label><input id="period-label" name="label" required maxlength="40" value="<?=e($oldValue('label',date('F Y')))?>"></div>
            <div class="field"><label for="period-from">Start date</label><input id="period-from" name="starts_on" type="date" value="<?=e($oldValue('starts_on',date('Y-m-01')))?>" required></div>
            <div class="field"><label for="period-to">End date</label><input id="period-to" name="ends_on" type="date" value="<?=e($oldValue('ends_on',date('Y-m-t')))?>" required></div>
            <p class="muted">Monthly periods are recommended for timely control. Set the earliest period to match the reviewed opening ledger date.</p>
            <button class="button primary full">Create period</button>
        </form>
    </section><?php endif; ?>
</div>
