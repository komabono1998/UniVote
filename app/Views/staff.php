<?php

use App\Core\Csrf;
use App\Core\Role;
use App\Core\View;

$url = fn (string $path = ''): string => View::e(View::url("staff{$path}"));
$options = function (string $selected): void {
    foreach (array_keys(Role::DESCRIPTIONS) as $role) {
        echo '<option value="' . $role . '"' . ($role === $selected ? ' selected' : '') . '>' . View::e(Role::LABELS[$role]) . '</option>';
    }
};
?>
<h1 class="h3 mb-3">Staff</h1>

<div class="row g-4">
    <div class="col-lg-7">
        <div class="card shadow-sm">
            <ul class="list-group list-group-flush">
                <?php foreach ($members as $member): ?>
                    <li class="list-group-item py-3">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <strong><?= View::e($member['name']) ?></strong>
                            <?php if ($member['disabled_at'] !== null): ?>
                                <span class="badge rounded-pill text-bg-secondary">Disabled</span>
                            <?php elseif ($member['email_verified_at'] === null): ?>
                                <span class="badge rounded-pill text-bg-info">Invited</span>
                            <?php endif; ?>
                        </div>
                        <div class="small text-body-secondary break"><?= View::e($member['email']) ?> · <?= View::e(Role::LABELS[$member['role']]) ?></div>

                        <?php if ($member['role'] !== 'owner' && (int) $member['id'] !== (int) $me['id']): ?>
                            <div class="row-actions small mt-2">
                                <details class="confirm">
                                    <summary>Change role</summary>
                                    <form class="d-flex flex-wrap gap-2 align-items-end" method="post" action="<?= $url("/{$member['id']}/role") ?>">
                                        <?= Csrf::field() ?>
                                        <div>
                                            <label class="form-label small mb-1" for="role-<?= (int) $member['id'] ?>">Role</label>
                                            <select class="form-select form-select-sm" id="role-<?= (int) $member['id'] ?>" name="role"><?php $options($member['role']); ?></select>
                                        </div>
                                        <button class="btn btn-primary btn-sm" type="submit">Save</button>
                                    </form>
                                </details>
                                <?php if ($member['disabled_at'] === null && $member['email_verified_at'] === null): ?>
                                    <form method="post" action="<?= $url("/{$member['id']}/invite") ?>">
                                        <?= Csrf::field() ?>
                                        <button class="btn-inline" type="submit">Send invitation again</button>
                                    </form>
                                <?php endif; ?>
                                <form method="post" action="<?= $url("/{$member['id']}/" . ($member['disabled_at'] === null ? 'disable' : 'enable')) ?>">
                                    <?= Csrf::field() ?>
                                    <button class="btn-inline" type="submit"><?= $member['disabled_at'] === null ? 'Disable' : 'Enable' ?></button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <div class="col-lg-5">
        <form class="card card-body shadow-sm" method="post" action="<?= $url() ?>">
            <?= Csrf::field() ?>
            <h2 class="h5">Add a staff member</h2>
            <?php foreach ($errors as $error): ?>
                <div class="alert alert-danger py-2" role="alert"><?= View::e($error) ?></div>
            <?php endforeach; ?>
            <div class="mb-3">
                <label class="form-label" for="name">Name</label>
                <input class="form-control" id="name" name="name" maxlength="150" required value="<?= View::e($old['name'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="190" required value="<?= View::e($old['email'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="role">Role</label>
                <select class="form-select" id="role" name="role"><?php $options($old['role'] ?? 'election_manager'); ?></select>
            </div>
            <dl class="small text-body-secondary">
                <?php foreach (Role::DESCRIPTIONS as $role => $description): ?>
                    <dt class="text-body"><?= View::e(Role::LABELS[$role]) ?></dt>
                    <dd><?= View::e($description) ?></dd>
                <?php endforeach; ?>
            </dl>
            <div><button class="btn btn-primary" type="submit">Send invitation</button></div>
        </form>
    </div>
</div>
