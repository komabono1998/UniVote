<?php use App\Core\View; ?>
<div class="narrow text-center py-5">
    <h1 class="h3"><?= $status === 'suspended' ? 'Organisation suspended' : 'Waiting for approval' ?></h1>
    <?php if ($status === 'suspended'): ?>
        <p class="text-body-secondary"><?= View::e($organization) ?> has been suspended. Contact the platform administrator.</p>
    <?php else: ?>
        <p class="text-body-secondary"><?= View::e($organization) ?> is registered and waiting for a platform administrator to approve it.</p>
    <?php endif; ?>
</div>
