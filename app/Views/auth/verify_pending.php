<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Check your email</h1>
<p>We sent a confirmation link to <strong><?= View::e($email) ?></strong>. Open it to start using your account. It works for 24 hours.</p>

<form class="card" method="post" action="<?= View::e(View::url('verify-email/resend')) ?>">
    <?= Csrf::field() ?>
    <p>Nothing arrived? Check your spam folder, then ask for another.</p>
    <button type="submit">Send a new link</button>
</form>

<p>Wrong address? Log out and register again with a different one.</p>
