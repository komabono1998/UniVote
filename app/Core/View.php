<?php

declare(strict_types=1);

namespace App\Core;

final class View
{
    /** URL prefix the app is installed under, e.g. "/UniVote" (empty at the domain root). */
    public static string $base = '';

    public static string $appName = 'UniVote';

    /** The signed-in user, once a page has looked them up. */
    public static ?array $user = null;

    public static bool $superAdmin = false;

    /** Email addresses of platform administrators, from the settings. */
    public static array $superAdmins = [];

    public static function render(string $view, array $data = [], int $status = 200): void
    {
        http_response_code($status);
        $content = self::capture($view, $data);
        echo self::capture('layout', $data + ['content' => $content]);
    }

    /** Renders a partial view (no layout) and returns its HTML. */
    public static function partial(string $view, array $data = []): string
    {
        return self::capture($view, $data);
    }

    /** Escape a value for HTML output. */
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function url(string $path = '/'): string
    {
        return self::$base . '/' . ltrim($path, '/');
    }

    public static function redirect(string $path): never
    {
        header('Location: ' . self::url($path), true, 303);
        exit;
    }

    /** Show an error page and stop. */
    public static function abort(int $status, string $title, string $message): never
    {
        self::render('error', ['title' => $title, 'message' => $message], $status);
        exit;
    }

    /** Show a message on the next page. */
    /**
     * A message for the next page. $next is an optional button that leads on: [label, path],
     * such as ['Import voters', 'elections/4/voters#add-voters'].
     */
    public static function flash(string $message, bool $isError = false, ?array $next = null): void
    {
        $_SESSION['flash'] = ['message' => $message, 'error' => $isError, 'next' => $next];
    }

    /** A coloured badge for an election or organisation status. */
    public static function status(string $status): string
    {
        $colour = [
            'draft' => 'secondary', 'open' => 'success', 'paused' => 'warning', 'closed' => 'dark',
            'approved' => 'success', 'pending' => 'warning', 'suspended' => 'danger',
        ][$status] ?? 'secondary';

        return '<span class="badge rounded-pill text-bg-' . $colour . '">' . self::e(ucfirst($status)) . '</span>';
    }

    /** Bootstrap's class for a form control, marked invalid when the field has an error. */
    public static function invalid(array $errors, string $key): string
    {
        return isset($errors[$key]) ? ' is-invalid' : '';
    }

    /** The message under a form control with an error, or nothing. */
    public static function feedback(array $errors, string $key): string
    {
        return isset($errors[$key]) ? '<div class="invalid-feedback">' . self::e($errors[$key]) . '</div>' : '';
    }

    private static function capture(string $__view, array $__data): string
    {
        extract($__data, EXTR_SKIP);
        ob_start();
        require BASE_PATH . "/app/Views/{$__view}.php";

        return (string) ob_get_clean();
    }
}
