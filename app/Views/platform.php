<?php

use App\Core\Csrf;
use App\Core\View;

$url = fn (string $path): string => View::e(View::url("platform/{$path}"));
?>
<h1>Organisations</h1>
<p>Approve new organisations or suspend one. Suspending also stops voting in its elections until it is approved again.</p>

<div class="card">
    <ul class="candidates">
        <?php foreach ($organizations as $organization): ?>
            <li>
                <strong><?= View::e($organization['name']) ?></strong>
                <span class="badge"><?= View::e($organization['status']) ?></span>
                <small class="sub">
                    <?= View::e($organization['owner_name']) ?> · <?= View::e($organization['owner_email']) ?>
                    <?= $organization['email_verified_at'] === null ? '(email not confirmed)' : '' ?>
                    · <?= (int) $organization['elections'] ?> election(s) · registered <?= View::e(substr($organization['created_at'], 0, 10)) ?>
                </small>
                <div class="actions">
                    <?php if ($organization['status'] !== 'approved'): ?>
                        <form method="post" action="<?= $url("{$organization['id']}/approve") ?>">
                            <?= Csrf::field() ?>
                            <button class="link" type="submit">Approve</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($organization['status'] !== 'suspended' && (int) $organization['id'] !== (int) View::$user['organization_id']): ?>
                        <details>
                            <summary>Suspend</summary>
                            <form method="post" action="<?= $url("{$organization['id']}/suspend") ?>">
                                <?= Csrf::field() ?>
                                <button class="danger" type="submit">Confirm suspension</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
