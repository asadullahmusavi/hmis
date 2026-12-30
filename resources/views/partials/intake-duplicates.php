<?php $candidates=$duplicateReview['candidates']??[]; ?>
<div class="intake-review" id="duplicate-review" data-duplicate-review
    data-idle="<?=e(t('Search for possible matches before registering. The server checks again when you save.'))?>"
    data-none="<?=e(t('No matching name or phone found. This does not prove the person is new.'))?>"
    data-found="<?=e(t('Possible matches found. Review before continuing.'))?>"
    data-more="<?=e(t('Only the first 12 matches are shown. Search the registry for additional candidates.'))?>"
    data-failed="<?=e(t('Lookup could not be completed. The server will still check when you save.'))?>"
    data-open="<?=e(t('Open patient record'))?>"
    data-checking="<?=e(t('Checking records…'))?>"
    data-not-recorded="<?=e(t('Not recorded'))?>"
    data-estimated="<?=e(t('Estimated'))?>"
    data-phone-match="<?=e(t('Phone matches'))?>">
    <header><div><h4><?=e(t('Check existing patients'))?></h4><p><?=e(t('Exact name or matching phone may identify an existing record. A shared name or phone is not proof of duplication.'))?></p></div>
        <button type="button" class="button compact" data-duplicate-check hidden><?=icon('search')?><?=e(t('Check matches'))?></button></header>
    <p class="intake-status" data-duplicate-status role="status"><?=e(t($candidates?'Possible matches found. Review before continuing.':($duplicateReview?'No matching name or phone found. This does not prove the person is new.':'Search for possible matches before registering. The server checks again when you save.')))?></p>
    <div class="intake-candidates" data-duplicate-candidates>
        <?php foreach($candidates as $person): ?><article class="intake-candidate"><div><strong dir="auto"><?=e($person['name'])?></strong><p><bdi><?=e($person['mrn'])?></bdi> · <?=e($person['date_of_birth']??t('Not recorded'))?><?php if($person['birth_date_estimated']==='estimated'&&$person['date_of_birth']): ?> (<?=e(t('Estimated'))?>)<?php endif; ?> · <?=e(t(ucfirst($person['sex'])))?></p><small><?=e($person['father_name']??'')?> · <?=e(t($person['province']))?><?php if($person['phone_match']): ?> · <?=e(t('Phone matches'))?><?php endif; ?><?php if(($person['registry_state']??'active')!=='active'): ?> · <?=e(t(ucfirst($person['registry_state'])))?><?php endif; ?></small></div><a class="button compact" href="/modules/patients/<?=(int)$person['id']?>"><?=e(t('Open patient record'))?></a></article><?php endforeach; ?>
    </div>
    <p class="muted" data-duplicate-more <?=($duplicateReview['more']??false)?'':'hidden'?>><?=e(t('Only the first 12 matches are shown. Search the registry for additional candidates.'))?></p>
    <input type="hidden" name="_duplicate_token" value="<?=e($duplicateReview['token']??'')?>">
    <label class="checkbox-label intake-override" data-duplicate-ack <?=$candidates?'':'hidden'?>><input type="checkbox" name="_duplicate_ack" value="1" <?=$candidates?'required':'disabled'?>><span><?=e(t('I reviewed these candidates and confirm this is a different person.'))?></span></label>
</div>
