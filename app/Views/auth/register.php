<?php

use App\Core\Csrf;
use App\Core\View;

$fields = [
    'organization'          => ['Organization name', 'text', 'organization'],
    'name'                  => ['Your name', 'text', 'name'],
    'email'                 => ['Email', 'email', 'email'],
    'password'              => ['Password (at least 10 characters)', 'password', 'new-password'],
    'password_confirmation' => ['Repeat password', 'password', 'new-password'],
];
?>
<h1>Register your organization</h1>
<p>You will be the owner and can run its elections.</p>

<form class="card" method="post" action="<?= View::e(View::url('register')) ?>">
    <?= Csrf::field() ?>
    <?php foreach ($fields as $key => [$label, $type, $autocomplete]): ?>
        <label for="<?= $key ?>"><?= View::e($label) ?></label>
        <input id="<?= $key ?>" name="<?= $key ?>" type="<?= $type ?>" autocomplete="<?= $autocomplete ?>" required
               <?php if ($type !== 'password'): ?>value="<?= View::e($old[$key] ?? '') ?>"<?php endif; ?>>
        <?php if (isset($errors[$key])): ?>
            <p class="error"><?= View::e($errors[$key]) ?></p>
        <?php endif; ?>
    <?php endforeach; ?>
    <label for="timezone">Time zone (election times use it)</label>
    <select id="timezone" name="timezone">
        <?php foreach (DateTimeZone::listIdentifiers() as $zone): ?>
            <option<?= $zone === $old['timezone'] ? ' selected' : '' ?>><?= View::e($zone) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if (isset($errors['timezone'])): ?>
        <p class="error"><?= View::e($errors['timezone']) ?></p>
    <?php endif; ?>
    <button type="submit">Create account</button>
</form>

<p>Already registered? <a href="<?= View::e(View::url('login')) ?>">Log in</a></p>
