<?php use App\Support\Auth; ?>
<section class="page-heading">
    <div>
        <div class="eyebrow"><?=e(t('Workspace'))?></div>
        <h1><?=e(t('Module directory'))?></h1>
        <p><?=e(t('Find the tools available to your role.'))?></p>
    </div>
    <a class="button" href="/dashboard"><?=icon('grid')?><?=e(t('Overview'))?></a>
</section>

<div class="directory-intro">
    <div>
        <span class="eyebrow"><?=e(t('Your workspace'))?></span>
        <h2><?=e(t($role['title']))?></h2>
        <p><?=e(t($role['description']))?></p>
    </div>
    <div class="directory-count">
        <strong><?=array_sum(array_map('count',$groups))?></strong>
        <span><?=e(t('Available modules'))?></span>
    </div>
</div>

<?php if (Auth::can('beds.view')): ?>
    <a class="directory-feature panel" href="/bed-board">
        <span class="feature-icon"><?=icon('bed')?></span>
        <span><strong><?=e(t('Bed board'))?></strong><small><?=e(t('Monitor ward capacity, review assignments, and plan bed transfers.'))?></small></span>
        <?=icon('arrow')?>
    </a>
<?php endif; ?>

<?php if(Auth::can('accounting.view')): ?>
    <a class="directory-feature panel" href="/accounting">
        <span class="feature-icon"><?=icon('wallet')?></span>
        <span><strong>Finance &amp; accounting</strong><small>Review posted balances, journal vouchers, budgets and financial reports.</small></span>
        <?=icon('arrow')?>
    </a>
<?php endif; ?>

<div class="panel directory-toolbar" data-directory-search hidden>
    <div class="field">
        <label for="directory-query"><?=e(t('Find a module'))?></label>
        <div class="search-input"><?=icon('search')?><input type="search" id="directory-query" autocomplete="off" placeholder="<?=e(t('Find a module'))?>"><button type="button" class="icon-button hci-clear-search" data-clear-search aria-label="<?=e(t('Clear search'))?>" hidden>×</button></div>
    </div>
    <span class="muted" aria-live="polite" data-directory-count></span>
</div>

<div data-module-directory>
    <?php foreach ($groups as $group=>$directoryModules): ?>
        <section class="directory-section" data-directory-group>
            <div class="section-title">
                <h2><?=e(t($group))?></h2><span class="muted"><?=count($directoryModules)?> <?=e(t('Modules'))?></span>
            </div>
            <div class="directory-grid">
                <?php foreach ($directoryModules as $key=>$directoryModule): ?>
                    <article class="panel directory-card" data-directory-item>
                        <span class="icon-tile soft"><?=icon($directoryModule['icon'])?></span>
                        <h3><?=e(t($directoryModule['title']))?></h3>
                        <p><?=e(t($directoryModule['description']))?></p>
                        <div class="directory-card-actions">
                            <a class="button" href="/modules/<?=e($key)?>"><?=e(t('Open module'))?><?=icon('arrow')?></a>
                            <?php if ($directoryModule['canCreate']): ?>
                                <a class="button" href="/modules/<?=e($key)?>/create" aria-label="<?=e(t('Create record').' · '.t($directoryModule['title']))?>"><?=icon('plus')?><?=e(t('Create record'))?></a>
                            <?php else: ?>
                                <span class="directory-access"><?=icon('shield')?><?=e(t('Read access'))?></span>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endforeach; ?>
    <div class="panel empty-state" data-directory-empty hidden><h3><?=e(t('No matching modules'))?></h3></div>
</div>
