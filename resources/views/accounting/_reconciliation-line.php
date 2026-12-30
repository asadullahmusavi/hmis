<?php use App\Support\AccountingView as FV; ?>
<div class="finance-recon-line" data-recon-line>
    <span class="journal-line-number" data-line-number><?=$lineIndex+1?></span>
    <div class="field"><label for="rl-<?=$lineIndex?>-kind">Adjustment type</label><select id="rl-<?=$lineIndex?>-kind" name="items[<?=$lineIndex?>][kind]" data-line-field="kind"><?=FV::choices(['deposit_in_transit'=>'Deposit in transit (+)','outstanding_payment'=>'Outstanding payment (−)','bank_adjustment'=>'Other reviewed bank-side adjustment'],FV::old($line,'kind'),'No item')?></select></div>
    <div class="field"><label for="rl-<?=$lineIndex?>-amount">Signed AFN</label><input id="rl-<?=$lineIndex?>-amount" name="items[<?=$lineIndex?>][amount]" value="<?=e(FV::old($line,'amount'))?>" maxlength="13" inputmode="decimal" data-line-field="amount" placeholder="0.00"></div>
    <div class="field"><label for="rl-<?=$lineIndex?>-reference">Reference</label><input id="rl-<?=$lineIndex?>-reference" name="items[<?=$lineIndex?>][reference]" value="<?=e(FV::old($line,'reference'))?>" maxlength="150" data-line-field="reference"></div>
    <div class="field"><label for="rl-<?=$lineIndex?>-description">Explanation</label><input id="rl-<?=$lineIndex?>-description" name="items[<?=$lineIndex?>][description]" value="<?=e(FV::old($line,'description'))?>" maxlength="250" data-line-field="description"></div>
    <button type="button" class="icon-button finance-remove" data-remove-recon-line aria-label="Remove reconciliation item">×</button>
</div>
