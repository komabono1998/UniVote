<?php

use App\Core\View;

?>
<div class="narrow text-center">
    <img src="<?= View::e(View::url('assets/logo.svg')) ?>" alt="" width="56" height="56" class="mb-3">
    <p class="text-body-secondary small mb-1"><?= View::e($election['organization_name']) ?></p>
    <h1 class="h3 mb-3 break"><?= View::e($election['title']) ?></h1>
    <?php if ($voted): ?>
        <div class="card card-body shadow-sm p-4">
            <div class="display-6 text-success mb-2" aria-hidden="true">✓</div>
            <h2 class="h4">Thank you, your vote is recorded</h2>
            <p class="text-body-secondary mb-0">Your choices were stored without anything that identifies you or your device.</p>
        </div>
    <?php else: ?>
        <div class="alert alert-info"><?= View::e((string) $message) ?></div>
    <?php endif; ?>
</div>
