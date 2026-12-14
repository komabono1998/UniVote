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
<div class="narrow">
    <h1 class="h3 mb-1">Register your organization</h1>
    <p class="text-body-secondary">You will be the owner and can run its elections.</p>

    <form class="card card-body shadow-sm mb-3" method="post" action="<?= View::e(View::url('register')) ?>">
        <?= Csrf::field() ?>
        <?php foreach ($fields as $key => [$label, $type, $autocomplete]): ?>
            <div class="mb-3">
                <label class="form-label" for="<?= $key ?>"><?= View::e($label) ?></label>
                <input class="form-control<?= View::invalid($errors, $key) ?>" id="<?= $key ?>" name="<?= $key ?>" type="<?= $type ?>"
                       autocomplete="<?= $autocomplete ?>" required
                       <?php if ($type !== 'password'): ?>value="<?= View::e($old[$key] ?? '') ?>"<?php endif; ?>>
                <?= View::feedback($errors, $key) ?>
            </div>
        <?php endforeach; ?>
        <div class="mb-3">
            <label class="form-label" for="timezone">Time zone (election times use it)</label>
            <select class="form-select<?= View::invalid($errors, 'timezone') ?>" id="timezone" name="timezone">
                <?php foreach (DateTimeZone::listIdentifiers() as $zone): ?>
                    <option<?= $zone === $old['timezone'] ? ' selected' : '' ?>><?= View::e($zone) ?></option>
                <?php endforeach; ?>
            </select>
            <?= View::feedback($errors, 'timezone') ?>
        </div>
        <button class="btn btn-primary w-100" type="submit">Create account</button>
    </form>

    <p>Already registered? <a href="<?= View::e(View::url('login')) ?>">Log in</a></p>
</div>
