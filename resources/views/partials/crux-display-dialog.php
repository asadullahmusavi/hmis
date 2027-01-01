<?php
/** Browser-only display preferences. This dialog never modifies patient data. */
?>
<dialog class="crux-dialog no-print" id="crux-display-dialog" data-crux-display-dialog aria-labelledby="crux-display-title" aria-describedby="crux-display-description" data-saved="<?=e(t('Display preferences are saved on this browser.'))?>" data-unavailable="<?=e(t('Browser storage is unavailable.'))?>">
  <form method="dialog" data-crux-display-form>
    <header class="crux-dialog-header">
      <div><h2 id="crux-display-title"><?=e(t('Display preferences'))?></h2><p id="crux-display-description"><?=e(t('Adjust readability and scrolling without changing clinical status colors.'))?></p></div>
      <button type="button" class="crux-dialog-close" data-crux-cancel aria-label="<?=e(t('Close'))?>">×</button>
    </header>
    <div class="crux-dialog-body">
      <?php foreach([
        ['density','Display density',['comfortable'=>'Comfortable','compact'=>'Compact']],
        ['text','Text size',['standard'=>'Standard','large'=>'Large']],
        ['scroll','Table scrolling',['contained'=>'Scrollable table','page'=>'Full page']],
      ] as [$key,$label,$values]): ?>
        <div class="field"><label for="crux-pref-<?=$key?>"><?=e(t($label))?></label><select id="crux-pref-<?=$key?>" data-crux-pref="<?=e($key)?>"><?php foreach($values as $value=>$caption): ?><option value="<?=e($value)?>"><?=e(t($caption))?></option><?php endforeach; ?></select></div>
      <?php endforeach; ?>
      <p class="muted"><?=e(t('This display preference is saved on this browser, not in patient records.'))?></p>
    </div>
    <footer class="crux-dialog-footer">
      <button type="button" class="button" data-crux-cancel><?=e(t('Cancel'))?></button>
      <button type="submit" class="button primary" value="apply"><?=icon('check')?><?=e(t('Apply preferences'))?></button>
    </footer>
  </form>
</dialog>
<p class="sr-only" data-crux-display-status role="status" aria-live="polite"></p>
