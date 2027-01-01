<dialog class="assistant-dialog no-print" id="hmis-assistant" data-assistant-dialog aria-labelledby="assistant-dialog-title">
    <header class="assistant-dialog-header">
        <span class="assistant-brand-icon"><?=icon('assistant')?></span>
        <div><h2 id="assistant-dialog-title">HMIS AI</h2><p><?=e(t('Local report assistant'))?></p></div>
        <span class="assistant-local"><?=icon('shield')?><?=e(t('Local'))?></span>
        <button type="button" class="icon-button assistant-close" data-assistant-close aria-label="<?=e(t('Close'))?>">×</button>
    </header>
    <div class="assistant-dialog-body" data-assistant-scroll>
        <?php $assistantFormId='assistant-dialog';$assistantReport=null;$assistantError='';$assistantQuery='';require ROOT.'/resources/views/partials/report-assistant-form.php'; ?>
    </div>
    <footer class="assistant-dialog-footer"><span><?=icon('shield')?><?=e(t('No patient identifiers are included in these reports.'))?></span><a href="/assistant" class="text-link"><?=e(t('Open full page'))?> <?=icon('arrow')?></a></footer>
</dialog>
