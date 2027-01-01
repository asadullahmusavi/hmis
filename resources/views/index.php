<?php
use App\Support\{Auth,View};
$filtered=$q!==''||$status!==''||$todayOnly||!empty($sectionFilters);
$lastPage=max(1,(int)ceil($count/$pageSize));
$first=$count?($page-1)*$pageSize+1:0;
$last=min($count,$page*$pageSize);
$pageNumbers=array_values(array_unique([1,...range(max(1,$page-2),min($lastPage,$page+2)),$lastPage]));
$parameters=['q'=>$q,'status'=>$status,'today'=>$todayOnly?'1':'','view'=>$view,'sort'=>$sort]+$sectionFilters;
if($pageSize!==20)$parameters['per_page']=(string)$pageSize;
$link=static function(array $changes=[]) use($parameters): string {
    return '?'.http_build_query(array_filter(array_replace($parameters,$changes),fn($v)=>$v!==''));
};
// Clear search and list filters without leaving the selected patient's scope.
$clearParameters=['view'=>$view];
if($pageSize!==20)$clearParameters['per_page']=(string)$pageSize;
if(isset($sectionFilters['patient_id']))$clearParameters['patient_id']=$sectionFilters['patient_id'];
if(isset($sectionFilters['invoice_id']))$clearParameters['invoice_id']=$sectionFilters['invoice_id'];
if(isset($sectionFilters['registry']))$clearParameters['registry']=$sectionFilters['registry'];
$clearHref='/modules/'.$key.'?'.http_build_query($clearParameters);
$filterChips=[];
if($q!=='')$filterChips['q']=t('Search').': '.$q;
if($status!=='')$filterChips['status']=t('Status').': '.t(ucwords(str_replace('_',' ',$status)));
if($todayOnly)$filterChips['today']=t('Today (Kabul)');
if($sort!=='default')$filterChips['sort']=t($sort==='newest'?'Newest records':'Oldest records');
if(isset($sectionFilters['clinician'])){
    $clinicianLabel='#'.$sectionFilters['clinician'];
    foreach($careClinicians as $clinician)if((string)$clinician['id']===$sectionFilters['clinician']){$clinicianLabel=$clinician['name'];break;}
    $filterChips['clinician']=t('Clinician').': '.$clinicianLabel;
}
if(isset($sectionFilters['visit_kind']))$filterChips['visit_kind']=t('Visit type').': '.t(ucfirst($sectionFilters['visit_kind']));
foreach(['from'=>'From date','through'=>'Through date'] as $dateKey=>$dateLabel)if(isset($sectionFilters[$dateKey]))$filterChips[$dateKey]=t($dateLabel).': '.$sectionFilters[$dateKey];
foreach(['department_id'=>'Department','priority'=>'Priority','day'=>'Order date','flag'=>'Result flag'] as $filterKey=>$filterLabel){
    if(!isset($sectionFilters[$filterKey]))continue;
    $filterValue=$sectionFilters[$filterKey];
    if($filterKey==='department_id')foreach($staffOverview['departments']??[] as $department){
        if((string)$department['id']===(string)$filterValue){$filterValue=$department['name'];break;}
    }
    $filterChips[$filterKey]=t($filterLabel).': '.($filterKey==='department_id'?$filterValue:($filterKey==='flag'&&$filterValue==='other'?t('Not critical (includes unflagged)'):t(ucwords(str_replace('_',' ',$filterValue)))));
}
$printKind=match($key){'invoices'=>'invoice','payments'=>'receipt','prescriptions'=>'prescription','labs'=>'lab','radiology'=>'imaging','admissions'=>'admission','patients'=>'patient','vitals'=>'vitals','encounters'=>'encounter',default=>null};
$searchLabel=match($key){
    'patients'=>'Find a patient','encounters'=>'Find a patient visit','invoices'=>'Find an invoice','payments'=>'Find a payment',
    'staff'=>'Find a staff member','labs'=>'Find a lab order','radiology'=>'Find an imaging order',
    default=>'Find a record',
};
$searchHint=match($key){
    'patients'=>'Name, patient ID (MRN), family name or phone',
    'invoices'=>Auth::can('patients.view')?'Invoice number, patient name or MRN':'Invoice number',
    'payments'=>Auth::can('patients.view')?'Receipt, invoice, patient name, MRN or transaction reference':'Receipt, invoice or transaction reference',
    'staff'=>'Name, code, job or department',
    'appointments'=>'Patient name, MRN or visit reason',
    'encounters'=>'Patient name, MRN, reason or diagnosis','labs'=>'Patient name, MRN or test name','radiology'=>'Patient name, MRN or imaging study',
    default=>isset($m['fields']['patient_id'])?'Patient name or MRN':(!empty($m['search'])?implode(', ',array_map([View::class,'label'],$m['search'])):(isset($m['fields']['name'])?'Name':'Record ID')),
};
$searchPlaceholder=match($key){'patients'=>'Name, MRN or phone','appointments'=>'Patient name or MRN','encounters'=>'Patient name, MRN or diagnosis',default=>$searchHint};
$advancedKeys=array_intersect_key($filterChips,array_flip(['sort','department_id','priority','day','flag','from','through','clinician','visit_kind']));
$advancedCount=count($advancedKeys)+($pageSize!==20?1:0);
$quickCare=static function(array $record)use($key,$patientIdentities):?array {
    if($key==='encounters'&&($record['status']??'')==='open'&&Auth::can('encounters.write')&&Auth::can('encounters.view')&&
        (Auth::user()['role']==='admin'||(int)$record['clinician_id']===Auth::id()))
        return ['/modules/encounters/'.$record['id'].'/edit','Continue visit'];
    if(!Auth::can('patients.view'))return null;
    $canVisit=Auth::can('encounters.write')&&Auth::can('encounters.view');
    if($key==='patients'&&($record['registry_state']??'active')==='active'){
        if($canVisit)return ['/modules/encounters/create?patient_id='.$record['id'],'Start patient visit'];
        if(Auth::can('appointments.write')&&Auth::can('appointments.view'))return ['/modules/appointments/create?patient_id='.$record['id'],'Book appointment'];
    }
    if($canVisit&&$key==='appointments'&&($record['status']??'')==='arrived'){
        $identity=$patientIdentities[(int)$record['patient_id']]??null;
        if($identity&&empty($identity['registry_state']))return ['/modules/encounters/create?patient_id='.$record['patient_id'],'Start patient visit'];
    }
    return null;
};
// Presentation columns: keep both patient identifiers in one identity cell.
// Every other value and every authorized action remains available.
$tableColumns=$key==='patients'?['name',...array_values(array_diff($m['columns'],['name','mrn']))]:$m['columns'];
$cellKind=static function(string $column)use($m,$key):string {
    if(($key==='patients'&&$column==='name')||$column==='patient_id')return 'identity';
    if(str_ends_with($column,'_minor'))return 'amount';
    if(in_array($column,['status','priority','result_flag'],true))return 'status';
    if($column==='date_of_birth')return 'birth';
    if(str_ends_with($column,'_at')||($m['fields'][$column]['type']??'')==='date')return 'date';
    if(in_array($column,['number','receipt_number','mrn','staff_code','code','asset_tag','unit_number','batch_number','phone'],true))return 'code';
    if(($m['fields'][$column]['type']??'')==='select'||in_array($column,['sex','kind','province','duration_minutes','quantity_available'],true))return 'short';
    return 'text';
};
$createLabel=match($key){'patients'=>'New patient','encounters'=>'Start patient visit','appointments'=>'Book appointment','admissions'=>'Admit patient','staff'=>'Add staff','beds'=>'Create bed','labs'=>'New lab order','radiology'=>'New imaging order','invoices'=>'Create invoice','payments'=>'Record payment',default=>'Create record'};
?>
<section class="page-heading module-heading register-page-heading">
    <div class="module-heading-main">
        <span class="module-page-icon"><?=icon($m['icon'])?></span>
        <div>
            <div class="eyebrow"><?=e(t($m['group']))?></div>
            <h1><?=e(t($key==='staff'?'Doctors & staff':($key==='encounters'?'Patient visits (encounters)':$m['title'])))?></h1>
            <p><?=e(t($description))?></p>
        </div>
    </div>
    <div class="heading-actions">
        <?php if($key==='staff'&&Auth::can('hr.view')): ?><a class="button" href="/hr"><?=icon('staff')?>Employee management</a><?php endif; ?>
        <?php if (in_array($key,['beds','wards','admissions'],true)&&Auth::can('beds.view')): ?>
            <a class="button" href="/bed-board"><?=icon('bed')?><?=e(t('Bed board'))?></a>
        <?php endif; ?>
        <?php if (Auth::can($key.'.write')): ?>
            <a class="button primary" href="/modules/<?=e($key)?>/create<?=e(isset($sectionFilters['patient_id'])?'?'.http_build_query(['patient_id'=>$sectionFilters['patient_id']]):(isset($sectionFilters['invoice_id'])?'?'.http_build_query(['invoice_id'=>$sectionFilters['invoice_id']]):''))?>"><?=icon('plus')?><?=e(t($createLabel))?></a>
        <?php endif; ?>
    </div>
