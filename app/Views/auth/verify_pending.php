<?php

use App\Core\Csrf;
use App\Core\View;

?>
<div class="narrow">
    <h1 class="h3 mb-3">Check your email</h1>
    <p>We sent a confirmation link to <strong class="break"><?= View::e($email) ?></strong>. Open it to start using your account. It works for 24 hours.</p>

    <form class="card card-body shadow-sm mb-3" method="post" action="<?= View::e(View::url('verify-email/resend')) ?>">
        <?= Csrf::field() ?>
        <p>Nothing arrived? Check your spam folder, then ask for another.</p>
        <button class="btn btn-outline-primary" type="submit">Send a new link</button>
    </form>

    <p class="text-body-secondary">Wrong address? Log out and register again with a different one.</p>
</div>
