<?php

use App\Core\Csrf;
use App\Core\View;

?>
<div class="narrow">
    <h1 class="h3 mb-3">Reset your password</h1>

    <?php if (!$available): ?>
        <div class="alert alert-warning">Email is not set up on this server, so reset links cannot be sent. Contact whoever runs it.</div>
    <?php else: ?>
        <form class="card card-body shadow-sm mb-3" method="post" action="<?= View::e(View::url('forgot-password')) ?>">
            <?= Csrf::field() ?>
            <div class="mb-3">
                <label class="form-label" for="email">Your account email</label>
                <input class="form-control" id="email" name="email" type="email" autocomplete="username" required>
            </div>
            <button class="btn btn-primary w-100" type="submit">Send reset link</button>
        </form>
    <?php endif; ?>

    <p><a href="<?= View::e(View::url('login')) ?>">Back to log in</a></p>
</div>
