<section class="page-heading module-heading"><div class="module-heading-main"><span class="module-page-icon"><?=icon('assistant')?></span><div><h1>HMIS AI</h1><p><?=e(t('Local report assistant'))?></p></div></div><div class="heading-actions"><a class="button" href="/dashboard"><?=e(t('Back'))?> <?=icon('arrow')?></a></div></section>
<section class="panel assistant-full-page">
    <?php $assistantFormId='assistant-page'; require ROOT.'/resources/views/partials/report-assistant-form.php'; ?>
</section>
