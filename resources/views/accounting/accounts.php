<?php use App\Support\{AccountingView as FV,AccountingInput as FI}; ?>
<div class="finance-split">
    <section class="panel finance-panel">
        <header class="finance-panel-heading"><div><h2>Ledger chart <span class="finance-count"><?=count($accounts)?></span></h2><p>Stable account codes and statement classification.</p></div></header>
        <div class="finance-search" data-finance-search hidden><label class="sr-only" for="account-search">Search ledger accounts</label><div class="search-input"><?=icon('search')?><input id="account-search" type="search" data-search-input placeholder="Code, account name or classification"></div><span aria-live="polite" data-search-count></span></div>
        <div class="table-scroll finance-tall-table"><table class="finance-table" data-search-table><thead><tr><th scope="col">Code</th><th scope="col">Account</th><th scope="col">Classification</th><th scope="col">Cash</th><th scope="col">Ledger</th></tr></thead><tbody>
        <?php foreach($accounts as $account): ?><tr data-search-row><td class="numeric"><?=e($account['code'])?></td><td><strong><?=e($account['name'])?></strong></td><td><?=e(FI::sectionLabels()[$account['section']]??$account['section'])?></td><td><?=(int)$account['is_cash']===1?'Yes':'—'?></td><td><a class="text-link" href="/accounting/reports/general-ledger?account_id=<?=$account['id']?>">Open <?=icon('chevron')?></a></td></tr><?php endforeach; ?>
        </tbody></table></div>
    </section>
    <?php if($canAdmin): ?>
    <section class="panel finance-panel finance-side-form"><header class="finance-panel-heading"><div><h2>New ledger account</h2><p>Do not repurpose an account after posting.</p></div></header>
        <form method="post" action="/accounting/accounts" class="finance-form stack-form">
            <?=csrf()?>
            <div class="field"><label for="account-code">Account code</label><input id="account-code" name="code" value="<?=e($oldValue('code'))?>" inputmode="numeric" pattern="[0-9]{4,12}" maxlength="12" required></div>
            <div class="field"><label for="account-name">Account name</label><input id="account-name" name="name" value="<?=e($oldValue('name'))?>" maxlength="150" required></div>
            <div class="field"><label for="account-section">Classification</label><select id="account-section" name="section" required><?=FV::choices(FI::sectionLabels(),$oldValue('section'))?></select></div>
            <label class="checkbox-label"><input type="checkbox" name="is_cash" value="1" <?=$oldValue('is_cash')==='1'?'checked':''?>><span>This is a cash or cash-equivalent account. Only mark after policy review.</span></label>
            <button class="button primary full" type="submit"><?=icon('plus')?>Create account</button>
        </form>
    </section>
    <?php endif; ?>
</div>
