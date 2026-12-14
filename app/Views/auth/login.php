<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Organizer log in</h1>

<form class="card" method="post" action="<?= View::e(View::url('login')) ?>">
    <?= Csrf::field() ?>
    <?php if ($error !== null): ?>
        <p class="error" role="alert"><?= View::e($error) ?></p>
    <?php endif; ?>
    <label for="email">Email</label>
    <input id="email" name="email" type="email" autocomplete="username" required value="<?= View::e($email) ?>">
    <label for="password">Password</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    <button type="submit">Log in</button>
</form>

<p><a href="<?= View::e(View::url('forgot-password')) ?>">Forgot your password?</a></p>

<p>No account? <a href="<?= View::e(View::url('register')) ?>">Register your organization</a></p>
