<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
require __DIR__ . '/views.php';

function ms_post_string(string $key, string $default = ''): string
{
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : $default;
}

function ms_handle_register_post(PDO $pdo): void
{
    $action = ms_post_string('action');
    if ($action === '') {
        return;
    }

    ms_require_csrf();
    $returnTo = ms_internal_redirect_target($_POST['return_to'] ?? 'portal.php');

    try {
        switch ($action) {
            case 'register_user':
                $name = ms_post_string('name');
                $phone = ms_post_string('phone');
                $countryCode = ms_post_string('country_code', 'auto');
                $email = ms_post_string('email');
                $birthdate = ms_post_string('birthdate');
                $password = ms_post_string('password');

                if ($name === '') {
                    throw new RuntimeException('Please enter your name.');
                }
                if ($phone === '') {
                    throw new RuntimeException('Please enter your phone number.');
                }
                if ($email === '') {
                    throw new RuntimeException('Please enter your Gmail address.');
                }
                if ($birthdate === '') {
                    throw new RuntimeException('Please enter your birthdate.');
                }

                $user = ms_register_user($pdo, $name, $phone, $email, $password, $countryCode, $birthdate);
                ms_login_user($user);
                ms_flash('success', 'Account created. Welcome, ' . $user['name'] . '.');
                ms_redirect($returnTo);

            default:
                throw new RuntimeException('Unknown action: ' . $action);
        }
    } catch (Throwable $exception) {
        ms_flash('error', $exception->getMessage());
        ms_redirect('register.php');
    }
}

$pdo = ms_db();
ms_handle_register_post($pdo);

ms_render_register_page(ms_consume_flash());
