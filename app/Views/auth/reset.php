<?php

use App\Core\Csrf;
use App\Core\View;

?>
<div class="narrow">
    <h1 class="h3 mb-3">Choose a new password</h1>

    <form class="card card-body shadow-sm" method="post" action="<?= View::e(View::url('reset-password')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="token" value="<?= View::e($token) ?>">
        <?php foreach (['password' => 'New password (at least 10 characters)', 'password_confirmation' => 'Repeat new password'] as $key => $label): ?>
            <div class="mb-3">
                <label class="form-label" for="<?= $key ?>"><?= View::e($label) ?></label>
                <input class="form-control<?= View::invalid($errors, $key) ?>" id="<?= $key ?>" name="<?= $key ?>" type="password" autocomplete="new-password" required>
                <?= View::feedback($errors, $key) ?>
            </div>
        <?php endforeach; ?>
        <button class="btn btn-primary w-100" type="submit">Change password</button>
    </form>
</div>
