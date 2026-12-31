<?php
// Display preferences only: native controls, no clinical or account writes.
$themeChoices=[
    ['reference','Clinical Glass','Calm clinical blue and mint on crisp white surfaces.','theme-preview-reference'],
    ['cmyk','CMYK Professional','Deep cyan actions, neutral white panels and controlled process-color accents.','theme-preview-cmyk'],
    ['mediflex','Violet Analytics','Violet actions, cool neutral surfaces and restrained green highlights.','theme-preview-mediflex'],
];
$appearanceGroups=[
    ['Panels and controls',[
        ['panel','Panel style','Choose the surface treatment of cards and workspaces.',['outlined'=>'Outlined','elevated'=>'Elevated','tinted'=>'Tinted']],
        ['corners','Corner style','Adjust the shape of panels and controls.',['soft'=>'Soft corners','sharp'=>'Square corners','rounded'=>'Rounded corners']],
        ['buttons','Button style','Change primary actions without changing their purpose.',['filled'=>'Filled','soft'=>'Soft fill']],
    ]],
    ['Reading and spacing',[
        ['density','Display density','Compact spacing is intended for desktop workstations.',['comfortable'=>'Comfortable','compact'=>'Compact']],
        ['text','Text size','Larger text improves readability without changing recorded values.',['standard'=>'Standard','large'=>'Large']],
        ['contrast','Color contrast','Increase boundaries and text contrast across the workspace.',['standard'=>'Standard','high'=>'High contrast']],
    ]],
    ['Tables and scrolling',[
        ['table','Table rows','Choose alternating row backgrounds or a plain table.',['striped'=>'Striped','plain'=>'Plain']],
        ['scroll','Table scrolling','Choose an independent desktop table or the full page. Mobile uses page scrolling.',['contained'=>'Scrollable table','page'=>'Full page']],
    ]],
];
?>
<section class="panel reference-appearance appearance-studio" id="appearance" aria-labelledby="appearance-title">
    <header class="panel-heading appearance-titlebar">
        <div><span class="eyebrow"><?=e(t('Workspace preferences'))?></span><h2 id="appearance-title"><?=e(t('Appearance settings'))?></h2><p><?=e(t('Choose the appearance of your workspace. Clinical records and status meanings do not change.'))?></p></div>
        <?=icon('settings')?>
    </header>
    <div class="appearance-workbench" data-appearance-settings hidden
         data-saved="<?=e(t('Appearance applied and saved on this browser.'))?>"
         data-unavailable="<?=e(t('Appearance applied for this page. Browser storage is unavailable.'))?>"
         data-reset="<?=e(t('Default appearance restored.'))?>">
        <div class="appearance-editor">
            <fieldset data-theme-selector class="theme-options">
                <legend><?=e(t('Theme'))?></legend>
                <?php foreach($themeChoices as [$value,$label,$description,$preview]): ?>
                    <label class="theme-option">
                        <input type="radio" name="workspace-theme" value="<?=e($value)?>" <?=$value==='reference'?'checked':''?>>
                        <span class="theme-option-preview <?=e($preview)?>" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
                        <span class="theme-option-name"><?=e(t($label))?><?php if($value==='reference'): ?> <small><?=e(t('Default'))?></small><?php endif; ?></span>
                        <span class="theme-option-description"><?=e(t($description))?></span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <?php foreach($appearanceGroups as [$heading,$fields]): ?>
                <fieldset class="appearance-group">
                    <legend><?=e(t($heading))?></legend>
                    <?php foreach($fields as [$key,$label,$help,$choices]): ?>
                    <div class="appearance-setting-row">
                        <div class="appearance-setting-copy"><label for="appearance-<?=e($key)?>"><?=e(t($label))?></label><p id="appearance-help-<?=e($key)?>"><?=e(t($help))?></p></div>
                        <select id="appearance-<?=e($key)?>" data-appearance-key="<?=e($key)?>" aria-describedby="appearance-help-<?=e($key)?>">
                            <?php foreach($choices as $value=>$caption): ?><option value="<?=e($value)?>"><?=e(t($caption))?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <?php endforeach; ?>
                </fieldset>
            <?php endforeach; ?>
        </div>
        <aside class="appearance-preview-column" aria-labelledby="appearance-preview-title">
            <div class="appearance-preview-heading"><h3 id="appearance-preview-title"><?=e(t('Live preview'))?></h3><p><?=e(t('Visual examples only. No patient information.'))?></p></div>
            <div class="appearance-demo" aria-hidden="true">
                <div class="appearance-demo-top"><span class="appearance-demo-brand"><?=icon('cross')?></span><span class="appearance-demo-tab"><?=e(t('Dashboard'))?></span><span class="appearance-demo-tab inactive"><?=e(t('Patients'))?></span></div>
                <div class="panel appearance-demo-panel">
                    <div class="appearance-demo-caption"><?=icon('patients')?> <?=e(t('Sample panel'))?></div>
                    <strong class="appearance-demo-value">128</strong>
                    <p><?=e(t('Example metric'))?></p>
                    <div class="appearance-demo-actions"><span class="appearance-sample-primary"><?=e(t('Primary action'))?></span><span class="appearance-sample-secondary"><?=e(t('Secondary action'))?></span></div>
                </div>
                <div class="panel appearance-demo-panel">
                    <div class="appearance-demo-caption"><?=e(t('Status colors'))?></div>
                    <div class="appearance-demo-badges"><span class="badge green"><?=e(t('Completed'))?></span><span class="badge amber"><?=e(t('Pending'))?></span><span class="badge red"><?=e(t('Critical'))?></span><span class="badge blue"><?=e(t('Information'))?></span></div>
                </div>
                <div class="panel appearance-demo-panel">
                    <div class="appearance-demo-caption"><?=e(t('Table rows'))?></div>
                    <div class="appearance-demo-table"><div><span><?=e(t('Record'))?> 01</span><b>128</b></div><div><span><?=e(t('Record'))?> 02</span><b>64</b></div><div><span><?=e(t('Record'))?> 03</span><b>32</b></div></div>
                </div>
            </div>
            <p class="appearance-privacy"><?=icon('shield')?> <?=e(t('This display preference is saved on this browser, not in patient records.'))?></p>
        </aside>
        <footer class="appearance-actions"><p data-theme-status class="theme-preference-status" role="status" aria-live="polite"></p><button type="button" class="button" data-appearance-reset><?=icon('settings')?><?=e(t('Restore defaults'))?></button></footer>
    </div>
    <noscript><p class="panel-note"><?=e(t('Enable JavaScript to change the theme. The default theme is active.'))?></p></noscript>
</section>
