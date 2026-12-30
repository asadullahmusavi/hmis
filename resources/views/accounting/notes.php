<?php use App\Support\AccountingView as FV; ?>
<div class="finance-split">
    <section class="panel finance-panel">
        <header class="finance-panel-heading"><div><h2>Accounting working papers</h2><p>Append-only evidence and disclosure notes by period.</p></div><a class="button compact" href="/accounting/reports/notes">Print report</a></header>
        <div class="finance-notes-list">
            <?php foreach($notes as $note): ?>
                <article class="finance-note"><span class="badge blue"><?=e($note['period_label'])?></span><h3><?=e($note['topic'])?></h3><p><?=nl2br(e($note['body']))?></p><small><?=e($note['prepared_name'])?> · <?=e($note['prepared_at'])?></small></article>
            <?php endforeach; ?>
            <?php if(!$notes): ?><div class="empty-state"><h3>No working papers yet</h3><p>Document accounting judgments, evidence and unresolved issues.</p></div><?php endif; ?>
        </div>
    </section>
    <?php if($canPrepare): ?><section class="panel finance-panel finance-side-form"><header class="finance-panel-heading"><div><h2>Append a working paper</h2><p>Earlier notes are preserved.</p></div></header>
        <form method="post" action="/accounting/notes" class="finance-form stack-form"><?=csrf()?><input type="hidden" name="_request_key" value="<?=e($requestKey)?>">
            <div class="field"><label for="note-period">Accounting period</label><select id="note-period" name="period_id" required><?=FV::periods($periods,$oldValue('period_id'),true)?></select></div>
            <div class="field"><label for="note-topic">Topic</label><input id="note-topic" name="topic" maxlength="80" value="<?=e($oldValue('topic'))?>" placeholder="e.g. Revenue recognition policy" required></div>
            <div class="field"><label for="note-body">Working paper and references</label><textarea id="note-body" name="body" maxlength="12000" rows="9" required><?=e($oldValue('body'))?></textarea></div>
            <p class="muted">Do not record passwords, complete bank account details or clinical patient information here.</p><button type="submit" class="button primary full">Append paper</button>
        </form>
    </section><?php endif; ?>
</div>
