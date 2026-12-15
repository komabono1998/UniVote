<?php

declare(strict_types=1);

use App\Core\Csrf;
use App\Core\Router;
use App\Core\View;

// Under PHP's built-in server (php -S ... public/index.php), let it serve existing files such as CSS.
if (PHP_SAPI === 'cli-server') {
    $file = realpath(__DIR__ . rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)));
    if ($file !== false && is_file($file) && str_starts_with($file, __DIR__ . DIRECTORY_SEPARATOR) && $file !== __FILE__) {
        return false;
    }
}

$config = require dirname(__DIR__) . '/app/bootstrap.php';

// Many shared hosts end HTTPS at a proxy and only say so in X-Forwarded-Proto.
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

// An https app_url means the site must only be used over HTTPS.
if (str_starts_with($config['app_url'], 'https://')) {
    if (!$https) {
        if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
            http_response_code(403);
            exit('HTTPS is required.');
        }
        // The host name comes from the settings, never from the request.
        $origin = parse_url($config['app_url']);
        $port = isset($origin['port']) ? ":{$origin['port']}" : '';
        header("Location: https://{$origin['host']}{$port}{$_SERVER['REQUEST_URI']}", true, 301);
        exit;
    }
    header('Strict-Transport-Security: max-age=31536000');
}

session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => $https]);
// Keep sessions inside this account: the default temp folder can be shared between hosting customers.
$sessions = BASE_PATH . '/storage/sessions';
if (is_dir($sessions) && is_writable($sessions)) {
    session_save_path($sessions);
    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');
    ini_set('session.gc_maxlifetime', '7200');
}
ini_set('session.use_strict_mode', '1');
session_name('univote_session'); // other apps on the same host keep their own cookie
session_start();

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cross-Origin-Opener-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
// Bootstrap draws its small icons (select arrows, checkboxes, the menu button) as data: images.
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'");

$path = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));

// Work out the install prefix, whether the web root is the project folder or public/ itself.
// PHP's built-in server reports the requested path instead of the script for names like results.csv.
$script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME']);
$base = basename($script) === 'index.php' ? rtrim(str_replace('\\', '/', dirname($script)), '/') : '';
if (str_ends_with($base, '/public') && !str_starts_with($path, $base . '/')) {
    $base = substr($base, 0, -strlen('/public'));
}
if ($base !== '' && str_starts_with($path, $base)) {
    $path = substr($path, strlen($base));
}

View::$base = $base;
View::$appName = $config['app_name'];
View::$superAdmins = $config['super_admins'];

try {
    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'POST' && !Csrf::isValid($_POST['_token'] ?? null)) {
        // Usually a form left open past the session's lifetime. A browser says which page the form was on,
        // so send it back there, fresh, rather than to a dead end. Nothing from the form is used.
        $from = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $path = $from['path'] ?? '';
        $sameSite = ($from['host'] ?? null) === parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)
            && in_array($from['scheme'] ?? '', ['http', 'https'], true);
        // One leading slash only: "//elsewhere" would send the browser to another site.
        if ($sameSite && preg_match('#^/(?![/\\\\])#', $path) && !str_contains($path, '\\')) {
            View::flash('This page had expired, so nothing was sent. Please try again.', true);
            header('Location: ' . $path . (isset($from['query']) ? "?{$from['query']}" : ''), true, 303);
            exit;
        }
        View::render('error', ['title' => 'Page expired', 'message' => 'Go back, reload the page and try again.'], 403);
        exit;
    }

    $router = new Router();
    (require BASE_PATH . '/app/routes.php')($router, $config);

    if (!$router->dispatch($method, '/' . trim($path, '/'))) {
        View::render('error', ['title' => 'Not found', 'message' => 'That page does not exist.'], 404);
    }
} catch (Throwable $e) {
    error_log((string) $e);
    // A missing table or column almost always means new code is running on an old database.
    $pending = [];
    if ($e instanceof PDOException && in_array($e->getCode(), ['42S02', '42S22'], true)) {
        try {
            $pending = App\Core\Database::pendingMigrations(App\Core\Database::shared($config['db']));
        } catch (Throwable) {
        }
    }
    if ($pending !== []) {
        View::render('error', [
            'title'   => 'The database needs updating',
            'message' => 'This version of UniVote needs database changes that have not been applied ('
                . implode(', ', $pending) . '). On the server, run: php database/migrate.php',
        ], 503);
    } else {
        $message = $config['debug'] ? $e->getMessage() : 'Something went wrong. Please try again.';
        View::render('error', ['title' => 'Error', 'message' => $message], 500);
    }
}
