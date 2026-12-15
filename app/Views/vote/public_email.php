<?php

use App\Core\Csrf;
use App\Core\View;

?>
<div class="narrow">
    <div class="text-center mb-4">
        <img src="<?= View::e(View::url('assets/logo.svg')) ?>" alt="" width="56" height="56" class="mb-3">
        <p class="text-body-secondary small mb-1"><?= View::e($election['organization_name']) ?></p>
        <h1 class="h3 mb-1 break"><?= View::e($election['title']) ?></h1>
        <p class="text-body-secondary mb-0">Anyone can vote. Confirm your email address to get your voting code.</p>
    </div>

    <?php if (trim((string) $election['voter_instructions']) !== ''): ?>
        <div class="alert alert-info small multiline"><?= View::e($election['voter_instructions']) ?></div>
    <?php endif; ?>

    <form class="card card-body shadow-sm p-4" method="post" action="<?= View::e(View::url("v/{$election['public_slug']}/email")) ?>">
        <?= Csrf::field() ?>
        <?php if ($error !== null): ?>
            <div class="alert alert-danger py-2" role="alert"><?= View::e($error) ?></div>
        <?php endif; ?>
        <label class="form-label fw-semibold" for="email">Your email address</label>
        <input class="form-control form-control-lg mb-3" id="email" name="email" type="email" required maxlength="190" autocomplete="email" autofocus value="<?= View::e($email) ?>">
        <button class="btn btn-primary btn-lg w-100" type="submit">Email me a voting code</button>
    </form>

    <ul class="list-unstyled small text-body-secondary mt-3 mb-0 vote-rules">
        <li>Each email address can vote once.</li>
        <li>Your choices are stored without your email address.</li>
        <li>Already have a code? <a href="<?= View::e(View::url('vote')) ?>">Enter it here</a>.</li>
    </ul>
</div>
