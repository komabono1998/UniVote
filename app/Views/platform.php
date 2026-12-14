<?php

use App\Core\Csrf;
use App\Core\View;

$url = fn (string $path): string => View::e(View::url("platform/{$path}"));
?>
<h1 class="h3 mb-1">Organisations</h1>
<p class="text-body-secondary">Approve new organisations or suspend one. Suspending also stops voting in its elections until it is approved again.</p>

<div class="card shadow-sm">
    <ul class="list-group list-group-flush">
        <?php foreach ($organizations as $organization): ?>
            <li class="list-group-item py-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <strong><?= View::e($organization['name']) ?></strong>
                    <?= View::status($organization['status']) ?>
                </div>
                <div class="small text-body-secondary break">
                    <?= View::e($organization['owner_name']) ?> · <?= View::e($organization['owner_email']) ?>
                    <?= $organization['email_verified_at'] === null ? '(email not confirmed)' : '' ?>
                    · <?= (int) $organization['elections'] ?> election(s) · registered <?= View::e(substr($organization['created_at'], 0, 10)) ?>
                </div>
                <div class="row-actions small mt-2">
                    <?php if ($organization['status'] !== 'approved'): ?>
                        <form method="post" action="<?= $url("{$organization['id']}/approve") ?>">
                            <?= Csrf::field() ?>
                            <button class="btn btn-success btn-sm" type="submit">Approve</button>
                        </form>
                    <?php endif; ?>
                    <?php if ($organization['status'] !== 'suspended' && (int) $organization['id'] !== (int) View::$user['organization_id']): ?>
                        <details class="confirm text-danger">
                            <summary>Suspend</summary>
                            <form method="post" action="<?= $url("{$organization['id']}/suspend") ?>">
                                <?= Csrf::field() ?>
                                <button class="btn btn-danger btn-sm" type="submit">Confirm suspension</button>
                            </form>
                        </details>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
</div>
