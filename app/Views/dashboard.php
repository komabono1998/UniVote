<?php

use App\Core\Role;
use App\Core\View;

?>
<h1><?= View::e($user['organization_name']) ?></h1>
<p>Signed in as <?= View::e($user['name']) ?> (<?= View::e(Role::LABELS[$user['role']]) ?>).</p>

<div class="card">
    <h2>Elections</h2>
    <?php if ($elections === []): ?>
        <p>No elections yet.</p>
    <?php else: ?>
        <ul>
            <?php foreach ($elections as $election): ?>
                <li>
                    <a href="<?= View::e(View::url("elections/{$election['id']}")) ?>"><?= View::e($election['title']) ?></a>
                    <span class="badge"><?= View::e($election['status']) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
    <?php if (Role::allows('elections.manage')): ?>
        <p><a class="button" href="<?= View::e(View::url('elections/new')) ?>">New election</a></p>
    <?php endif; ?>
</div>
