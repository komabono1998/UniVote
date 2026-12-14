<?php

use App\Core\Csrf;
use App\Core\View;

?>
<div class="narrow">
    <h1 class="h3 mb-3">Confirm your email</h1>

    <form class="card card-body shadow-sm" method="post" action="<?= View::e(View::url('verify-email')) ?>">
        <?= Csrf::field() ?>
        <input type="hidden" name="token" value="<?= View::e($token) ?>">
        <p>Only continue if you signed up for this account.</p>
        <button class="btn btn-primary w-100" type="submit">Confirm my email</button>
    </form>
</div>
