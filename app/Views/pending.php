<?php use App\Core\View; ?>
<h1><?= $status === 'suspended' ? 'Organisation suspended' : 'Waiting for approval' ?></h1>
<?php if ($status === 'suspended'): ?>
    <p><?= View::e($organization) ?> has been suspended. Contact the platform administrator.</p>
<?php else: ?>
    <p><?= View::e($organization) ?> is registered and waiting for a platform administrator to approve it.</p>
<?php endif; ?>
