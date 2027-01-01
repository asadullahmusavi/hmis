<?php
use App\Support\Auth;
// Only navigation links to existing authorized workflows. No inline mutation.
$actionId=(int)$actionRecord['id'];
$actionHref='/modules/'.$actionModule.'/'.$actionId;
$actionCard=$actionMode==='card';
$actionCollect=$actionModule==='invoices'&&Auth::can('payments.write')&&in_array($actionRecord['status'],['unpaid','partial'],true)&&$actionRecord['balance_minor']>0;
$actionShort=['Start patient visit'=>'Start visit','Continue visit'=>'Continue visit','Book appointment'=>'Book'];
$actionSymbol=$actionQuick&&$actionQuick[1]==='Book appointment'?'calendar':'heart';
?>
<div class="<?=$actionCard?'record-card-actions':'record-actions register-row-actions'?>" role="group" aria-label="<?=e(t('Actions').' #'.$actionId)?>">
    <a class="table-action" href="<?=e($actionHref)?>" title="<?=e(t('View record'))?>" aria-label="<?=e(t('View record').' #'.$actionId)?>"><?=e(t($actionOpenLabel))?><?=icon('chevron')?></a>
    <?php if($actionQuick): ?><a class="button compact care-quick-action" href="<?=e($actionQuick[0])?>" title="<?=e(t($actionQuick[1]))?>" aria-label="<?=e(t($actionQuick[1]).' · #'.$actionId)?>"><?=icon($actionSymbol)?><?=e(t($actionCard?$actionQuick[1]:($actionShort[$actionQuick[1]]??$actionQuick[1])))?></a><?php endif; ?>
    <?php if($actionCollect): ?><a class="button compact collect-action" href="/modules/payments/create?invoice_id=<?=$actionId?>" title="<?=e(t('Collect payment'))?>" aria-label="<?=e(t('Collect payment').' #'.$actionId)?>"><?=icon('wallet')?><?=e(t($actionCard?'Collect payment':'Collect'))?></a><?php endif; ?>
    <?php if($actionPrint): ?><a class="button compact record-print" href="/printing/document/<?=e($actionPrint)?>/<?=$actionId?>" title="<?=e(t('Print / PDF'))?>" aria-label="<?=e(t('Print / PDF').' #'.$actionId)?>"><?=icon('print')?><?php if($actionCard): ?><span><?=e(t('Print / PDF'))?></span><?php endif; ?></a><?php endif; ?>
</div>
