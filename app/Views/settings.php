<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Organisation settings</h1>

<form class="card" method="post" action="<?= View::e(View::url('settings')) ?>">
    <?= Csrf::field() ?>
    <label for="name">Organisation name</label>
    <input id="name" name="name" maxlength="150" required value="<?= View::e($name) ?>">
    <?php if (isset($errors['name'])): ?><p class="error"><?= View::e($errors['name']) ?></p><?php endif; ?>

    <label for="timezone">Time zone</label>
    <select id="timezone" name="timezone">
        <?php foreach (DateTimeZone::listIdentifiers() as $zone): ?>
            <option<?= $zone === $timezone ? ' selected' : '' ?>><?= View::e($zone) ?></option>
        <?php endforeach; ?>
    </select>
    <?php if (isset($errors['timezone'])): ?><p class="error"><?= View::e($errors['timezone']) ?></p><?php endif; ?>
    <p>Election start and end times are read in this time zone.</p>

    <button type="submit">Save</button>
</form>
