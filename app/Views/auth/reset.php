<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Choose a new password</h1>

<form class="card" method="post" action="<?= View::e(View::url('reset-password')) ?>">
    <?= Csrf::field() ?>
    <input type="hidden" name="token" value="<?= View::e($token) ?>">
    <?php foreach (['password' => 'New password (at least 10 characters)', 'password_confirmation' => 'Repeat new password'] as $key => $label): ?>
        <label for="<?= $key ?>"><?= View::e($label) ?></label>
        <input id="<?= $key ?>" name="<?= $key ?>" type="password" autocomplete="new-password" required>
        <?php if (isset($errors[$key])): ?>
            <p class="error"><?= View::e($errors[$key]) ?></p>
        <?php endif; ?>
    <?php endforeach; ?>
    <button type="submit">Change password</button>
</form>
