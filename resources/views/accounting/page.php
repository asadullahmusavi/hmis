<?php
use App\Support\{Auth,AccountingView as FV,AccountingInput as FI,Security};

$financePages=[
    'setup','dashboard','review','close','accounts','periods','journals','journal-form','journal',
    'sources','source','payables','payable-form','payable','reports','report','budgets','reconciliations','reconciliation-form','reconciliation','notes'
];
if (!in_array($financePage,$financePages,true)) throw new LogicException('Unknown finance template.');
$canPrepare=Auth::can('accounting.prepare');
$canPost=Auth::can('accounting.post');
$canAdmin=Auth::can('accounting.admin');
$canClose=Auth::can('accounting.close');
$canExport=Auth::can('accounting.export');
$actorId=Auth::id();
$fmt=static fn($value)=>FV::money($value);
$oldValue=static fn(string $key,string $default='')=>FV::old($old,$key,$default);
$requestKey=$oldValue('_request_key',Security::requestKey());
// Organize by accounting task; each destination remains a normal link.
$groups=[
    ['Overview','grid',[['/accounting','Overview',['dashboard']]]],
    ['Transactions','wallet',[
        ['/accounting/journals','Journal vouchers',['journals','journal','journal-form']],
        ['/accounting/sources','Source documents',['sources','source']],
        ['/accounting/payables','Supplier payables',['payables','payable','payable-form']],
    ]],
    ['Controls','shield',[
        ['/accounting/review','Approval inbox',['review']],
        ['/accounting/close','Close readiness',['close']],
        ['/accounting/reconciliations','Cash & bank reconciliation',['reconciliations','reconciliation','reconciliation-form']],
    ]],
    ['Planning & setup','calendar',[
        ['/accounting/budgets','Budgets',['budgets']],
        ['/accounting/accounts','Chart of accounts',['accounts']],
        ['/accounting/periods','Accounting periods',['periods']],
    ]],
    ['Reports','chart',[
        ['/accounting/reports','Report library',['reports','report']],
        ['/accounting/notes','Working papers',['notes']],
    ]],
];
$activeGroup=0;
foreach($groups as $groupIndex=>$group) {
    foreach($group[2] as $item) if(in_array($financePage,$item[2],true))$activeGroup=$groupIndex;
}
$reportContext=isset($start,$end)&&$start!=='1900-01-01'?['start'=>$start,'end'=>$end]:[];
$financeHref=static fn(string $path):string=>$path.(in_array($path,['/accounting','/accounting/reports'],true)&&$reportContext?'?'.http_build_query($reportContext):'');
?>
<div class="finance-workspace" data-finance-page="<?=e($financePage)?>" lang="en" dir="ltr">
    <div class="finance-breadcrumb"><a href="/dashboard">Hospital workspace</a><?=icon('chevron')?><a href="<?=e($financeHref('/accounting'))?>">Finance & accounting</a><?php if($financePage!=='dashboard'): ?><?=icon('chevron')?><span><?=e($title)?></span><?php endif; ?></div>
    <header class="finance-page-header">
        <div class="finance-page-heading"><span class="finance-page-icon"><?=icon('wallet')?></span><div><span class="finance-eyebrow">FINANCE & ACCOUNTING</span><h1><?=e($title)?></h1><p>AFN · Kabul accounting dates · Reviewed ledger records</p></div></div>
        <?php if($financePage!=='setup'): ?>
            <div class="heading-actions">
                <?php if(Auth::can('accounting.audit')): ?><a class="button" href="/audit">Activity log</a><?php endif; ?><?php if(!in_array($financePage,['reports','report'],true)): ?><a class="button" href="<?=e($financeHref('/accounting/reports'))?>"><?=icon('chart')?>Reports</a><?php endif; ?>
                <?php if($canPrepare&&!in_array($financePage,['journal-form','payable-form','reconciliation-form'],true)): ?><a class="button primary" href="/accounting/journals/create"><?=icon('plus')?>New journal</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </header>
    <?php if($financePage!=='setup'): ?>
    <nav class="panel finance-navigation no-print" aria-label="Finance navigation">
        <div class="finance-nav-groups">
            <?php foreach($groups as $i=>[$label,$symbol,$items]): ?>
                <a href="<?=e($financeHref($items[0][0]))?>" class="finance-nav-group <?=$i===$activeGroup?'is-selected':''?>" <?=$i===$activeGroup?'aria-current="location"':''?>><?=icon($symbol)?><span><?=e($label)?></span></a>
            <?php endforeach; ?>
        </div>
        <?php if(count($groups[$activeGroup][2])>1): ?>
        <div class="finance-nav-sub" aria-label="<?=e($groups[$activeGroup][0])?> pages">
            <?php foreach($groups[$activeGroup][2] as [$url,$label,$pages]): ?>
                <a href="<?=e($financeHref($url))?>" <?=in_array($financePage,$pages,true)?'aria-current="page"':''?>><?=e($label)?></a>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </nav>
    <?php endif; ?>
    <?php require ROOT.'/resources/views/accounting/'.$financePage.'.php'; ?>
    <p class="finance-footer-note"><?=icon('shield')?> Internal evaluation system. Accounting policies, supporting evidence, statutory reporting and independent review remain the responsibility of the hospital.</p>
</div>