</section>

<?php if($key==='encounters'): ?><section class="panel visit-guide"><span class="icon-tile blue"><?=icon('heart')?></span><div><strong><?=e(t('Patient visit workflow'))?></strong><p><?=e(t('Open visits are in progress. Signed visits are complete and locked against editing.'))?></p></div></section><?php endif; ?>
<?php if($key==='blood'): ?><div class="notice warning">Inventory tracking only. Availability is not a crossmatch, compatibility decision, or authorization to transfuse.</div><?php endif; ?>
<?php if($key==='stock'): ?><div class="notice info">Only unexpired stock is eligible for dispensing. Receipts are append-only; batch balances change through recorded dispensing.</div><?php endif; ?>
<?php if($key==='beds'): ?><div class="notice info bed-directory-notice"><?=icon('bed')?><div><strong><?=e(t('Physical bed status'))?></strong><p><?=e(t('Directory statuses describe physical beds. Open the bed board for actual occupancy.'))?></p></div></div><?php endif; ?>

<?php if($staffOverview!==null): require ROOT.'/resources/views/clinical/staff-summary.php'; ?>
<div class="staff-department-section"><?php require ROOT.'/resources/views/clinical/staff-departments.php'; ?></div>
<?php endif; ?>
<?php if($diagnostics!==null): require ROOT.'/resources/views/clinical/diagnostics-summary.php';endif; ?>

