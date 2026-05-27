<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/views.php';

function ms_post_string(string $key, string $default = ''): string
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
}

function ms_handle_login_get(PDO $pdo): void
{
    try {
        ms_oauth_handle_callback($pdo);
    } catch (Throwable $exception) {
        ms_flash('error', $exception->getMessage());
        ms_redirect('login.php#social-option');
    }
}

function ms_handle_login_post(PDO $pdo): void
{
    $action = ms_post_string('action');
    if ($action === '') {
        return;
    }

    ms_require_csrf();
    $returnTo = ms_internal_redirect_target($_POST['return_to'] ?? 'portal.php');

    try {
        if (in_array($action, ['login_google', 'login_facebook'], true)) {
            $provider = $action === 'login_google' ? 'google' : 'facebook';
            ms_oauth_start_login($provider, $returnTo);
        }

        switch ($action) {
            case 'login_existing':
                $name = ms_post_string('name');
                $password = ms_post_string('password');
                if ($name === '') {
                    throw new RuntimeException('Please enter your name.');
                }

                $user = ms_user_by_name($pdo, $name) ?? ms_user_by_email($pdo, $name);
                if (!$user) {
                    throw new RuntimeException('No account was found for that name.');
                }

                $passwordHash = trim((string) ($user['password_hash'] ?? ''));
                if ($passwordHash !== '') {
                    if ($password === '' || !password_verify($password, $passwordHash)) {
                        throw new RuntimeException('The password you entered is incorrect.');
                    }
                }

                ms_login_user($user);
                ms_flash('success', 'Welcome back, ' . $user['name'] . '.');
                ms_redirect($returnTo);

            default:
                throw new RuntimeException('Unknown action: ' . $action);
        }
    } catch (Throwable $exception) {
        ms_flash('error', $exception->getMessage());
        if (in_array($action, ['login_google', 'login_facebook'], true)) {
            ms_redirect('login.php#social-option');
        }

        ms_redirect('login.php');
    }
}

$pdo = ms_db();
ms_handle_login_get($pdo);
ms_handle_login_post($pdo);

ms_render_login_page(ms_consume_flash());
