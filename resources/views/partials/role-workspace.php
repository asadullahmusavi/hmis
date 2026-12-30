<section class="role-workspace" aria-labelledby="role-workspace-title">
    <div class="role-workspace-header">
        <div>
            <span class="eyebrow"><?=e(t('Your workspace'))?></span>
            <h2 id="role-workspace-title"><?=e(t($workspace['title']))?></h2>
            <p><?=e(t($workspace['description']))?></p>
        </div>
        <div class="heading-actions">
            <?php if($workspace['canViewBeds']): ?><a class="button" href="/bed-board"><?=icon('bed')?><?=e(t('Bed board'))?></a><?php endif; ?>
            <a class="button" href="/workspace"><?=icon('grid')?><?=e(t('Module directory'))?></a>
        </div>
    </div>
    <?php if($workspace['tasks']): ?>
        <div class="role-task-grid">
            <?php foreach($workspace['tasks'] as $task): ?>
                <a class="role-task" href="<?=e($task['url'])?>">
                    <div class="role-task-top"><span class="icon-tile soft"><?=icon($task['icon'])?></span><span class="numeric"><?=number_format($task['count'])?></span></div>
                    <strong><?=e(t($task['label']))?></strong>
                    <small><?=e(t($task['module']))?> <?=icon('arrow')?></small>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="role-workspace-foot"><?=e(t('Counts reflect recorded workflow status, not clinical urgency.'))?></p>
    <?php endif; ?>
</section>
