<?php use App\Support\{Auth,I18n}; $rtl=in_array(I18n::locale(),['fa','ps'],true); ?>
<!doctype html>
<html lang="<?=e(I18n::locale())?>" dir="<?=$rtl?'rtl':'ltr'?>">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><script src="/assets/theme-preferences.js?v=1"></script><title><?=e(t($title))?> · Sehat HMIS</title><link rel="icon" href="/assets/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="/assets/app.css?v=2"><link rel="stylesheet" href="/assets/workspace.css?v=6"><?php if($active==='accounting'): ?><link rel="stylesheet" href="/assets/finance.css?v=4"><script src="/assets/finance.js?v=3" defer></script><?php endif; ?><?php if(in_array($active,['users','roles','audit'],true)): ?><link rel="stylesheet" href="/assets/access.css?v=1"><?php endif; ?><link rel="stylesheet" href="/assets/hci.css?v=1"><?php if(in_array($active,['patients','admissions'],true)): ?><link rel="stylesheet" href="/assets/intake.css?v=1"><script src="/assets/intake.js?v=3" defer></script><?php endif; ?><link rel="stylesheet" href="/assets/interface.css?v=1"><link rel="stylesheet" href="/assets/clinical-workspaces.css?v=1"><?php if($active==='printing'): ?><link rel="stylesheet" href="/assets/printing-admin.css?v=1"><?php endif; ?><link rel="stylesheet" href="/assets/workspace-2028.css?v=1"><script src="/assets/interface.js?v=1" defer></script><script src="/assets/app.js?v=10" defer></script><script src="/assets/workspace.js?v=4" defer></script><script src="/assets/bed-board.js?v=5" defer></script><script src="/assets/hci.js?v=4" defer></script><script src="/assets/workspace-2028.js?v=1" defer></script><?php if($active==='hr'): ?><link rel="stylesheet" href="/assets/hr.css?v=1"><link rel="stylesheet" href="/assets/fingerprint.css?v=1"><?php endif; ?><link rel="stylesheet" href="/assets/workspace-refinement.css?v=3"><script src="/assets/workspace-refinement.js?v=1" defer></script><link rel="stylesheet" href="/assets/loading.css?v=1"><script src="/assets/sidebar-state.js?v=4" defer></script><link rel="stylesheet" href="/assets/reference-ui.css?v=2"><link rel="stylesheet" href="/assets/mediflex-theme.css?v=1"><script src="/assets/reference-ui.js?v=2" defer></script></head>
<body class="hmis-shell reference-shell <?=$active==='dashboard'?'command-page':''?>" data-hci-unsaved="<?=e(t('Unsaved changes'))?>" data-hci-discard="<?=e(t('Discard unsaved changes in the other form?'))?>" data-password-show="<?=e(t('Show password'))?>" data-password-hide="<?=e(t('Hide password'))?>" data-password-show-short="<?=e(t('Show'))?>" data-password-hide-short="<?=e(t('Hide'))?>" data-scroll-columns="<?=e(t('Scroll horizontally to see all columns'))?>" data-hci-saving="<?=e(t('Submitting…'))?>" data-hci-loading="<?=e(t('Loading…'))?>" data-hci-clear="<?=e(t('Clear search'))?>" data-hci-table="<?=e(t('Scrollable table'))?>" data-workspace-expand="<?=e(t('Expand table on this page'))?>" data-workspace-collapse="<?=e(t('Return to scrolling table'))?>">
<button type="button" class="sidebar-backdrop" data-sidebar-close aria-hidden="true" tabindex="-1" hidden></button>
<aside class="sidebar" id="sidebar" aria-label="<?=e(t('All modules'))?>">
<a class="brand" href="/dashboard"><span class="brand-symbol"><?=icon('cross')?></span><span>sehat<span class="brand-sub">HMIS</span></span></a>
<button type="button" class="icon-button drawer-close" data-drawer-close aria-label="<?=e(t('Close navigation'))?>">×</button>
<div class="workspace-label"><span class="workspace-avatar"><?=icon('cross')?></span><div><strong><?=e(t('Hospital management'))?></strong><small>Afghanistan · AFN</small></div></div>
<div class="module-finder" hidden data-module-finder><label for="module-finder"><?=e(t('Find a module'))?></label><div class="search-input"><?=icon('search')?><input id="module-finder" type="search" placeholder="<?=e(t('Find a module'))?>" autocomplete="off" aria-controls="module-navigation"><button type="button" class="icon-button hci-clear-search" data-clear-search aria-label="<?=e(t('Clear search'))?>" hidden>×</button></div><p class="module-empty" data-module-empty hidden role="status"><?=e(t('No matching modules'))?></p></div>
<nav class="navigation" id="module-navigation" aria-label="<?=e(t('Modules'))?>">
<?php
// Task-oriented navigation; all existing authorized destinations remain
// available to the module search and keyboard command palette.
$primary=[
    'patients'=>'Patients','appointments'=>'Appointments','encounters'=>'Clinical encounters',
    'admissions'=>'Admissions','prescriptions'=>'Pharmacy','labs'=>'Laboratory',
    'radiology'=>'Radiology','staff'=>'Doctors & staff','invoices'=>'Billing & invoices',
];
$sections=[['Overview',[
    ['dashboard','/dashboard','grid','Command center',''],
    ['workspace','/workspace','grid','All modules',''],
]]];
$care=[];$diagnosticNav=[];$management=[];
foreach($primary as $k=>$label){
    if($k==='admissions'&&Auth::can('beds.view'))$care[]=['bed-board','/bed-board','bed','Wards & beds',''];
    if(!Auth::can($k.'.view')||!isset($modules[$k]))continue;
    $entry=[$k,'/modules/'.$k,$modules[$k]['icon'],$label,$modules[$k]['title']];
    if(in_array($k,['prescriptions','labs','radiology'],true))$diagnosticNav[]=$entry;
    elseif(in_array($k,['staff','invoices'],true))$management[]=$entry;
    else $care[]=$entry;
}
if(Auth::can('hr.view'))$management[]=['hr','/hr','staff','Employee management',''];
if(Auth::can('accounting.view'))$management[]=['accounting','/accounting','wallet','Finance & accounting',''];
if(Auth::can('finance.view')&&!Auth::can('accounting.view')&&!\App\Support\AccountingMigrator::ready())$management[]=['finance','/finance','wallet','Finance source register',''];
$sections[]=['Patient care',$care];
$sections[]=['Diagnostics & pharmacy',$diagnosticNav];
$sections[]=['Management',$management];
foreach($sections as [$sectionLabel,$entries]):
    if(!$entries)continue;
