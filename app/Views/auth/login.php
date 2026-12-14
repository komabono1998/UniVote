<?php

use App\Core\Csrf;
use App\Core\View;

?>
<div class="narrow">
    <h1 class="h3 mb-3">Organizer log in</h1>

    <form class="card card-body shadow-sm mb-3" method="post" action="<?= View::e(View::url('login')) ?>">
        <?= Csrf::field() ?>
        <?php if ($error !== null): ?>
            <div class="alert alert-danger py-2" role="alert"><?= View::e($error) ?></div>
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label" for="email">Email</label>
            <input class="form-control" id="email" name="email" type="email" autocomplete="username" required value="<?= View::e($email) ?>">
        </div>
        <div class="mb-3">
            <label class="form-label" for="password">Password</label>
            <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">Log in</button>
    </form>

    <p class="mb-1"><a href="<?= View::e(View::url('forgot-password')) ?>">Forgot your password?</a></p>
    <p>No account? <a href="<?= View::e(View::url('register')) ?>">Register your organization</a></p>
</div>
