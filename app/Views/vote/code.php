<?php

use App\Core\Csrf;
use App\Core\View;

?>
<div class="narrow">
    <h1 class="h3 mb-1">Cast your vote</h1>
    <p class="text-body-secondary">Enter the voting code you were given.</p>

    <form class="card card-body shadow-sm" method="post" action="<?= View::e(View::url('vote')) ?>">
        <?= Csrf::field() ?>
        <?php if ($error !== null): ?>
            <div class="alert alert-danger py-2" role="alert"><?= View::e($error) ?></div>
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label" for="code">Voting code</label>
            <input class="form-control form-control-lg font-monospace text-center" id="code" name="code" required maxlength="40"
                   autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX">
        </div>
        <button class="btn btn-primary btn-lg w-100" type="submit">Continue</button>
    </form>
</div>
