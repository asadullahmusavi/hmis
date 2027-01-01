<?php use App\Support\PrintSettings as PS;
$thermal=str_starts_with($layout['paper'],'roll');
$billing=in_array($kind,['invoice','receipt'],true);
?>
<!doctype html>
<html lang="en" dir="<?=e($profile['direction'])?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($doc['title'].' · '.$doc['reference'])?></title><link rel="icon" href="/assets/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="/assets/printing.css?v=5"><link rel="stylesheet" href="<?=e($style)?>"><script src="/assets/printing.js?v=5" defer></script><link rel="stylesheet" href="/assets/loading.css?v=1"></head>
<body class="print-preview-body">
<aside class="print-controls no-print" id="print-controls" dir="ltr">
    <header><a href="<?=e($back)?>" class="print-back">← Back to source</a><strong>Print preview</strong><span>Settings revision <?=$settings['revision']?:'default'?></span><a class="print-preview-link" href="#document-preview">Jump to document preview ↓</a></header>
    <div class="print-controls-body">
        <?php if($billing): ?><nav class="print-presets" aria-label="Billing paper presets"><strong>Paper format</strong><div>
        <?php foreach(['a4'=>'A4','a5'=>'A5','roll80'=>'80 mm','roll58'=>'58 mm'] as $paper=>$label):
            $preset=$query+['p_paper'=>$paper,'p_orientation'=>'portrait','p_margin'=>str_starts_with($paper,'roll')?5:10,'p_tone'=>'mono']; ?>
            <a href="<?=e($uri.'?'.http_build_query($preset))?>" <?=$layout['paper']===$paper?'aria-current="page"':''?> data-print-preset><?=e($label)?></a>
        <?php endforeach; ?></div><small>Choose a preset to open a new audited preview. This does not save or collect payment.</small></nav><?php endif; ?>
        <form method="post" action="/printing/request" data-print-request><?=csrf()?><input type="hidden" name="preview_token" value="<?=e($token)?>"><button type="submit" class="print-button print-primary">Print / Save as PDF</button></form>
        <p role="status" data-print-status>Review all fields, then print. Use the browser's Save as PDF option to create a local file.</p>
        <form method="get" action="<?=e($uri)?>" class="print-options">
            <?php foreach($query as $k=>$v): ?><input type="hidden" name="<?=e($k)?>" value="<?=e($v)?>"><?php endforeach; ?>
            <?php
            $choices=['paper'=>PS::PAPERS,'orientation'=>['portrait'=>'Portrait','landscape'=>'Landscape'],'font'=>PS::FONTS,'size'=>array_combine(range(9,14),array_map(static fn($v)=>$v.' pt',range(9,14))),'margin'=>array_combine(PS::MARGINS,array_map(static fn($v)=>$v.' mm',PS::MARGINS)),'tone'=>['mono'=>'Black & white','accent'=>'Blue accent'],'logo_width'=>[18=>'18 mm',25=>'25 mm',32=>'32 mm'],'signatures'=>['yes'=>'Show signature lines','no'=>'Hide blank lines']];
            foreach($choices as $key=>$values): ?>
            <div><label for="p-<?=$key?>"><?=e(ucwords(str_replace('_',' ',$key)))?></label><select id="p-<?=$key?>" name="p_<?=$key?>">
                <?php foreach($values as $value=>$label):if($key==='paper'&&!in_array($kind,['invoice','receipt'],true)&&str_starts_with((string)$value,'roll'))continue; ?><option value="<?=e($value)?>" <?=(string)$layout[$key]===(string)$value?'selected':''?>><?=e($label)?></option><?php endforeach; ?>
            </select></div>
            <?php endforeach; ?>
            <div><label for="p-width-mm">Custom width (mm)</label><input id="p-width-mm" name="p_width_mm" type="number" min="70" max="420" value="<?=$layout['width_mm']?>" required></div><div><label for="p-height-mm">Custom height (mm)</label><input id="p-height-mm" name="p_height_mm" type="number" min="90" max="600" value="<?=$layout['height_mm']?>" required></div>
            <p class="print-paper-hint" data-paper-hint hidden></p>
            <button class="print-button" type="submit">Apply preview</button>
        </form>
        <noscript><p>Enable JavaScript for audited print requests. Browser-native printing is not captured by the HMIS audit.</p></noscript>
        <details class="print-help" <?=$thermal?'open':''?>><summary>Printer setup and limitations</summary><p><?php if($thermal): ?>Select the matching <?=e($layout['paper']==='roll58'?'58':'80')?> mm printer media, use 100% / actual size and disable browser headers and footers. The preview requests a 200 mm page length. Longer documents may span pages; paper cutting depends on the installed driver.<?php else: ?>Choose Custom dimensions to use the width and height fields. Custom dimensions set the orientation directly.<?php endif; ?> Browser and printer settings can override requested page geometry. HMIS records print requests, not physical completion.</p></details>
    </div>
