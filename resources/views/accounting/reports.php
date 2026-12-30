<div class="notice info">Reports are based on independently posted ledger entries. Review source coverage, opening balances, accounting policies and disclosures before relying on them.</div>
<?php
$categories=[];
foreach($catalog as $reportKey=>$reportInfo)$categories[$reportInfo['category']][$reportKey]=$reportInfo;
?>
<?php foreach($categories as $category=>$reports): ?>
    <section class="finance-report-category">
        <div class="section-title"><h2><?=e($category)?></h2><span class="muted"><?=count($reports)?> reports</span></div>
        <div class="finance-report-grid">
            <?php foreach($reports as $reportKey=>$reportInfo): ?>
            <article class="panel finance-report-card">
                <span class="finance-report-icon"><?=icon($category==='Financial statements'?'chart':'file')?></span>
                <h3><?=e($reportInfo['title'])?></h3><p><?=e($reportInfo['description'])?></p>
                <a class="button" href="/accounting/reports/<?=e($reportKey)?>">Open report <?=icon('arrow')?></a>
            </article>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
