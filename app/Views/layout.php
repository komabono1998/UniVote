<?php

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Role;
use App\Core\View;

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($title ?? '') ?> · <?= View::e(View::$appName) ?></title>
    <link rel="stylesheet" href="<?= View::e(View::url('assets/app.css')) ?>">
</head>
<body>
    <header>
        <a class="brand" href="<?= View::e(View::url()) ?>"><?= View::e(View::$appName) ?></a>
        <?php View::$superAdmin = View::$superAdmins !== [] && Auth::isSuperAdmin(View::$user, ['super_admins' => View::$superAdmins]); ?>
        <nav>
            <?php if (Auth::check()): ?>
                <a href="<?= View::e(View::url('dashboard')) ?>">Dashboard</a>
                <?php if (Role::allows('audit.view')): ?>
                    <a href="<?= View::e(View::url('audit')) ?>">Audit log</a>
                <?php endif; ?>
                <?php if (Role::allows('organization.manage')): ?>
                    <a href="<?= View::e(View::url('staff')) ?>">Staff</a>
                    <a href="<?= View::e(View::url('settings')) ?>">Settings</a>
                <?php endif; ?>
                <?php if (View::$superAdmin): ?>
                    <a href="<?= View::e(View::url('platform')) ?>">Platform</a>
                <?php endif; ?>
                <form method="post" action="<?= View::e(View::url('logout')) ?>">
                    <?= Csrf::field() ?>
                    <button class="link" type="submit">Log out</button>
                </form>
            <?php else: ?>
                <a href="<?= View::e(View::url('login')) ?>">Log in</a>
                <a href="<?= View::e(View::url('register')) ?>">Register</a>
            <?php endif; ?>
        </nav>
    </header>
    <main>
        <?php if (isset($_SESSION['flash'])): ?>
            <p class="flash<?= $_SESSION['flash']['error'] ? ' flash-error' : '' ?>" role="status"><?= View::e($_SESSION['flash']['message']) ?></p>
            <?php unset($_SESSION['flash']); ?>
        <?php endif; ?>
        <?= $content ?>
    </main>
</body>
</html>
