<?php use App\Support\AccountingView as FV; ?>
<div class="finance-ap-line" data-payable-line>
    <span class="journal-line-number" data-line-number><?=$lineIndex+1?></span>
    <div class="field"><label for="ap-<?=$lineIndex?>-account">Debit allocation</label><select id="ap-<?=$lineIndex?>-account" name="allocations[<?=$lineIndex?>][account_id]" data-line-field="account_id"><?=FV::accounts($accounts,FV::old($line,'account_id'))?></select></div>
    <div class="field"><label for="ap-<?=$lineIndex?>-amount">Amount AFN</label><input id="ap-<?=$lineIndex?>-amount" name="allocations[<?=$lineIndex?>][amount]" value="<?=e(FV::old($line,'amount'))?>" maxlength="12" inputmode="decimal" placeholder="0.00" data-line-field="amount" data-ap-amount></div>
    <div class="field"><label for="ap-<?=$lineIndex?>-dept">Department</label><select id="ap-<?=$lineIndex?>-dept" name="allocations[<?=$lineIndex?>][department_id]" data-line-field="department_id"><?=FV::departments($departments,FV::old($line,'department_id'))?></select></div>
    <div class="field"><label for="ap-<?=$lineIndex?>-memo">Description</label><input id="ap-<?=$lineIndex?>-memo" name="allocations[<?=$lineIndex?>][memo]" value="<?=e(FV::old($line,'memo'))?>" maxlength="250" data-line-field="memo"></div>
    <button class="icon-button finance-remove" type="button" data-remove-payable-line aria-label="Remove allocation">×</button>
</div>
