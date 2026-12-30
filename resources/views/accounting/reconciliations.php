<?php use App\Support\AccountingView as FV; ?>
<section class="panel finance-panel">
    <header class="finance-panel-heading"><div><h2>Reconciliation register</h2><p>Reviewed snapshots of external statement balances and ledger cash.</p></div><?php if($canPrepare): ?><a class="button primary" href="/accounting/reconciliations/create"><?=icon('plus')?>Prepare reconciliation</a><?php endif; ?></header>
    <div class="table-scroll"><table class="finance-table"><thead><tr><th scope="col">As of</th><th scope="col">Cash account</th><th scope="col">Statement reference</th><th scope="col" class="money-cell">Statement AFN</th><th scope="col" class="money-cell">Book AFN</th><th scope="col">Status</th><th scope="col">Paper</th></tr></thead><tbody>
    <?php foreach($reconciliations as $recon): ?><tr><td><?=e($recon['as_of'])?></td><td><?=e($recon['code'].' · '.$recon['account_name'])?></td><td><?=e($recon['statement_reference'])?></td><td class="money-cell numeric"><?=e($fmt($recon['statement_minor']))?></td><td class="money-cell numeric"><?=e($fmt($recon['book_minor']))?></td><td><?=FV::state($recon['status'])?></td><td><a class="table-link" href="/accounting/reconciliations/<?=$recon['id']?>">Open #<?=$recon['id']?> <?=icon('chevron')?></a></td></tr><?php endforeach; ?>
    <?php if(!$reconciliations): ?><tr><td colspan="7" class="empty-cell">No reconciliation working papers yet.</td></tr><?php endif; ?>
    </tbody></table></div>
</section>
