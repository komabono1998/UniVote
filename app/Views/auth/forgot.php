<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Reset your password</h1>

<?php if (!$available): ?>
    <p>Email is not set up on this server, so reset links cannot be sent. Contact whoever runs it.</p>
<?php else: ?>
    <form class="card" method="post" action="<?= View::e(View::url('forgot-password')) ?>">
        <?= Csrf::field() ?>
        <label for="email">Your account email</label>
        <input id="email" name="email" type="email" autocomplete="username" required>
        <button type="submit">Send reset link</button>
    </form>
<?php endif; ?>

<p><a href="<?= View::e(View::url('login')) ?>">Back to log in</a></p>
