<section class="page-heading"><div><div class="eyebrow">YOUR WORKSPACE</div><h1><?=e(t('My account'))?></h1><p><?=e($user['name'])?> · <?=e($user['email'])?> · <?=e($user['role'])?></p></div></section><?php if((int)$user['must_change_password']):?><div class="notice warning">Set your own password before using the workspace. Your temporary password cannot remain in use.</div><?php endif;?><section class="panel narrow-panel"><div class="panel-heading"><div><h2>Change password</h2><p>Updating your password invalidates your other sessions.</p></div><?=icon('shield')?></div><form method="post" action="/account/password" class="stack-form padded-form"><?=csrf()?><?php foreach(['current_password'=>'Current password','password'=>'New password','password_confirmation'=>'Confirm new password'] as $name=>$label):?><div class="field"><label for="<?=e($name)?>"><?=e($label)?></label><div class="password-wrap"><input id="<?=e($name)?>" name="<?=e($name)?>" type="password" required <?=$name==='current_password'?'':'minlength="12" maxlength="72"'?> autocomplete="<?=$name==='current_password'?'current-password':'new-password'?>"><button type="button" data-password-toggle="<?=e($name)?>" aria-label="<?=e(t('Show password'))?>" hidden><?=e(t('Show'))?></button></div></div><?php endforeach;?><p class="muted small">Use a unique passphrase of at least 12 characters, within 72 bytes.</p><button class="button primary">Save new password</button></form></section>

<?php if(!(int)$user['must_change_password']): ?>
<section class="panel reference-appearance" id="appearance" aria-labelledby="appearance-title">
    <header class="panel-heading"><div><h2 id="appearance-title"><?=e(t('Appearance settings'))?></h2><p><?=e(t('Choose the appearance of your workspace. Clinical records and status meanings do not change.'))?></p></div><?=icon('settings')?></header>
    <fieldset data-theme-selector hidden class="theme-options" data-saved="<?=e(t('Theme applied and saved on this browser.'))?>" data-unavailable="<?=e(t('Theme applied for this page. Browser storage is unavailable.'))?>">
        <legend><?=e(t('Theme'))?></legend>
        <label class="theme-option">
            <input type="radio" name="workspace-theme" value="reference" checked>
            <span class="theme-option-preview theme-preview-reference" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
            <span class="theme-option-name"><?=e(t('Clinical Glass'))?> <small><?=e(t('Default'))?></small></span>
            <span class="theme-option-description"><?=e(t('Original mint and ice-blue workspace.'))?></span>
        </label>
        <label class="theme-option">
            <input type="radio" name="workspace-theme" value="mediflex">
            <span class="theme-option-preview theme-preview-mediflex" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
            <span class="theme-option-name"><?=e(t('MediFlex Concept'))?></span>
            <span class="theme-option-description"><?=e(t('Soft glass surfaces and luminous blue controls inspired by the reference.'))?></span>
        </label>
        <p class="theme-preference-note"><?=e(t('This display preference is saved on this browser, not in patient records.'))?></p>
        <p class="theme-preference-status" data-theme-status role="status"></p>
    </fieldset>
    <noscript><p class="panel-note"><?=e(t('Enable JavaScript to change the theme. The default theme is active.'))?></p></noscript>
</section>
<?php endif; ?>
