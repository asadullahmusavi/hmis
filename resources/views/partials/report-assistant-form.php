<?php
use App\Services\ReportAssistant;
$assistantFormId=$assistantFormId??'assistant-page';
$assistantExamples=ReportAssistant::examples();
?>
<div class="assistant-workspace" data-assistant-workspace
    data-working="<?=e(t('Generating report from the local database…'))?>"
    data-ready="<?=e(t('Report generated.'))?>"
    data-failed="<?=e(t('The report could not be loaded. Check your connection or sign in again, then retry.'))?>"
    data-timeout="<?=e(t('The report request timed out. Try again.'))?>"
    data-date="<?=e(t('Date'))?>"
    data-total="<?=e(t('Total'))?>"
    data-breakdown="<?=e(t('Appointment status breakdown'))?>"
    data-range="<?=e(t('Report period'))?>"
    data-generated="<?=e(t('Generated'))?>"
    data-source="<?=e(t('Local database · read-only report'))?>"
    data-daily="<?=e(t('Daily breakdown'))?>"
    data-notes="<?=e(t('About these figures'))?>">
    <div class="assistant-intro">
        <span class="assistant-intro-icon"><?=icon('assistant')?></span>
        <div><h3><?=e(t('What report do you need?'))?></h3><p><?=e(t('Ask in everyday language. HMIS AI uses your permitted local data, not an external AI service.'))?></p></div>
    </div>
    <form method="post" action="/assistant/report" data-assistant-query-form class="assistant-query-form">
        <?=csrf()?>
        <label for="<?=e($assistantFormId)?>-query"><?=e(t('Describe your report'))?></label>
        <div class="assistant-composer">
            <textarea id="<?=e($assistantFormId)?>-query" name="query" rows="3" maxlength="400" required placeholder="<?=e(t('Generate a report of patients and appointments for the last 3 days'))?>" data-assistant-query autocomplete="off"><?=e($assistantQuery??'')?></textarea>
            <div class="assistant-composer-footer">
                <small><?=e(t('Read-only reports · Up to 90 days'))?></small>
                <button class="button primary assistant-submit" type="submit" data-assistant-submit><?=icon('assistant')?><span><?=e(t('Generate report'))?></span></button>
            </div>
        </div>
    </form>
    <?php if($assistantExamples): ?>
    <div class="assistant-examples">
        <h4><?=e(t('Try a report'))?></h4>
        <div class="assistant-example-grid"><?php foreach($assistantExamples as $example): ?>
            <button type="button" class="assistant-example" data-assistant-example="<?=e(t($example))?>"><?=icon('chart')?><span><?=e(t($example))?></span><?=icon('arrow')?></button>
        <?php endforeach; ?></div>
    </div>
    <?php endif; ?>
    <p class="assistant-status" data-assistant-status role="status" aria-live="polite"></p>
    <div data-assistant-error class="notice error assistant-error" role="alert" <?=empty($assistantError)?'hidden':''?>><?=e($assistantError??'')?></div>
    <section class="assistant-result" data-assistant-result aria-label="<?=e(t('Report results'))?>" <?=empty($assistantReport)?'hidden':''?>>
        <div class="assistant-result-header">
            <div><h3><?=e(t('Report results'))?></h3><p data-assistant-period><?php if(!empty($assistantReport)): ?><?=e($assistantReport['start'].' — '.$assistantReport['end'].' · '.$assistantReport['timezone'])?><?php endif; ?></p></div>
            <button type="button" class="button compact assistant-download" data-assistant-download hidden><?=icon('download')?><?=e(t('Download CSV'))?></button>
        </div>
        <div class="assistant-result-content" data-assistant-content>
        <?php if(!empty($assistantReport)): ?>
            <div class="assistant-metrics"><?php foreach($assistantReport['metrics'] as $metric): ?><div class="assistant-metric"><span><?=e($metric['label'])?></span><strong dir="ltr"><?=e($metric['display'])?></strong></div><?php endforeach; ?></div>
            <?php if($assistantReport['appointment_statuses']): ?>
            <h4><?=e(t('Appointment status breakdown'))?></h4><div class="assistant-status-grid"><?php foreach($assistantReport['appointment_statuses'] as $status): ?><div><span><?=e($status['label'])?></span><strong class="numeric"><?=e($status['total'])?></strong></div><?php endforeach; ?></div>
            <?php endif; ?>
            <h4><?=e(t('Daily breakdown'))?></h4>
            <div class="assistant-table-scroll" role="region" tabindex="0" aria-label="<?=e(t('Daily breakdown'))?>"><table><thead><tr><th scope="col"><?=e(t('Date'))?></th><?php foreach($assistantReport['metrics'] as $metric): ?><th scope="col"><?=e($metric['label'])?></th><?php endforeach; ?></tr></thead><tbody>
            <?php foreach($assistantReport['days'] as $day): ?><tr><th scope="row" dir="ltr"><?=e($day['date'])?></th><?php foreach($day['display'] as $value): ?><td dir="ltr"><?=e($value)?></td><?php endforeach; ?></tr><?php endforeach; ?>
            </tbody><tfoot><tr><th scope="row"><?=e(t('Total'))?></th><?php foreach($assistantReport['metrics'] as $metric): ?><td dir="ltr"><?=e($metric['display'])?></td><?php endforeach; ?></tr></tfoot></table></div>
            <div class="assistant-report-notes"><h4><?=e(t('About these figures'))?></h4><ul><?php foreach($assistantReport['notes'] as $note): ?><li><?=e($note)?></li><?php endforeach; ?></ul><p><?=e(t('Generated'))?>: <span dir="ltr"><?=e($assistantReport['generated_at'])?></span> · <?=e(t('Local database · read-only report'))?></p></div>
        <?php endif; ?>
        </div>
    </section>
</div>
