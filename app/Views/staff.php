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
<h1>Staff</h1>

<div class="card">
    <ul class="candidates">
        <?php foreach ($members as $member): ?>
            <li>
                <strong><?= View::e($member['name']) ?></strong>
                <?php if ($member['disabled_at'] !== null): ?>
                    <span class="badge">disabled</span>
                <?php elseif ($member['email_verified_at'] === null): ?>
                    <span class="badge">invited</span>
                <?php endif; ?>
                <small class="sub"><?= View::e($member['email']) ?> · <?= View::e(Role::LABELS[$member['role']]) ?></small>

                <?php if ($member['role'] !== 'owner' && (int) $member['id'] !== (int) $me['id']): ?>
                    <div class="actions">
                        <details>
                            <summary>Change role</summary>
                            <form method="post" action="<?= $url("/{$member['id']}/role") ?>">
                                <?= Csrf::field() ?>
                                <label>Role <select name="role"><?php $options($member['role']); ?></select></label>
                                <button type="submit">Save</button>
                            </form>
                        </details>
                        <?php if ($member['disabled_at'] === null && $member['email_verified_at'] === null): ?>
                            <form method="post" action="<?= $url("/{$member['id']}/invite") ?>">
                                <?= Csrf::field() ?>
                                <button class="link" type="submit">Send invitation again</button>
                            </form>
                        <?php endif; ?>
                        <form method="post" action="<?= $url("/{$member['id']}/" . ($member['disabled_at'] === null ? 'disable' : 'enable')) ?>">
                            <?= Csrf::field() ?>
                            <button class="link" type="submit"><?= $member['disabled_at'] === null ? 'Disable' : 'Enable' ?></button>
                        </form>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
</div>

<form class="card" method="post" action="<?= $url() ?>">
    <?= Csrf::field() ?>
    <h2>Add a staff member</h2>
    <?php foreach ($errors as $error): ?>
        <p class="error" role="alert"><?= View::e($error) ?></p>
    <?php endforeach; ?>
    <label for="name">Name</label>
    <input id="name" name="name" maxlength="150" required value="<?= View::e($old['name'] ?? '') ?>">
    <label for="email">Email</label>
    <input id="email" name="email" type="email" maxlength="190" required value="<?= View::e($old['email'] ?? '') ?>">
    <label for="role">Role</label>
    <select id="role" name="role"><?php $options($old['role'] ?? 'election_manager'); ?></select>
    <ul>
        <?php foreach (Role::DESCRIPTIONS as $role => $description): ?>
            <li><strong><?= View::e(Role::LABELS[$role]) ?>:</strong> <?= View::e($description) ?></li>
        <?php endforeach; ?>
    </ul>
    <button type="submit">Send invitation</button>
</form>
