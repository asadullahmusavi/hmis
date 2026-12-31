<?php // Accessibility preferences only; there is one visual design system. ?>
<section class="panel display-settings" id="display-preferences" aria-labelledby="display-preferences-title">
  <header class="panel-heading"><div><h2 id="display-preferences-title"><?=e(t('Display preferences'))?></h2><p><?=e(t('Adjust readability and scrolling without changing clinical status colors.'))?></p></div><?=icon('settings')?></header>
  <div class="display-settings-body" data-display-settings hidden data-saved="<?=e(t('Display preferences are saved on this browser.'))?>" data-unavailable="<?=e(t('Browser storage is unavailable.'))?>" data-reset="<?=e(t('Default appearance restored.'))?>">
    <?php foreach([
        ['density','Display density',['comfortable'=>'Comfortable','compact'=>'Compact']],
        ['text','Text size',['standard'=>'Standard','large'=>'Large']],
        ['scroll','Table scrolling',['contained'=>'Scrollable table','page'=>'Full page']],
    ] as [$key,$label,$values]): ?>
    <div class="field"><label for="display-<?=e($key)?>"><?=e(t($label))?></label><select id="display-<?=e($key)?>" data-display-key="<?=e($key)?>"><?php foreach($values as $value=>$caption): ?><option value="<?=e($value)?>"><?=e(t($caption))?></option><?php endforeach; ?></select></div>
    <?php endforeach; ?>
    <p class="muted"><?=e(t('This display preference is saved on this browser, not in patient records.'))?></p>
    <div class="display-settings-actions"><button type="button" class="button" data-display-reset><?=e(t('Restore defaults'))?></button><p role="status" data-display-status></p></div>
  </div>
</section>