</aside>
<main class="print-stage" id="document-preview" tabindex="-1">
<div class="print-zoom-toolbar no-print" data-print-zoom-toolbar hidden dir="ltr">
    <div><strong>Document preview</strong><small><?=e(PS::PAPERS[$layout['paper']]??$layout['paper'])?> · <?=e($layout['orientation'])?> · <?=$layout['margin']?> mm margins</small></div>
    <label for="print-preview-zoom">On-screen zoom</label>
    <select id="print-preview-zoom" data-print-zoom><option value="fit">Fit width</option><option value="25">25%</option><option value="50">50%</option><option value="75">75%</option><option value="100">100%</option></select><a href="#print-controls" class="print-preview-link">Print controls ↑</a>
</div>
<div class="print-paper-scroll"><article class="print-sheet <?=$billing?'billing-paper ':''?><?=$thermal?'thermal-paper ':''?>paper-<?=e($layout['paper'])?> orientation-<?=e($layout['orientation'])?> margin-<?=e($layout['margin'])?> font-<?=e($layout['font'])?> size-<?=e($layout['size'])?> tone-<?=e($layout['tone'])?> logo-width-<?=e($layout['logo_width'])?>">
    <header class="print-letterhead logo-<?=e($profile['logo_position'])?>">
        <?php if($settings['logo']): ?><img class="print-logo" alt="Hospital logo" src="<?=e($settings['logo'])?>"><?php else: ?><span class="print-logo-placeholder" aria-hidden="true"><?=icon('cross')?></span><?php endif; ?>
        <div class="print-hospital"><h1><?=e($profile['hospital'])?></h1><?php if($profile['local_name']): ?><strong dir="auto"><?=e($profile['local_name'])?></strong><?php endif; ?>
            <?php if($profile['registration']): ?><p>Registration / license: <?=e($profile['registration'])?></p><?php endif; ?>
            <?php if($profile['address']): ?><p dir="auto"><?=nl2br(e($profile['address']))?></p><?php endif; ?>
            <?php if($profile['phone']||$profile['email']): ?><p dir="ltr"><?=e(implode(' · ',array_filter([$profile['phone'],$profile['email']],static fn($v)=>$v!=='')))?></p><?php endif; ?>
        </div>
    </header>
    <?php if($sample): ?><div class="print-watermark">SAMPLE — NOT FOR CLINICAL OR FINANCIAL USE</div><?php endif; ?>
    <div class="print-document-title"><div><h2><?=e($doc['title'])?></h2><p>Reference: <b dir="ltr"><?=e($doc['reference'])?></b></p></div><span class="print-status"><?=e($doc['status'])?></span></div>
    <dl class="print-metadata"><?php foreach($doc['meta'] as $label=>$value): ?><div><dt><?=e($label)?></dt><dd dir="auto"><?=nl2br(e($value??'Not recorded'))?></dd></div><?php endforeach; ?></dl>
    <?php foreach($doc['sections'] as $section): ?><section class="print-section">
        <h3><?=e($section['title'])?></h3>
        <?php if(isset($section['text'])): ?><div class="print-text" dir="auto"><?=nl2br(e($section['text']))?></div><?php endif; ?>
        <?php if(isset($section['headers'])&&$thermal&&$kind==='invoice'&&count($section['headers'])===4): ?>
        <ol class="thermal-item-list" aria-label="Itemized services">
        <?php foreach($section['rows'] as $r): ?><li><strong dir="auto"><?=nl2br(e($r[0]??'—'))?></strong><dl><div><dt><?=e($section['headers'][1])?></dt><dd dir="ltr"><?=e($r[1]??'—')?></dd></div><div><dt><?=e($section['headers'][2])?></dt><dd dir="ltr"><?=e($r[2]??'—')?></dd></div><div class="thermal-line-total"><dt><?=e($section['headers'][3])?></dt><dd dir="ltr"><?=e($r[3]??'—')?></dd></div></dl></li><?php endforeach; ?>
        <?php if(!$section['rows']): ?><li>No recorded entries.</li><?php endif; ?></ol>
        <?php elseif(isset($section['headers'])): ?><table><thead><tr><?php foreach($section['headers'] as $h): ?><th scope="col"><?=e($h)?></th><?php endforeach; ?></tr></thead><tbody>
            <?php foreach($section['rows'] as $r): ?><tr><?php foreach($section['headers'] as $i=>$h): ?><td class="<?=in_array($i,$section['numeric']??[],true)?'print-number':''?>" dir="auto"><?=nl2br(e($r[$i]??'—'))?></td><?php endforeach; ?></tr><?php endforeach; ?>
            <?php if(!$section['rows']): ?><tr><td colspan="<?=count($section['headers'])?>">No recorded entries.</td></tr><?php endif; ?>
        </tbody></table><?php endif; ?>
    </section><?php endforeach; ?>
    <?php if(!empty($doc['totals'])): ?><dl class="print-totals"><?php foreach($doc['totals'] as $label=>$value): ?><div class="<?=in_array($label,['Amount received','Invoice total','Outstanding balance','Outstanding'],true)?'print-total-emphasis':''?>"><dt><?=e($label)?></dt><dd dir="ltr"><?=e($value)?></dd></div><?php endforeach; ?></dl><?php endif; ?>
    <?php if($doc['notes']): ?><section class="print-notes"><h3>Notes and limitations</h3><?php foreach($doc['notes'] as $note): ?><p dir="auto"><?=nl2br(e($note))?></p><?php endforeach; ?></section><?php endif; ?>
    <?php $signatories=array_filter($doc['signatures']??[],static fn($name)=>trim((string)$name)!=='');$signatureRows=$layout['signatures']==='yes'?($doc['signatures']??[]):$signatories; ?>
    <?php if($signatureRows): ?><div class="print-signatures"><?php foreach($signatureRows as $label=>$name): ?><div><span><?=e($label)?></span><strong dir="auto"><?=e($name??'')?></strong><?php if($layout['signatures']==='yes'): ?><small>Signature / date: <span class="print-signature-line"></span></small><?php endif; ?></div><?php endforeach; ?></div><?php endif; ?>
    <footer class="print-document-footer">
        <?php if($profile['footer']): ?><p dir="auto"><?=nl2br(e($profile['footer']))?></p><?php endif; ?>
        <p>Generated <?=e($generated)?> (Kabul) · Prepared for printing by <?=e($user['name'])?> · Layout revision <?=$settings['revision']?:'default'?></p>
        <p>Confidential · Source record copy; no digital signature or external certification is implied.</p>
        <?php if($sample||env('DEMO_MODE')==='true'): ?><p class="print-warning">Evaluation / sample document. Not for real clinical or financial use.</p><?php else: ?><p>HMIS evaluation release · Verify against the source record before relying on this copy.</p><?php endif; ?>
    </footer>
</article></div></main>
</body></html>
