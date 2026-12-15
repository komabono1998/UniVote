<?php

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\Role;
use App\Core\View;

$asset = fn (string $path): string => View::e(View::url("assets/{$path}"));
$link = function (string $path, string $label): string {
    $current = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH), '/');
    $active = $current === trim(View::url($path), '/') ? ' active" aria-current="page' : '';

    return '<li class="nav-item"><a class="nav-link' . $active . '" href="' . View::e(View::url($path)) . '">' . View::e($label) . '</a></li>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= View::e($title ?? '') ?> · <?= View::e(View::$appName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= $asset('logo.svg') ?>">
    <link rel="stylesheet" href="<?= $asset('vendor/bootstrap/bootstrap.min.css') ?>">
    <link rel="stylesheet" href="<?= $asset('app.css') ?>">
</head>
<body class="bg-body-tertiary">
    <nav class="navbar navbar-expand-md bg-body border-bottom">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="<?= View::e(View::url()) ?>">
                <img src="<?= $asset('logo.svg') ?>" alt="" width="32" height="32">
                <span><?= View::e(View::$appName) ?></span>
            </a>
            <?php View::$superAdmin = View::$superAdmins !== [] && Auth::isSuperAdmin(View::$user, ['super_admins' => View::$superAdmins]); ?>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#main-nav"
                    aria-controls="main-nav" aria-expanded="false" aria-label="Menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="main-nav">
                <ul class="navbar-nav ms-auto align-items-md-center">
                    <?php if (Auth::check()): ?>
                        <?= $link('dashboard', 'Dashboard') ?>
                        <?php if (Role::allows('audit.view')): ?><?= $link('audit', 'Audit log') ?><?php endif; ?>
                        <?php if (Role::allows('organization.manage')): ?>
                            <?= $link('staff', 'Staff') ?>
                            <?= $link('settings', 'Settings') ?>
                        <?php endif; ?>
                        <?php if (View::$superAdmin): ?><?= $link('platform', 'Platform') ?><?php endif; ?>
                        <li class="nav-item">
                            <form method="post" action="<?= View::e(View::url('logout')) ?>">
                                <?= Csrf::field() ?>
                                <button class="btn btn-outline-secondary btn-sm ms-md-3 my-2 my-md-0" type="submit">Log out</button>
                            </form>
                        </li>
                    <?php else: ?>
                        <?= $link('vote', 'Vote') ?>
                        <?= $link('login', 'Log in') ?>
                        <li class="nav-item">
                            <a class="btn btn-primary btn-sm ms-md-2 my-2 my-md-0" href="<?= View::e(View::url('register')) ?>">Register</a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </nav>

    <main class="container py-4 py-md-5">
        <?php if (isset($_SESSION['flash'])): ?>
            <?php $next = $_SESSION['flash']['next'] ?? null; ?>
            <div class="alert alert-<?= $_SESSION['flash']['error'] ? 'danger' : 'success' ?> d-flex flex-wrap align-items-center justify-content-between gap-2 flash" role="status">
                <span><?= View::e($_SESSION['flash']['message']) ?></span>
                <?php if ($next !== null): ?>
                    <a class="btn btn-sm btn-success fw-semibold flash-next" href="<?= View::e(View::url($next[1])) ?>"><?= View::e($next[0]) ?> →</a>
                <?php endif; ?>
            </div>
            <?php unset($_SESSION['flash']); ?>
        <?php endif; ?>
        <?= $content ?>
    </main>

    <footer class="py-4 text-center text-body-secondary small">
        <?= View::e(View::$appName) ?> · Secret ballots, kept apart from voter details
    </footer>
    <script src="<?= $asset('vendor/bootstrap/bootstrap.bundle.min.js') ?>"></script>
    <script src="<?= $asset('app.js') ?>"></script>
</body>
</html>