<?php if(in_array($key,['invoices','payments'],true)): ?>
    <nav class="billing-nav" aria-label="<?=e(t('Billing workspace'))?>">
        <?php if(Auth::can('invoices.view')): ?><a href="/modules/invoices" <?=$key==='invoices'?'aria-current="page"':''?>><?=e(t('Invoices'))?></a><?php endif; ?>
        <?php if(Auth::can('payments.view')): ?><a href="/modules/payments" <?=$key==='payments'?'aria-current="page"':''?>><?=e(t('Payments'))?></a><?php endif; ?>
        <?php if(Auth::can('services.view')): ?><a href="/modules/services"><?=e(t('Service catalog'))?></a><?php endif; ?>
        <?php if(Auth::can('dashboard.view')): ?><a href="/printing"><?=e(t('Printing center'))?></a><?php endif; ?>
    </nav>
    <?php if($billingSummary!==null): ?>
    <section class="billing-summary" aria-label="<?=e(t('Filtered billing totals'))?>">
        <div><span><?=e(t('Matching documents'))?></span><strong class="numeric"><?=number_format((int)$billingSummary['documents'])?></strong></div>
        <?php if($key==='invoices'): ?>
        <?php foreach(['billed'=>'Invoice total','paid'=>'Recorded payments','balance'=>'Outstanding balance'] as $field=>$label): ?><div><span><?=e(t($label))?></span><strong class="numeric" dir="ltr"><?=e(money((int)$billingSummary[$field]))?></strong></div><?php endforeach; ?>
        <?php else: ?><div><span><?=e(t('Amount received'))?></span><strong class="numeric" dir="ltr"><?=e(money((int)$billingSummary['received']))?></strong></div><?php endif; ?>
    </section><p class="billing-scope-note"><?=e(t($key==='invoices'?'Totals for all matching non-void invoices, not only this page.':'Totals for all matching payments, not only this page.'))?></p>
    <?php endif; ?>
