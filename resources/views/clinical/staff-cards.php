<?php use App\Support\{Auth,View}; ?>
<div class="module-card-grid clinical-staff-grid">
    <?php foreach($rows as $record): ?>
    <article class="module-record-card clinical-staff-card">
        <header><span class="clinical-avatar" aria-hidden="true"><?=e(initial($record['name']))?></span><div><h3><a class="table-link" href="/modules/staff/<?=$record['id']?>" dir="auto"><?=e($record['name'])?></a></h3><p><?=e($record['job_title'])?> · <?=View::display('department_id',$record['department_id'],$m['fields']['department_id'])?></p></div></header>
        <dl class="clinical-staff-facts"><div><dt>Employee code</dt><dd><?=e($record['staff_code'])?></dd></div><div><dt>Started on</dt><dd><?=e($record['started_on']??'Not recorded')?></dd></div></dl>
        <footer><?=badge($record['status'])?><div class="heading-actions"><a class="button compact" href="/modules/staff/<?=$record['id']?>">Profile <?=icon('arrow')?></a><?php if(Auth::can('staff.write')): ?><a class="button compact" href="/modules/staff/<?=$record['id']?>/edit">Edit</a><?php endif; ?></div></footer>
    </article>
    <?php endforeach; ?>
</div>