?>
<div class="nav-section" data-nav-section>
    <div class="nav-heading"><?=e(t($sectionLabel))?></div>
    <?php foreach($entries as [$k,$href,$symbol,$label,$keywords]): ?>
        <a data-nav-primary data-search-label="<?=e(t($keywords))?>" class="nav-item <?=$active===$k?'active':''?>" href="<?=e($href)?>" <?=$active===$k?'aria-current="page"':''?>><?=icon($symbol)?><span><?=e(t($label))?></span><?php if($k==='workspace'): ?><?=icon('chevron','nav-trailing')?><?php endif; ?></a>
    <?php endforeach; ?>
</div>
<?php endforeach; ?>
<?php $groups=[]; foreach($modules as $k=>$module) if(!isset($primary[$k])&&Auth::can($k.'.view')) $groups[$module['group']][$k]=$module; ?>
<?php if($groups): ?><div class="nav-section nav-more-section" data-nav-section><div class="nav-heading"><?=e(t('More modules'))?></div>
<?php foreach($groups as $group=>$entries): $open=isset($entries[$active]); ?>
<details class="nav-group" data-nav-group="<?=e($group)?>" <?=$open?'open':''?>><summary><?=e(t($group))?><?=icon('chevron')?></summary>
<?php foreach($entries as $k=>$module): ?><a class="nav-item <?=$active===$k?'active':''?>" href="/modules/<?=e($k)?>" <?=$active===$k?'aria-current="page"':''?>><?=icon($module['icon'])?><span><?=e(t($module['title']))?></span></a><?php endforeach; ?></details>
<?php endforeach; ?></div><?php endif; ?>
<div class="nav-section" data-nav-section><div class="nav-heading system-nav-heading"><?=e(t('System'))?></div>
<a data-nav-system href="/account#appearance" class="nav-item"><?=icon('settings')?><span><?=e(t('Appearance settings'))?></span></a>
<?php if(Auth::can('dashboard.view')): ?><a data-nav-system href="/printing" class="nav-item <?=$active==='printing'?'active':''?>" <?=$active==='printing'?'aria-current="page"':''?>><?=icon('print')?><span><?=e(t('Printing center'))?></span></a><?php endif; ?>
<?php if(Auth::can('reports.operations')||Auth::can('reports.finance')): ?><a data-nav-system href="/reports" class="nav-item <?=$active==='reports'?'active':''?>" <?=$active==='reports'?'aria-current="page"':''?>><?=icon('chart')?><span><?=e(t('Reports'))?></span></a><?php endif; ?>
<?php if(Auth::can('trash.manage')): ?><a data-nav-system href="/trash" class="nav-item <?=$active==='trash'?'active':''?>" <?=$active==='trash'?'aria-current="page"':''?>><?=icon('file')?><span><?=e(t('Trash'))?></span></a><?php endif; ?>
<?php if(Auth::can('audit.view')||Auth::can('accounting.audit')): ?><a data-nav-system href="/audit" class="nav-item <?=$active==='audit'?'active':''?>" <?=$active==='audit'?'aria-current="page"':''?>><?=icon('shield')?><span><?=e(t('Audit trail'))?></span></a><?php endif; ?>
<?php if(Auth::can('users.manage')): ?><a data-nav-system href="/roles" class="nav-item <?=$active==='roles'?'active':''?>" <?=$active==='roles'?'aria-current="page"':''?>><?=icon('shield')?><span><?=e(t('Roles & permissions'))?></span></a><?php endif; ?>
<?php if(Auth::can('users.manage')): ?><a data-nav-system href="/users" class="nav-item <?=$active==='users'?'active':''?>" <?=$active==='users'?'aria-current="page"':''?>><?=icon('staff')?><span><?=e(t('User access'))?></span></a><?php endif; ?>
</div></nav>
<div class="sidebar-bottom"><div class="environment"><span class="status-dot"></span><?=env('DEMO_MODE')==='true'?'Training workspace':'Local workspace'?></div><a class="user-card" href="/account"><span class="avatar"><?=e(initial($user['name']))?></span><span><strong><?=e($user['name'])?></strong><small><?=e(ucwords(str_replace('_',' ',$user['role'])))?></small></span><?=icon('settings')?></a></div>
</aside>
<div class="app-shell">
<a class="skip-link" href="#main"><?=e(t('Skip to content'))?></a>
<header class="topbar reference-header">
    <div class="reference-brand-group">
        <a class="reference-brand" href="/dashboard"><span class="reference-brand-mark"><?=icon('cross')?></span><strong>sehat<span> HMIS</span></strong></a>
    </div>
    <nav class="reference-primary-nav" aria-label="<?=e(t('Main navigation'))?>" data-primary-navigation>
        <?php
        $topLinks=[['dashboard','/dashboard','grid','Dashboard',null],['patients','/modules/patients','patients','Patients','patients.view'],['staff','/modules/staff','staff','Doctors & staff','staff.view'],['appointments','/modules/appointments','calendar','Appointments','appointments.view'],['bed-board','/bed-board','bed','Wards & beds','beds.view']];
        foreach($topLinks as [$navKey,$url,$symbol,$label,$permission]): if($permission!==null&&!Auth::can($permission))continue; ?>
        <a class="reference-nav-pill <?=$active===$navKey?'is-current':''?>" href="<?=e($url)?>" <?=$active===$navKey?'aria-current="page"':''?>><?=icon($symbol)?><span><?=e(t($label))?></span></a>
        <?php endforeach; ?>
        <a class="reference-nav-pill <?=$active==='workspace'?'is-current':''?>" href="/workspace" <?=$active==='workspace'?'aria-current="page"':''?>><?=icon('grid')?><span><?=e(t('All modules'))?></span></a>
    </nav>
    <div class="topbar-actions">
        <button type="button" class="icon-button reference-module-toggle" data-sidebar-toggle aria-controls="sidebar" aria-expanded="false" aria-haspopup="dialog" aria-label="<?=e(t('Open navigation'))?>" title="<?=e(t('Modules'))?>" hidden><?=icon('menu')?></button>

