<?php
use App\Support\{Auth,AccountingMigrator};
// Only destination links, never patient records, are indexed in this launcher.
$quickActions=[
 ['patients.write','patients.view','/modules/patients/create','New patient','patients'],
 ['appointments.write','appointments.view','/modules/appointments/create','Book appointment','calendar'],
 ['encounters.write','encounters.view','/modules/encounters/create','Start patient visit','heart'],
 ['admissions.write','admissions.view','/modules/admissions/create','Admit patient','bed'],
 ['vitals.write','vitals.view','/modules/vitals/create','Record vital signs','heart'],
 ['labs.write','labs.view','/modules/labs/create','New lab order','lab'],
 ['radiology.write','radiology.view','/modules/radiology/create','New imaging order','radiology'],
 ['prescriptions.write','prescriptions.view','/modules/prescriptions/create','New prescription','file'],
 ['invoices.write','invoices.view','/modules/invoices/create','New invoice','wallet'],
 ['payments.write','payments.view','/modules/payments/create','Record payment','wallet'],
 ['staff.write','staff.view','/modules/staff/create','Add staff','staff'],
 ['users.manage','users.manage','/printing/settings','Print settings','print'],
];
if(Auth::can('hr.view')&&\App\Support\HrMigrator::ready()){
    $quickActions[]=['hr.attendance.view','hr.view','/hr/attendance','Attendance','calendar'];
    if(Auth::can('hr.attendance.view')&&Auth::can('hr.fingerprint.view'))$quickActions[]=['hr.fingerprint.view','hr.view','/hr/fingerprint','Fingerprint attendance','fingerprint'];
    $quickActions[]=['hr.contracts.view','hr.view','/hr/contracts','Contracts & salaries','file'];
    $quickActions[]=['hr.payroll.view','hr.view','/hr/payroll','Payroll','wallet'];
}
if(Auth::can('accounting.view')&&AccountingMigrator::ready()){
    $quickActions[]=['accounting.view','accounting.view','/accounting/reports','Financial reports','chart'];
    $quickActions[]=['accounting.view','accounting.view','/accounting/review','Approval inbox','shield'];
    $quickActions[]=['accounting.prepare','accounting.view','/accounting/journals/create','New journal','wallet'];
}
if(Auth::can('audit.view')||Auth::can('accounting.audit')){
    $auditPermission=Auth::can('audit.view')?'audit.view':'accounting.audit';
    $quickActions[]=[$auditPermission,$auditPermission,'/printing/audit','Printing audit','shield'];
}
?>
<dialog id="workspace-command" class="workspace-command no-print" data-workspace-command aria-labelledby="workspace-command-title" data-module-label="<?=e(t('Modules'))?>" data-results-label="<?=e(t('Matching destinations'))?>">
    <header class="workspace-command-header">
        <div class="command-title-group"><span class="command-title-icon" aria-hidden="true"><?=icon('search')?></span><div><h2 id="workspace-command-title"><?=e(t('Find a page or action'))?></h2><p><?=e(t('Search authorized pages, not patient records.'))?></p></div></div>
        <button type="button" class="icon-button" data-workspace-close aria-label="<?=e(t('Close'))?>">×</button>
    </header>
    <div class="workspace-command-search">
        <?=icon('search')?><label for="workspace-command-query" class="sr-only"><?=e(t('Find a page or action'))?></label>
        <input id="workspace-command-query" data-workspace-query type="search" maxlength="100" autocomplete="off" placeholder="<?=e(t('Example: Patients, billing, printing'))?>">
        <kbd aria-hidden="true">Esc</kbd>
    </div>
    <p data-workspace-count class="workspace-command-count" role="status"></p>
    <div class="workspace-command-results" data-workspace-result-list>
        <section data-command-group>
            <h3><?=e(t('Quick actions'))?></h3>
            <?php foreach($quickActions as [$permission,$readPermission,$href,$label,$symbol]):if(!Auth::can($permission)||($readPermission!==$permission&&!Auth::can($readPermission)))continue;?>
                <a class="workspace-command-link" data-command-link href="<?=e($href)?>"><?=icon($symbol)?><span><?=e(t($label))?></span><?=icon('chevron','command-link-arrow')?></a>
            <?php endforeach;?>
            <a class="workspace-command-link" data-command-link href="/account"><?=icon('settings')?><span><?=e(t('My account'))?></span><?=icon('chevron','command-link-arrow')?></a>
        </section>
        <section data-command-group data-command-modules><h3><?=e(t('Modules'))?></h3></section>
        <p class="workspace-command-empty" data-command-empty hidden><?=e(t('No matching modules'))?></p>
    </div>
    <footer class="workspace-command-footer">
        <div><strong><?=e(t('Workspace preferences'))?></strong><p><?=e(t('Display preferences are saved on this browser.'))?></p></div>
        <a class="text-link" data-crux-open="display" href="/account#display-preferences"><?=e(t('Display preferences'))?></a>
        <div class="workspace-density-choice" role="group" aria-label="<?=e(t('Display density'))?>">
            <button type="button" data-workspace-density="comfortable" aria-pressed="true"><?=e(t('Comfortable'))?></button>
            <button type="button" data-workspace-density="compact" aria-pressed="false"><?=e(t('Compact'))?></button>
        </div>
    </footer>
    <div class="workspace-command-keys" aria-hidden="true"><kbd>↑</kbd> <kbd>↓</kbd> <?=e(t('Navigate'))?> · <kbd>Enter</kbd> <?=e(t('Open'))?> · <kbd>Esc</kbd> <?=e(t('Close'))?></div>
</dialog>
