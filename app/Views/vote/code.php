<?php

use App\Core\Csrf;
use App\Core\View;

$identifier ??= '';

?>
<div class="narrow">
    <div class="text-center mb-4">
        <img src="<?= View::e(View::url('assets/logo.svg')) ?>" alt="" width="56" height="56" class="mb-3">
        <h1 class="h3 mb-1">Cast your vote</h1>
        <p class="text-body-secondary mb-0">Enter your voter ID and the voting code you were given.</p>
    </div>

    <form class="card card-body shadow-sm p-4" method="post" action="<?= View::e(View::url('vote')) ?>">
        <?= Csrf::field() ?>
        <?php if ($error !== null): ?>
            <div class="alert alert-danger py-2" role="alert"><?= View::e($error) ?></div>
        <?php endif; ?>
        <div class="mb-3">
            <label class="form-label fw-semibold" for="identifier">Voter ID</label>
            <input class="form-control form-control-lg" id="identifier" name="identifier" required maxlength="190"
                   autocomplete="off" spellcheck="false" value="<?= View::e($identifier) ?>"
                   placeholder="e.g. your student or member number"<?= $identifier === '' ? ' autofocus' : '' ?>>
        </div>
        <div class="mb-4">
            <label class="form-label fw-semibold" for="code">Voting code</label>
            <input class="form-control form-control-lg font-monospace text-center" id="code" name="code" required maxlength="40"
                   autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="XXXX-XXXX-XXXX-XXXX"<?= $identifier !== '' ? ' autofocus' : '' ?>>
        </div>
        <button class="btn btn-primary btn-lg w-100" type="submit">Continue to ballot</button>
    </form>

    <ul class="list-unstyled small text-body-secondary mt-3 mb-0 vote-rules">
        <li>Only people on this election's voter register can vote.</li>
        <li>Your ID and code must match each other. A code works once.</li>
        <li>Your choices are stored without your name or ID.</li>
    </ul>
</div>
