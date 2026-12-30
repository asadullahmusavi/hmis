<?php
$categories=[];
foreach($catalog as $reportKey=>$reportInfo)$categories[$reportInfo['category']][$reportKey]=$reportInfo;
?>
<section class="panel finance-report-library">
    <header class="finance-panel-heading"><div><h2>Find a working paper</h2><p><?=count($catalog)?> reports · Posted ledger unless explicitly marked operational · AFN</p></div><a class="button compact" href="<?=e($financeHref('/accounting'))?>">Finance overview</a></header>
    <div class="finance-library-search" data-report-search hidden>
        <div class="field"><label for="finance-report-search">Search reports</label><input type="search" id="finance-report-search" placeholder="e.g. cash, budget, receivables" autocomplete="off"></div>
        <button type="button" class="button compact" data-report-clear>Clear</button><span data-report-count role="status"></span>
    </div>
    <nav class="finance-report-index" aria-label="Report categories">
        <?php foreach(array_keys($categories) as $i=>$category): ?><a href="#report-category-<?=$i?>"><?=e($category)?></a><?php endforeach; ?>
    </nav>
    <p class="finance-panel-note">Review posting coverage, opening balances and accounting policies before relying on the reports.</p>
</section>
<?php $categoryIndex=0;foreach($categories as $category=>$reports): ?>
<section class="panel finance-library-category" id="report-category-<?=$categoryIndex++?>" data-report-category>
    <header class="finance-panel-heading"><div><h2><?=e($category)?></h2><p><?=count($reports)?> working papers</p></div></header>
    <?php foreach($reports as $reportKey=>$reportInfo): ?>
        <a class="finance-library-row" data-report-item href="/accounting/reports/<?=e($reportKey)?>?<?=e(http_build_query($reportContext))?>">
            <span class="finance-report-icon"><?=icon($category==='Financial statements'?'chart':'file')?></span>
            <span><strong><?=e($reportInfo['title'])?></strong><small><?=e($reportInfo['description'])?></small></span>
            <span class="finance-library-open">Open <?=icon('chevron')?></span>
        </a>
    <?php endforeach; ?>
</section>
<?php endforeach; ?>
<section class="panel finance-chart-empty" data-report-empty hidden><h3>No matching reports</h3><p>Try a different accounting term or clear the search.</p></section>
