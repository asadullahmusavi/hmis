<div class="login-layout">
    <section class="login-story">
        <a class="brand" href="/login"><span class="brand-symbol"><?=icon('cross')?></span><span>sehat<span class="brand-sub">HMIS</span></span></a>
        <div class="login-copy">
            <span class="eyebrow"><?=e(t('HOSPITAL WORKSPACE'))?></span>
            <h1>One workspace.<br>Every care team.</h1>
            <p>Manage patient records, hospital capacity and daily operations in a connected, role-based workspace.</p>
            <div class="login-feature-grid">
            <div class="login-feature"><?=icon('patients')?><span>Patient records and daily care workflows</span></div>
            <div class="login-feature"><?=icon('bed')?><span>Ward capacity and bed management</span></div>
            <div class="login-feature"><?=icon('shield')?><span>Role-based access and recorded activity</span></div>
            </div>
        </div>
        <img class="reference-login-art" src="/assets/care-anatomy.svg?v=2" width="480" height="620" alt="" aria-hidden="true">
        <p class="login-disclaimer">Evaluation release. Clinical validation and production hardening are required before use with real patients.</p>
    </section>
    <section class="login-card" aria-labelledby="login-title">
        <span class="login-signin-icon" aria-hidden="true"><?=icon('shield')?></span>
        <span class="eyebrow"><?=e(t('Welcome'))?></span>
        <h2 id="login-title"><?=e(t('Sign in to your workspace'))?></h2>
        <p class="muted">Use the staff account created during installation.</p>
        <form method="post" action="/login" class="stack-form">
            <?=csrf()?>
            <div class="field"><label for="email"><?=e(t('Email address'))?></label><input id="email" type="email" name="email" autocomplete="username" required maxlength="190" autofocus placeholder="you@hospital.example"></div>
            <div class="field"><label for="password"><?=e(t('Password'))?></label><div class="password-wrap"><input id="password" type="password" name="password" autocomplete="current-password" required maxlength="1024"><button type="button" data-password-toggle="password" aria-label="<?=e(t('Show password'))?>" hidden><?=e(t('Show'))?></button></div></div>
            <button class="button primary full" type="submit"><?=e(t('Sign in'))?><?=icon('arrow')?></button>
        </form>
        <div class="login-help"><?=icon('shield')?><p>Your session expires after 30 minutes of inactivity. Contact your local administrator for account access.</p></div>
    </section>
</div>
