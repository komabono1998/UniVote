<?php

use App\Core\Csrf;
use App\Core\View;

$check = '<svg viewBox="0 0 20 20" width="20" height="20" aria-hidden="true"><circle cx="10" cy="10" r="10" fill="currentColor" opacity="0.18"/>'
    . '<path d="M6 10.5l2.6 2.6L14 7.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

?>
<div class="auth card border-0 shadow overflow-hidden mx-auto">
    <div class="row g-0">
        <aside class="col-lg-6 auth-brand p-4 p-lg-5">
            <img class="auth-logo d-none d-lg-block mb-4" src="<?= View::e(View::url('assets/logo.svg')) ?>" alt="" width="64" height="64">
            <h2 class="h3 fw-bold mb-2">Elections your members can trust</h2>
            <p class="mb-0">Secure online voting for schools, associations and organizations.</p>
            <ul class="auth-points list-unstyled mt-4 mb-0 d-none d-lg-block">
                <li><?= $check ?><span><strong>Secret ballot.</strong> Votes are never stored with the voter.</span></li>
                <li><?= $check ?><span><strong>One vote each.</strong> Every voter gets a one-time code.</span></li>
                <li><?= $check ?><span><strong>Full audit log.</strong> Every organizer action is recorded.</span></li>
            </ul>
        </aside>

        <section class="col-lg-6 bg-body p-4 p-lg-5">
            <h1 class="h2 fw-bold mb-1">Welcome back</h1>
            <p class="text-body-secondary mb-4">Log in to manage your organization's elections.</p>

            <form method="post" action="<?= View::e(View::url('login')) ?>">
                <?= Csrf::field() ?>
                <?php if ($error !== null): ?>
                    <div class="alert alert-danger py-2" role="alert"><?= View::e($error) ?></div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label fw-semibold" for="email">Email</label>
                    <input class="form-control form-control-lg" id="email" name="email" type="email" autocomplete="username"
                           placeholder="you@organization.org" required value="<?= View::e($email) ?>"<?= $email === '' ? ' autofocus' : '' ?>>
                </div>
                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-baseline">
                        <label class="form-label fw-semibold" for="password">Password</label>
                        <a class="small" href="<?= View::e(View::url('forgot-password')) ?>">Forgot password?</a>
                    </div>
                    <input class="form-control form-control-lg" id="password" name="password" type="password"
                           autocomplete="current-password" required<?= $email !== '' ? ' autofocus' : '' ?>>
                </div>
                <button class="btn btn-primary btn-lg w-100" type="submit">Log in</button>
            </form>

            <p class="text-center text-body-secondary mt-4 mb-0">
                New to <?= View::e(View::$appName) ?>? <a href="<?= View::e(View::url('register')) ?>">Register your organization</a>
            </p>

            <a class="voter-callout d-flex align-items-center justify-content-between gap-3 mt-4" href="<?= View::e(View::url('vote')) ?>">
                <span><strong>Here to vote?</strong> Use the voting code you were sent.</span>
                <span class="arrow" aria-hidden="true">→</span>
            </a>
        </section>
    </div>
</div>
