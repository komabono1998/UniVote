<?php

use App\Core\Csrf;
use App\Core\View;

?>
<h1>Cast your vote</h1>
<p>Enter the voting code you were given.</p>

<form class="card" method="post" action="<?= View::e(View::url('vote')) ?>">
    <?= Csrf::field() ?>
    <?php if ($error !== null): ?>
        <p class="error" role="alert"><?= View::e($error) ?></p>
    <?php endif; ?>
    <label for="code">Voting code</label>
    <input id="code" name="code" required maxlength="40" autocomplete="off" autocapitalize="characters"
           spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX">
    <button type="submit">Continue</button>
</form>
