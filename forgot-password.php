<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/views.php';

function ms_post_string(string $key, string $default = ''): string
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
}

function ms_handle_forgot_password_post(PDO $pdo): void
{
    if (ms_post_string('action') !== 'request_reset') {
        return;
    }

    ms_require_csrf();

    try {
        $email = ms_post_string('email');
        if ($email === '') {
            throw new RuntimeException('Please enter your email address.');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Please enter a valid email address.');
        }

        $token = ms_password_reset_request($pdo, $email);

        if ($token !== null && ms_password_reset_show_link()) {
            ms_flash('success', 'Choose a new password for your account.');
            ms_redirect('reset-password.php?token=' . rawurlencode($token));
        }

        ms_flash('success', 'If an account exists for that email, password reset instructions have been sent.');
        ms_redirect('forgot-password.php');
    } catch (Throwable $exception) {
        ms_flash('error', $exception->getMessage());
        ms_redirect('forgot-password.php');
    }
}

$pdo = ms_db();
ms_handle_forgot_password_post($pdo);

ms_render_forgot_password_page(ms_consume_flash());
