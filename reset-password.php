<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/views.php';

function ms_post_string(string $key, string $default = ''): string
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
}

function ms_reset_token_from_request(): string
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        return ms_post_string('token');
    }

    return trim((string) ($_GET['token'] ?? ''));
}

function ms_handle_reset_password_post(PDO $pdo): void
{
    if (ms_post_string('action') !== 'reset_password') {
        return;
    }

    ms_require_csrf();

    $token = ms_post_string('token');

    try {
        ms_password_reset_complete(
            $pdo,
            $token,
            (string) ($_POST['password'] ?? ''),
            (string) ($_POST['password_confirmation'] ?? '')
        );

        ms_flash('success', 'Your password has been updated. You can sign in now.');
        ms_redirect('login.php');
    } catch (Throwable $exception) {
        ms_flash('error', $exception->getMessage());
        ms_redirect('reset-password.php?token=' . rawurlencode($token));
    }
}

$pdo = ms_db();
$token = ms_reset_token_from_request();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ms_handle_reset_password_post($pdo);
}

if ($token === '' || ms_password_reset_lookup($pdo, $token) === null) {
    ms_flash('error', 'This password reset link is invalid or has expired.');
    ms_redirect('forgot-password.php');
}

ms_render_reset_password_page(ms_consume_flash(), $token);