<?php endif; ?>
<?php if($statuses): ?>
    <nav class="module-status-summary register-status-nav" aria-label="<?=e(t('Filter by status'))?>">
        <a class="status-summary-card <?=$status===''?'selected':''?>" data-status="all" href="<?=e($link(['status'=>'']))?>" <?=$status===''?'aria-current="true"':''?>>
            <span class="status-card-top"><span class="status-card-dot" aria-hidden="true"><?=icon('grid')?></span><span class="status-card-label"><?=e(t('All statuses'))?></span><?=icon('check','status-card-selected icon')?></span>
            <strong class="numeric"><?=number_format(array_sum($statusCounts))?></strong>
        </a>
        <?php foreach($statusCounts as $s=>$amount):
            // Use the same status meanings as the shared badge helper.
            $tone=badge_tone($s);
        ?>
            <a class="status-summary-card <?=$status===$s?'selected':''?>" data-status="<?=e($s)?>" data-tone="<?=e($tone)?>" href="<?=e($link(['status'=>$s]))?>" <?=$status===$s?'aria-current="true"':''?>>
                <span class="status-card-top"><span class="status-card-dot" aria-hidden="true"></span><span class="status-card-label"><?=e(t(ucwords(str_replace('_',' ',$s))))?></span><?=icon('check','status-card-selected icon')?></span>
                <strong class="numeric"><?=number_format($amount)?></strong>
            </a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<section class="panel records-panel" id="clinical-record-list">
    <?php if($filterChips): ?><div class="hci-filter-summary"><div class="workspace-filter-chips"><span><?=icon('search')?><?=e(t('Filters are applied'))?></span><?php foreach($filterChips as $filterKey=>$caption): ?><a class="workspace-filter-chip" href="<?=e($link([$filterKey=>$filterKey==='sort'?'default':'']))?>" aria-label="<?=e(t('Remove filter').' — '.$caption)?>"><span><?=e($caption)?></span><span aria-hidden="true" class="chip-remove">×</span></a><?php endforeach; ?></div><a class="text-link" href="<?=e($clearHref)?>"><?=e(t('Clear filters'))?></a></div><?php endif; ?>
    <div class="list-toolbar compact-register-toolbar">
        <form class="search-form" method="get" role="search">
            <div class="records-panel-heading register-count">
                <div><h2><?=e(t('Records'))?> <span class="inline-count numeric"><?=number_format($count)?></span></h2><p class="muted"><span class="numeric" dir="ltr"><?=$first?>–<?=$last?> / <?=number_format($count)?></span></p></div>
            </div>
            <?php if($key==='patients'&&\App\Services\PatientRegistry::ready()): ?>
            <nav class="view-switch" data-register-registry aria-label="<?=e(t('Patient registry status'))?>">
                <?php foreach(['active'=>['Active','Active patients'],'archived'=>['Archived','Archived patients'],'merged'=>['Merged','Merged duplicates'],'all'=>['All','All registrations']] as $state=>[$short,$label]): ?>
                    <a href="<?=e($link(['registry'=>$state==='active'?'':$state,'page'=>'']))?>" title="<?=e(t($label))?>" aria-label="<?=e(t($label))?>" <?=($sectionFilters['registry']??'active')===$state?'aria-current="true"':''?>><?=e(t($short))?></a>
                <?php endforeach; ?>
            </nav>
            <?php endif; ?>
            <input type="hidden" name="view" value="<?=e($view)?>"><?php if(isset($sectionFilters['registry'])): ?><input type="hidden" name="registry" value="<?=e($sectionFilters['registry'])?>"><?php endif; ?>
            <?php if(isset($sectionFilters['patient_id'])): ?><input type="hidden" name="patient_id" value="<?=e($sectionFilters['patient_id'])?>"><?php endif; ?>
            <?php if(isset($sectionFilters['invoice_id'])): ?><input type="hidden" name="invoice_id" value="<?=e($sectionFilters['invoice_id'])?>"><?php endif; ?>
            <div class="register-search-main">
                <div class="filter-field register-query-field">
                    <label class="sr-only" for="list-search"><?=e(t($searchLabel))?></label>
                    <div class="search-input"><?=icon('search')?>
                        <input id="list-search" name="q" type="search" maxlength="150" value="<?=e($q)?>" placeholder="<?=e(t($searchPlaceholder))?>" title="<?=e(t($searchHint))?>" aria-describedby="list-search-help" autocomplete="off">
                        <button type="button" class="icon-button hci-clear-search" data-clear-search aria-label="<?=e(t('Clear typed search'))?>" hidden>×</button>
                    </div>
                </div>
            <?php if($statuses): ?>
                <div class="filter-field"><label class="sr-only" for="status-filter"><?=e(t('Status'))?></label>
                    <select id="status-filter" name="status">
                        <option value=""><?=e(t('All statuses'))?></option>
                        <?php foreach($statuses as $s): ?><option value="<?=e($s)?>" <?=$status===$s?'selected':''?>><?=e(t(ucwords(str_replace('_',' ',$s))))?></option><?php endforeach; ?>
                    </select>
                </div>
            <?php endif; ?>

            <?php if($key==='appointments'): ?>
                <div class="filter-field"><label class="sr-only" for="date-filter"><?=e(t('Date'))?></label>
                    <select name="today" id="date-filter">
                        <option value=""><?=e(t('All dates'))?></option>
                        <option value="1" <?=$todayOnly?'selected':''?>><?=e(t('Today (Kabul)'))?></option>
                    </select>
                </div>
            <?php endif; ?>
                <div class="register-search-actions">
                    <button class="button primary" type="submit"><?=icon('search')?><?=e(t('Search'))?></button>
                    <?php if($filterChips): ?><a class="button" href="<?=e($clearHref)?>"><?=e(t('Reset filters'))?></a><?php endif; ?>
                </div>
                <p class="register-search-help sr-only" id="list-search-help"><?=e(t('Search by'))?>: <?=e(t($searchHint))?>.</p>
            </div>
        <nav class="view-switch" data-register-view aria-label="<?=e(t('Display mode'))?>">
            <a href="<?=e($link(['view'=>'table','page'=>$page]))?>" <?=$view==='table'?'aria-current="true"':''?>><?=icon('file')?><?=e(t('Table'))?></a>
            <a href="<?=e($link(['view'=>'cards','page'=>$page]))?>" <?=$view==='cards'?'aria-current="true"':''?>><?=icon('grid')?><?=e(t('Cards'))?></a>
        </nav>
            <details class="register-advanced" data-register-advanced <?=$advancedCount?'open':''?>>
                <summary><?=icon('filter')?><span><?=e(t('More filters'))?></span><?php if($advancedCount): ?><span class="filter-count numeric"><?=$advancedCount?></span><?php endif; ?><?=icon('chevron','filter-chevron')?></summary>
                <div class="register-advanced-fields">
            <?php if($staffOverview!==null): ?>
                <div class="filter-field"><label for="staff-department">Department</label><select id="staff-department" name="department_id"><option value="">All departments</option><?php foreach($staffOverview['departments'] as $dep): ?><option value="<?=e($dep['id'])?>" <?=($sectionFilters['department_id']??'')===(string)$dep['id']?'selected':''?>><?=e($dep['name'])?></option><?php endforeach; ?></select></div>
            <?php endif; ?>
            <?php if($diagnostics!==null): ?>
                <div class="filter-field"><label for="diagnostic-priority">Priority</label><select id="diagnostic-priority" name="priority"><option value="">All priorities</option><?php foreach(['routine','urgent'] as $p): ?><option value="<?=$p?>" <?=($sectionFilters['priority']??'')===$p?'selected':''?>><?=e(ucfirst($p))?></option><?php endforeach; ?></select></div>
                <div class="filter-field"><label for="diagnostic-day">Order date</label><select id="diagnostic-day" name="day"><option value="">All dates</option><option value="today" <?=($sectionFilters['day']??'')==='today'?'selected':''?>>Today (Kabul)</option></select></div>
                <?php if($key==='labs'): ?><div class="filter-field"><label for="diagnostic-flag">Result flag</label><select id="diagnostic-flag" name="flag"><option value="">All flags</option><option value="critical" <?=($sectionFilters['flag']??'')==='critical'?'selected':''?>><?=e(t('Critical (recorded)'))?></option><option value="other" <?=($sectionFilters['flag']??'')==='other'?'selected':''?>><?=e(t('Not critical (includes unflagged)'))?></option></select></div><?php endif; ?>
            <?php endif; ?>
            <?php if(in_array($key,['appointments','encounters'],true)): ?>
                <div class="filter-field"><label for="care-clinician"><?=e(t('Clinician'))?></label><select id="care-clinician" name="clinician"><option value=""><?=e(t('All clinicians'))?></option>
                <?php $matchedClinician=false;foreach($careClinicians as $clinician):$selected=($sectionFilters['clinician']??'')===(string)$clinician['id'];$matchedClinician=$matchedClinician||$selected; ?><option value="<?=e($clinician['id'])?>" <?=$selected?'selected':''?>><?=e($clinician['name'])?></option><?php endforeach; ?>
                <?php if(isset($sectionFilters['clinician'])&&!$matchedClinician): ?><option value="<?=e($sectionFilters['clinician'])?>" selected>#<?=e($sectionFilters['clinician'])?></option><?php endif; ?></select></div>
                <?php if($key==='encounters'): ?><div class="filter-field"><label for="care-kind"><?=e(t('Visit type'))?></label><select name="visit_kind" id="care-kind"><option value=""><?=e(t('All visit types'))?></option><?php foreach($m['fields']['kind']['options'] as $kind): ?><option value="<?=e($kind)?>" <?=($sectionFilters['visit_kind']??'')===$kind?'selected':''?>><?=e(t(ucfirst($kind)))?></option><?php endforeach; ?></select></div><?php endif; ?>
            <?php endif; ?>
            <?php if(in_array($key,['appointments','encounters','invoices','payments'],true)): ?>
                <div class="filter-field billing-date-filter"><label for="billing-from"><?=e(t('From date'))?></label><input type="date" id="billing-from" name="from" value="<?=e($sectionFilters['from']??'')?>" min="1900-01-01" max="2199-12-31"></div>
                <div class="filter-field billing-date-filter"><label for="billing-through"><?=e(t('Through date'))?></label><input type="date" id="billing-through" name="through" value="<?=e($sectionFilters['through']??'')?>" min="1900-01-01" max="2199-12-31"></div>
                <?php if($key==='appointments'): ?><p class="care-filter-help"><?=e(t('A custom date range overrides Today. Results use appointment start time (Kabul).'))?></p><?php elseif($key==='encounters'): ?><p class="care-filter-help"><?=e(t('Date range uses the visit date, or the recorded date if no visit date was entered.'))?></p><?php endif; ?>
            <?php endif; ?>
            <div class="filter-field">
                <label for="sort-filter"><?=e(t('Sort by'))?></label>
                <select name="sort" id="sort-filter">
                    <option value="default" <?=$sort==='default'?'selected':''?>><?=e(t('Default order'))?></option>
                    <option value="newest" <?=$sort==='newest'?'selected':''?>><?=e(t('Newest records'))?></option>
                    <option value="oldest" <?=$sort==='oldest'?'selected':''?>><?=e(t('Oldest records'))?></option>
                </select>
            </div>
            <div class="filter-field page-size-field"><label for="page-size"><?=e(t('Rows per page'))?></label><select name="per_page" id="page-size"><?php foreach([20,50,100] as $size): ?><option value="<?=$size?>" <?=$pageSize===$size?'selected':''?>><?=$size?></option><?php endforeach; ?></select></div>

                    <button class="button compact" type="submit"><?=e(t('Apply filters'))?></button>
                </div>
            </details>
        </form>
    </div>

    <?php if(isset($sectionFilters['invoice_id'])): ?><p class="clinical-filter-context"><?=e(t('Invoice'))?> #<?=e($sectionFilters['invoice_id'])?> · <a class="text-link" href="/modules/payments"><?=e(t('Clear filters'))?></a></p><?php endif; ?>
    <?php if(isset($sectionFilters['patient_id'])): ?><div class="clinical-filter-context care-scope"><div><span>Showing records for patient #<?=e($sectionFilters['patient_id'])?> only.</span><?php if($scopePatient): ?><strong dir="auto"><?=e($scopePatient['name'])?></strong><span class="record-code" dir="ltr"><?=e($scopePatient['mrn'])?></span><?php endif; ?></div><div class="care-scope-actions"><?php if($scopePatient): ?><a class="text-link" href="/modules/patients/<?=e($scopePatient['id'])?>"><?=e(t('Patient profile'))?></a><?php endif; ?><a class="text-link" href="/modules/<?=e($key)?>"><?=e(t('Clear patient scope'))?></a></div></div><?php endif; ?>
    <?php if($rows && $view==='table'&&$diagnostics!==null): ?>
        <?php require ROOT.'/resources/views/clinical/diagnostics-table.php'; ?>
    <?php elseif($rows && $view==='table'): ?>
        <div class="table-hint"><?=e(t('Scroll horizontally to see all columns'))?></div>
        <div class="table-scroll records-table-region" tabindex="0" role="region" aria-label="<?=e(t($m['title']))?>">
            <table class="register-data-table" data-register-module="<?=e($key)?>">
                <thead><tr>
                    <?php foreach($tableColumns as $column): $kind=$cellKind($column); ?><th scope="col" data-col="<?=e($column)?>" data-cell-kind="<?=e($kind)?>" class="<?=$kind==='amount'?'money-cell':''?>"><?=e($key==='patients'&&$column==='name'?t('Patient'):($key==='patients'&&$column==='date_of_birth'?t('Age / date of birth'):View::label($column)))?></th><?php endforeach; ?>
                    <th scope="col" class="register-action-column"><?=e(t('Actions'))?></th>
                </tr></thead>
                <tbody>
                    <?php foreach($rows as $row): ?>
                        <tr>
                            <?php foreach($tableColumns as $j=>$column): $kind=$cellKind($column); ?>
                                <td data-col="<?=e($column)?>" data-cell-kind="<?=e($kind)?>" class="<?=$kind==='amount'?'money-cell numeric':($kind==='status'?'status-cell':'')?>">
                                    <?php if($key==='patients'&&$column==='name'): ?>
                                        <div class="register-identity">
                                            <span class="register-avatar" aria-hidden="true"><?=e(initial($row['name']))?></span>
                                            <div class="register-identity-copy"><a class="table-link register-name" dir="auto" href="/modules/patients/<?=$row['id']?>"><?=e($row['name'])?></a><small class="record-code" dir="ltr"><?=e($row['mrn'])?></small><?php if(($row['registry_state']??'active')!=='active'): ?><?=badge($row['registry_state'])?><?php endif; ?></div>
                                        </div>
                                    <?php elseif($j===0&&$column==='patient_id'&&isset($patientIdentities[(int)$row['patient_id']])): $identity=$patientIdentities[(int)$row['patient_id']]; ?>
                                        <div class="register-identity"><span class="register-avatar" aria-hidden="true"><?=e(initial($identity['name']))?></span><div class="register-identity-copy"><a class="table-link register-name" dir="auto" href="/modules/<?=e($key)?>/<?=$row['id']?>"><?=e($identity['name'])?></a><small class="record-code" dir="ltr"><?=e($identity['mrn'])?></small></div></div>
                                    <?php elseif($j===0): ?><a class="table-link register-name" href="/modules/<?=e($key)?>/<?=$row['id']?>"><?=View::display($column,$row[$column]??null,$m['fields'][$column]??null)?></a>
                                    <?php elseif($key==='patients'&&$column==='date_of_birth'): require ROOT.'/resources/views/partials/patient-birth-summary.php'; ?>
                                    <?php elseif($column==='sex'&&!empty($row[$column])): ?><?=e(t(ucfirst($row[$column])))?>
                                    <?php else: ?><span class="register-cell-value"><?=View::display($column,$row[$column]??null,$m['fields'][$column]??null)?></span><?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                            <td class="register-action-column"><?php
                                $actionRecord=$row;$actionModule=$key;$actionQuick=$quickCare($row);$actionPrint=$printKind;$actionMode='table';$actionOpenLabel='Open';
                                require ROOT.'/resources/views/partials/register-row-actions.php';
                            ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif($rows&&$staffOverview!==null): ?>
        <?php require ROOT.'/resources/views/clinical/staff-cards.php'; ?>
    <?php elseif($rows): ?>
        <div class="module-card-grid">
            <?php foreach($rows as $row): $firstColumn=$key==='patients'?'name':$m['columns'][0]; ?>
                <article class="module-record-card">
                    <header>
                        <div>
                            <span class="eyebrow"><?=e(View::label($firstColumn))?></span>
                            <h3><a class="table-link" href="/modules/<?=e($key)?>/<?=$row['id']?>"><?=View::display($firstColumn,$row[$firstColumn]??null,$m['fields'][$firstColumn]??null)?></a></h3>
                        </div>
                        <?php if($key==='patients'&&($row['registry_state']??'active')!=='active'): ?><?=badge($row['registry_state'])?><?php endif; ?><?php if(in_array('status',$m['columns'],true)&&isset($row['status'])): ?><?=badge($row['status'])?><?php endif; ?>
                    </header>
                    <dl>
                        <?php foreach($m['columns'] as $column): if($column===$firstColumn||$column==='status') continue; ?>
                            <div><dt><?=e($key==='patients'&&$column==='date_of_birth'?t('Age / date of birth'):View::label($column))?></dt><dd><?php if($key==='patients'&&$column==='date_of_birth'): require ROOT.'/resources/views/partials/patient-birth-summary.php'; else: ?><?=View::display($column,$row[$column]??null,$m['fields'][$column]??null)?><?php endif; ?></dd></div>
                        <?php endforeach; ?>
                    </dl>
                    <?php
                    $actionRecord=$row;$actionModule=$key;$actionQuick=$quickCare($row);$actionPrint=$printKind;$actionMode='card';$actionOpenLabel='Open';
                    require ROOT.'/resources/views/partials/register-row-actions.php';
                    ?>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-state register-empty-state">
            <span class="icon-tile soft"><?=icon($m['icon'])?></span>
            <h3><?=e(t($filtered?'No matching records':'No records yet'))?></h3>
            <p><?=e(t($filtered?'Check the spelling, use a shorter search, or reset the filters.':'There are no records to display.'))?></p>
            <?php if($filterChips): ?><a class="button" href="<?=e($clearHref)?>"><?=e(t('Clear'))?></a>
            <?php elseif(Auth::can($key.'.write')): ?><a class="button primary" href="/modules/<?=e($key)?>/create<?=e(isset($sectionFilters['patient_id'])?'?'.http_build_query(['patient_id'=>$sectionFilters['patient_id']]):(isset($sectionFilters['invoice_id'])?'?'.http_build_query(['invoice_id'=>$sectionFilters['invoice_id']]):''))?>"><?=icon('plus')?><?=e(t($createLabel))?></a><?php endif; ?>
        </div>
    <?php endif; ?>
    <nav class="pagination register-pagination" aria-label="<?=e(t('Record pages'))?>">
        <span><?=e(t('Records'))?> <b class="numeric" dir="ltr"><?=$first?>–<?=$last?></b> / <?=number_format($count)?> · <?=e(t('Page'))?> <?=$page?> / <?=$lastPage?></span>
        <div>
            <?php if($page>1): ?><a class="button compact" href="<?=e($link(['page'=>$page-1]))?>"><?=e(t('Previous'))?></a><?php endif; ?>
            <?php if($lastPage>1): ?><div class="register-page-numbers"><?php $prevNumber=0;foreach($pageNumbers as $number): ?>
                <?php if($prevNumber&&$number>$prevNumber+1): ?><span aria-hidden="true">…</span><?php endif; ?>
                <a class="button compact" href="<?=e($link(['page'=>$number]))?>" aria-label="<?=e(t('Page').' '.$number)?>" <?=$number===$page?'aria-current="page"':''?>><?=$number?></a>
            <?php $prevNumber=$number;endforeach; ?></div><?php endif; ?>
            <?php if($page<$lastPage): ?><a class="button compact" href="<?=e($link(['page'=>$page+1]))?>"><?=e(t('Next'))?></a><?php endif; ?>
        </div>
    </nav>
</section>

<?php if($diagnostics!==null): require ROOT.'/resources/views/clinical/diagnostics-detail.php';endif; ?>
