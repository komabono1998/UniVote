<?php

use App\Core\Role;
use App\Core\View;

?>
<div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1"><?= View::e($user['organization_name']) ?></h1>
        <p class="text-body-secondary mb-0">Signed in as <?= View::e($user['name']) ?> (<?= View::e(Role::LABELS[$user['role']]) ?>).</p>
    </div>
    <?php if (Role::allows('elections.manage')): ?>
        <a class="btn btn-primary" href="<?= View::e(View::url('elections/new')) ?>">New election</a>
    <?php endif; ?>
</div>

<div class="card shadow-sm">
    <div class="card-header bg-body"><h2 class="h6 mb-0">Elections</h2></div>
    <?php if ($elections === []): ?>
        <div class="card-body text-body-secondary">No elections yet.</div>
    <?php else: ?>
        <div class="list-group list-group-flush">
            <?php foreach ($elections as $election): ?>
                <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-3"
                   href="<?= View::e(View::url("elections/{$election['id']}")) ?>">
                    <span class="break"><?= View::e($election['title']) ?></span>
                    <?= View::status($election['status']) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
