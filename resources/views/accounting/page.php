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
$nav=[
    ['dashboard','/accounting','Overview','grid',['dashboard']],
    ['review','/accounting/review','Approval inbox','check',['review']],
    ['close','/accounting/close','Close readiness','shield',['close']],
    ['journals','/accounting/journals','Journals','file',['journals','journal','journal-form']],
    ['sources','/accounting/sources','Source documents','wallet',['sources','source']],
    ['payables','/accounting/payables','Payables','wallet',['payables','payable','payable-form']],
    ['accounts','/accounting/accounts','Accounts','box',['accounts']],
    ['periods','/accounting/periods','Periods','calendar',['periods']],
    ['reports','/accounting/reports','Reports','chart',['reports','report']],
    ['budgets','/accounting/budgets','Budgets','chart',['budgets']],
    ['reconciliations','/accounting/reconciliations','Reconciliation','check',['reconciliations','reconciliation','reconciliation-form']],
    ['notes','/accounting/notes','Working papers','file',['notes']],
];
?>
<div class="finance-workspace" lang="en" dir="ltr">
    <div class="finance-breadcrumb"><a href="/dashboard">Hospital workspace</a><?=icon('chevron')?><a href="/accounting">Finance & accounting</a><?php if($financePage!=='dashboard'): ?><?=icon('chevron')?><span><?=e($title)?></span><?php endif; ?></div>
    <header class="finance-page-header">
        <div class="finance-page-heading"><span class="finance-page-icon"><?=icon('wallet')?></span><div><span class="finance-eyebrow">FINANCE & ACCOUNTING</span><h1><?=e($title)?></h1><p>AFN · Kabul accounting dates · Reviewed ledger records</p></div></div>
        <?php if($financePage!=='setup'): ?>
            <div class="heading-actions">
                <?php if(Auth::can('accounting.audit')): ?><a class="button" href="/audit">Activity log</a><?php endif; ?><a class="button" href="/accounting/reports"><?=icon('chart')?>Reports</a>
                <?php if($canPrepare): ?><a class="button primary" href="/accounting/journals/create"><?=icon('plus')?>New journal</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </header>
    <?php if($financePage!=='setup'): ?>
    <nav class="finance-tabs" aria-label="Finance navigation">
        <?php foreach($nav as [$section,$url,$label,$symbol,$pages]): ?>
            <a href="<?=e($url)?>" <?=in_array($financePage,$pages,true)?'aria-current="page"':''?>><?=icon($symbol)?><span><?=e($label)?></span></a>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php require ROOT.'/resources/views/accounting/'.$financePage.'.php'; ?>
    <p class="finance-footer-note"><?=icon('shield')?> Internal evaluation system. Accounting policies, supporting evidence, statutory reporting and independent review remain the responsibility of the hospital.</p>
</div>
