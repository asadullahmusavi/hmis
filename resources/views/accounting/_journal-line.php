<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<div class="finance-journal-line" data-journal-line>
    <div class="journal-line-top"><span class="journal-line-number" data-line-number><?=$lineIndex+1?></span>
        <div class="field line-account"><label for="jl-<?=$lineIndex?>-account">Ledger account</label><select id="jl-<?=$lineIndex?>-account" name="lines[<?=$lineIndex?>][account_id]" data-line-field="account_id" data-account><?=FV::accounts($accounts,FV::old($line,'account_id'))?></select></div>
        <div class="field line-amount"><label for="jl-<?=$lineIndex?>-debit">Debit (AFN)</label><input id="jl-<?=$lineIndex?>-debit" name="lines[<?=$lineIndex?>][debit]" type="text" inputmode="decimal" value="<?=e(FV::old($line,'debit'))?>" placeholder="0.00" maxlength="12" data-line-field="debit" data-debit></div>
        <div class="field line-amount"><label for="jl-<?=$lineIndex?>-credit">Credit (AFN)</label><input id="jl-<?=$lineIndex?>-credit" name="lines[<?=$lineIndex?>][credit]" type="text" inputmode="decimal" value="<?=e(FV::old($line,'credit'))?>" placeholder="0.00" maxlength="12" data-line-field="credit" data-credit></div>
        <button class="icon-button finance-remove" type="button" data-remove-journal-line aria-label="Remove journal line">×</button>
    </div>
    <div class="journal-line-status" data-line-status hidden></div>
    <div class="journal-line-detail">
        <div class="field"><label for="jl-<?=$lineIndex?>-department">Department / cost centre</label><select id="jl-<?=$lineIndex?>-department" name="lines[<?=$lineIndex?>][department_id]" data-line-field="department_id"><?=FV::departments($departments,FV::old($line,'department_id'))?></select></div>
        <div class="field"><label for="jl-<?=$lineIndex?>-cash">Cash-flow class</label><select id="jl-<?=$lineIndex?>-cash" name="lines[<?=$lineIndex?>][cash_class]" data-line-field="cash_class" data-cash-class><?=FV::choices(['operating'=>'Operating','investing'=>'Investing','financing'=>'Financing','transfer'=>'Internal cash transfer','opening'=>'Opening cash'],FV::old($line,'cash_class'),'Not a cash line')?></select></div>
        <div class="field"><label for="jl-<?=$lineIndex?>-memo">Line memo</label><input id="jl-<?=$lineIndex?>-memo" name="lines[<?=$lineIndex?>][memo]" value="<?=e(FV::old($line,'memo'))?>" maxlength="250" data-line-field="memo"></div>
    </div>
</div>
