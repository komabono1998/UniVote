<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Confirm your email</h1>

<form class="card" method="post" action="<?= View::e(View::url('verify-email')) ?>">
    <?= Csrf::field() ?>
    <input type="hidden" name="token" value="<?= View::e($token) ?>">
    <p>Only continue if you signed up for this account.</p>
    <button type="submit">Confirm my email</button>
</form>
