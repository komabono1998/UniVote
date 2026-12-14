<?php

use App\Core\Csrf;
use App\Core\View;

$errors ??= [];
?>
<div class="readable">
    <h1 class="h3 mb-3">Organisation settings</h1>

    <form class="card card-body shadow-sm" method="post" action="<?= View::e(View::url('settings')) ?>">
        <?= Csrf::field() ?>
        <div class="mb-3">
            <label class="form-label" for="name">Organisation name</label>
            <input class="form-control<?= View::invalid($errors, 'name') ?>" id="name" name="name" maxlength="150" required value="<?= View::e($name) ?>">
            <?= View::feedback($errors, 'name') ?>
        </div>
        <div class="mb-3">
            <label class="form-label" for="timezone">Time zone</label>
            <select class="form-select<?= View::invalid($errors, 'timezone') ?>" id="timezone" name="timezone" aria-describedby="timezone-help">
                <?php foreach (DateTimeZone::listIdentifiers() as $zone): ?>
                    <option<?= $zone === $timezone ? ' selected' : '' ?>><?= View::e($zone) ?></option>
                <?php endforeach; ?>
            </select>
            <?= View::feedback($errors, 'timezone') ?>
            <div class="form-text" id="timezone-help">Election start and end times are read in this time zone.</div>
        </div>
        <div><button class="btn btn-primary" type="submit">Save</button></div>
    </form>
</div>