<?php if(!($user['must_change_password']??0)): ?><button type="button" class="workspace-launch-button" data-workspace-launch hidden aria-haspopup="dialog" aria-controls="workspace-command" aria-label="<?=e(t('Find a page or action'))?>"><?=icon('search')?><span><?=e(t('Find a page or action'))?></span><kbd aria-hidden="true">Ctrl K</kbd></button><?php endif; ?>
<?php if(Auth::can('patients.view')): ?><form class="global-search" method="get" action="/modules/patients"><?=icon('search')?><label class="sr-only" for="global-search"><?=e(t('Search patients'))?></label><input id="global-search" name="q" maxlength="150" placeholder="<?=e(t('Search patients'))?>" autocomplete="off"><button class="icon-button global-search-submit" type="submit" aria-label="<?=e(t('Search patients'))?>" title="<?=e(t('Search patients'))?>"><?=icon('arrow')?></button></form><?php endif; ?>
<details class="language-menu" data-language-menu>
<summary aria-label="<?=e(t('Change language'))?>"><span lang="<?=e(I18n::locale())?>"><?=e(['en'=>'EN','fa'=>'دری','ps'=>'پښتو'][I18n::locale()]??'EN')?></span><?=icon('chevron')?></summary>
<form method="post" action="/locale" class="language-options"><?=csrf()?>
<?php foreach(['en'=>'English','fa'=>'دری','ps'=>'پښتو'] as $locale=>$language): ?><button type="submit" name="locale" value="<?=e($locale)?>" lang="<?=e($locale)?>" <?=$locale===I18n::locale()?'aria-current="true"':''?>><span><?=e($language)?></span><?php if($locale===I18n::locale()): ?><?=icon('check')?><?php endif; ?></button><?php endforeach; ?>
</form></details>
<a class="reference-account" href="/account" aria-label="<?=e(t('Settings & account'))?>" title="<?=e(t('Settings & account'))?>"><span class="avatar"><?=e(initial($user['name']))?></span></a>
<form method="post" action="/logout" class="topbar-signout"><?=csrf()?><button class="icon-button" aria-label="<?=e(t('Sign out'))?>" title="<?=e(t('Sign out'))?>"><?=icon('logout')?></button></form>
</div></header>
<main id="main" class="main" tabindex="-1">
<div class="reference-current-location" aria-label="<?=e(t('Current page'))?>"><span><?=e(t('Workspace'))?></span><span aria-hidden="true">/</span><strong aria-current="location"><?=e(t($title))?></strong></div>
<?php if(Auth::can('patients.view')): ?><form class="mobile-patient-search" method="get" action="/modules/patients"><div class="search-input"><?=icon('search')?><label class="sr-only" for="mobile-patient-query"><?=e(t('Search patients'))?></label><input id="mobile-patient-query" name="q" maxlength="150" placeholder="<?=e(t('Search patients'))?>" autocomplete="off"></div><button type="submit" class="button"><?=e(t('Search'))?></button></form><?php endif; ?>
<div class="demo-strip"><span class="demo-label"><?=icon('alert')?><?=e(t(env('DEMO_MODE')==='true'?'Training':'Evaluation'))?></span><span class="demo-message"><?=e(t(env('DEMO_MODE')==='true'?'Synthetic training records':'Use synthetic data only'))?> · <?=e(t('Not validated for live clinical use'))?></span><span class="demo-end" dir="ltr">Asia/Kabul · AFN</span></div>
<?php if($errors): ?><div class="notice error hci-error-summary" role="alert" tabindex="-1" data-hci-error-summary><strong><?=e(t('Please review the following:'))?></strong><ul><?php foreach($errors as $error): ?><li><?=e($error)?></li><?php endforeach; ?></ul></div><?php endif; ?>
<?php if($flash): ?><div class="toast" role="status" data-toast><?=icon('check')?><span><?=e($flash)?></span><button class="icon-button" data-dismiss-toast aria-label="<?=e(t('Dismiss notification'))?>">×</button></div><?php endif; ?>
<?=$content?>
<footer class="footer"><span>Sehat HMIS <span class="footer-dot">·</span> Connected care, considered.</span><span>Local evaluation build · Asia/Kabul</span><a class="reference-back-top" href="#main"><?=e(t('Back to top'))?> ↑</a></footer>
</main>
</div>
<?php if(!($user['must_change_password']??0)) require ROOT.'/resources/views/partials/workspace-launcher.php'; ?>
</body></html>
