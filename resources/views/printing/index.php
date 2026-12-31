<?php use App\Support\{Auth,PrintSettings as PS}; ?>
<section class="page-heading"><div class="module-heading-main"><span class="module-page-icon"><?=icon('print')?></span><div><div class="eyebrow">DOCUMENT MANAGEMENT</div><h1>Printing center</h1><p>Consistent letterheads, paper previews, PDF saving and print activity.</p></div></div><div class="heading-actions"><?php if(Auth::can('audit.view')||Auth::can('accounting.audit')): ?><a class="button" href="/printing/audit"><?=icon('shield')?>Print audit</a><?php endif; ?><?php if(Auth::can('users.manage')): ?><a class="button primary" href="/printing/settings"><?=icon('settings')?>Print settings</a><?php endif; ?></div></section>
<section class="panel print-admin-intro"><span class="icon-tile soft"><?=icon('file')?></span><div><h2>Hospital document standard</h2><p><?=e($settings['profile']['hospital'])?> · <?=$settings['ready']?'Layout revision '.(int)$settings['revision']:'Default layouts · settings migration not applied'?></p><p>Open a source record to print real information. All samples below are fictional. Browser printing and saving PDFs are available from the preview.</p></div></section>
<section class="panel print-admin-panel"><header class="panel-heading"><div><h2>Cashier and thermal printing</h2><p>Check the actual installed printer with fictional sample documents first.</p></div></header>
<div class="print-source-grid">
    <a class="button" href="/printing/sample/receipt?p_paper=roll80"><?=icon('print')?>80 mm receipt sample</a>
    <a class="button" href="/printing/sample/receipt?p_paper=roll58"><?=icon('print')?>58 mm receipt sample</a>
    <a class="button" href="/printing/sample/invoice?p_paper=roll80"><?=icon('print')?>80 mm invoice sample</a>
    <a class="button" href="/printing/sample/invoice?p_paper=a4"><?=icon('file')?>A4 invoice sample</a>
</div><p class="panel-note">Choose matching paper in the browser and Windows printer driver. Printing never creates a payment.</p></section>
<section class="panel print-admin-panel"><header class="panel-heading"><div><h2>Document samples</h2><p>Check paper dimensions, logo, margins and fonts before using live records.</p></div></header>
<div class="print-sample-grid"><?php foreach(PS::TYPES as $kind=>$label):$layout=$settings['profile']['templates'][$kind]; ?><a class="print-sample-card" href="/printing/sample/<?=e($kind)?>"><div class="print-mini-paper" aria-hidden="true"><i></i><b></b><span></span><span></span><span></span></div><strong><?=e($label)?></strong><small><?=e(PS::PAPERS[$layout['paper']])?> · <?=e($layout['size'])?> pt</small><span class="text-link">Open sample <?=icon('chevron')?></span></a><?php endforeach; ?></div></section>
<section class="panel print-admin-panel"><header class="panel-heading"><div><h2>Print actual records</h2><p>Only modules permitted for your role are listed.</p></div></header><div class="print-source-grid">
<?php foreach(\App\Services\PrintDocuments::RECORDS as $kind=>[$module,$table]):if(!Auth::can($module.'.view'))continue; ?><a class="button" href="/modules/<?=e($module)?>"><?=icon('file')?><?=e(PS::TYPES[$kind])?><?=icon('chevron')?></a><?php endforeach; ?>
<?php if(Auth::can('hr.view')): ?><a class="button" href="/hr"><?=icon('staff')?>Employee documents <?=icon('chevron')?></a><?php endif; ?>
<?php if(Auth::can('reports.operations')||Auth::can('reports.finance')): ?><a class="button" href="/reports">Hospital reports <?=icon('chevron')?></a><?php endif; ?>
<?php if(Auth::can('accounting.view')): ?><a class="button" href="/accounting/reports">Accounting reports <?=icon('chevron')?></a><?php endif; ?>
</div></section>
<p class="muted">Use Print / Save as PDF in the dedicated preview for audited requests. HMIS does not store downloaded PDF files or certify physical print completion.</p>
