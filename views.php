<?php
declare(strict_types=1);

function ms_current_request_uri(): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? 'portal.php';
    return preg_replace('/[\r\n]+/', '', $uri);
}

function ms_dashboard_allowed_views(array $user): array
{
    if (($user['role'] ?? '') === 'client') {
        return ['overview', 'services', 'book', 'appointments', 'calendar', 'notifications', 'profile'];
    }

    if (($user['role'] ?? '') === 'admin') {
        return ['overview', 'appointments', 'calendar', 'notifications', 'profile', 'manage'];
    }

    return ['overview', 'book', 'appointments', 'calendar', 'notifications', 'profile', 'manage'];
}

function ms_dashboard_current_view(array $user): string
{
    $requested = strtolower(trim((string) ($_GET['view'] ?? 'overview')));
    if ($requested === '' || $requested === 'home') {
        $requested = 'overview';
    }

    return in_array($requested, ms_dashboard_allowed_views($user), true) ? $requested : 'overview';
}

function ms_dashboard_view_label(string $view, array $user): string
{
    return match ($view) {
        'overview' => ($user['role'] ?? '') === 'client' ? 'Dashboard' : 'Overview',
        'services' => 'Services',
        'book' => 'Book',
        'appointments' => 'Appointments',
        'calendar' => 'Calendar',
        'notifications' => 'Notifications',
        'profile' => 'Profile',
        'manage' => 'Manage',
        default => ucfirst($view),
    };
}

function ms_manage_section(array $user): string
{
    if (($user['role'] ?? '') !== 'admin') {
        return 'schedule';
    }

    $section = strtolower(trim((string) ($_GET['section'] ?? 'users')));
    $allowed = ['users', 'services', 'availability', 'schedule'];

    return in_array($section, $allowed, true) ? $section : 'users';
}

function ms_manage_url(string $section): string
{
    return ms_dashboard_url('manage', ['section' => $section]);
}

function ms_dashboard_url(string $view, array $query = [], ?string $fragment = null): string
{
    $params = array_merge(['view' => $view], $query);
    $url = 'portal.php';
    $queryString = http_build_query($params);
    if ($queryString !== '') {
        $url .= '?' . $queryString;
    }

    if ($fragment !== null && $fragment !== '') {
        $url .= '#' . rawurlencode($fragment);
    }

    return $url;
}

function ms_dashboard_calendar_reference(?string $monthParam = null, ?string $dayParam = null): DateTimeImmutable
{
    $timezone = new DateTimeZone(MS_TIMEZONE);
    $monthParam = trim((string) $monthParam);
    $dayParam = trim((string) $dayParam);

    if ($monthParam !== '' && preg_match('/^\d{4}-\d{2}$/', $monthParam) === 1) {
        return new DateTimeImmutable($monthParam . '-01 00:00:00', $timezone);
    }

    if ($dayParam !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dayParam) === 1) {
        return (new DateTimeImmutable($dayParam . ' 00:00:00', $timezone))
            ->modify('first day of this month')
            ->setTime(0, 0, 0);
    }

    return ms_now()->modify('first day of this month')->setTime(0, 0, 0);
}

function ms_dashboard_calendar_selected_day(DateTimeImmutable $reference, array $appointments, ?string $dayParam = null): DateTimeImmutable
{
    $timezone = new DateTimeZone(MS_TIMEZONE);
    $dayParam = trim((string) $dayParam);

    if ($dayParam !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dayParam) === 1) {
        $selected = new DateTimeImmutable($dayParam . ' 00:00:00', $timezone);
        if ($selected->format('Y-m') === $reference->format('Y-m')) {
            return $selected;
        }
    }

    $today = ms_now()->setTime(0, 0, 0);
    if ($reference->format('Y-m') === $today->format('Y-m')) {
        return $today;
    }

    foreach ($appointments as $appointment) {
        $startValue = (string) ($appointment['appointment_start'] ?? '');
        if ($startValue === '') {
            continue;
        }

        $start = ms_parse_datetime($startValue)->setTime(0, 0, 0);
        if ($start->format('Y-m') === $reference->format('Y-m')) {
            return $start;
        }
    }

    return $reference->setDate(
        (int) $reference->format('Y'),
        (int) $reference->format('m'),
        1
    )->setTime(0, 0, 0);
}

function ms_group_appointments_by_day(array $appointments): array
{
    $grouped = [];
    foreach ($appointments as $appointment) {
        $dayKey = substr((string) ($appointment['appointment_start'] ?? ''), 0, 10);
        if ($dayKey === '') {
            continue;
        }

        $grouped[$dayKey][] = $appointment;
    }

    return $grouped;
}

function ms_form_meta_fields(?string $returnTo = null): string
{
    $returnTo ??= ms_current_request_uri();

    return '<input type="hidden" name="csrf" value="' . ms_h(ms_csrf_token()) . '">' .
        '<input type="hidden" name="return_to" value="' . ms_h($returnTo) . '">';
}

function ms_badge(string $label, string $class): string
{
    return '<span class="badge ' . ms_h($class) . '">' . ms_h($label) . '</span>';
}

function ms_role_badge(string $role): string
{
    return ms_badge(ucfirst($role), 'badge-role badge-role-' . $role);
}

function ms_status_badge(string $status): string
{
    $map = [
        'pending' => 'badge-warning',
        'approved' => 'badge-success',
        'completed' => 'badge-info',
        'cancelled' => 'badge-danger',
    ];

    return ms_badge(ucfirst($status), $map[$status] ?? 'badge-neutral');
}

function ms_payment_badge(string $status): string
{
    $map = [
        'unpaid' => 'badge-warning',
        'paid' => 'badge-success',
        'refunded' => 'badge-danger',
    ];

    return ms_badge(ucfirst($status), $map[$status] ?? 'badge-neutral');
}

function ms_calendar_badge(string $status): string
{
    $map = [
        'queued' => 'badge-warning',
        'synced' => 'badge-success',
        'failed' => 'badge-danger',
    ];

    return ms_badge('Calendar ' . ucfirst($status), $map[$status] ?? 'badge-neutral');
}

function ms_notification_badge(string $status): string
{
    $map = [
        'queued' => 'badge-warning',
        'sent' => 'badge-success',
        'failed' => 'badge-danger',
    ];

    return ms_badge(ucfirst($status), $map[$status] ?? 'badge-neutral');
}

function ms_channel_label(string $channel): string
{
    return match ($channel) {
        'email' => 'Email',
        'sms' => 'SMS',
        'in_app' => 'In-app',
        default => ucfirst($channel),
    };
}

function ms_service_price_label(array $service, ?string $currencyCode = null): string
{
    $price = (int) $service['price_cents'];
    return $price > 0 ? ms_money($price, $currencyCode) : 'Free';
}

function ms_render_flash_messages(array $flashes): string
{
    if ($flashes === []) {
        return '';
    }

    $html = '<div class="flash-stack">';
    foreach ($flashes as $flash) {
        $type = $flash['type'] ?? 'info';
        $message = $flash['message'] ?? '';
        $html .= '<div class="flash flash-' . ms_h($type) . '">' . ms_h($message) . '</div>';
    }
    $html .= '</div>';

    return $html;
}

function ms_render_stat_card(string $label, string $value, string $hint = '', string $tone = 'neutral', ?string $key = null): string
{
    $keyAttr = $key !== null ? ' data-summary-card="' . ms_h($key) . '"' : '';
    $valueAttr = $key !== null ? ' data-summary-value="' . ms_h($key) . '"' : '';
    $hintAttr = $key !== null ? ' data-summary-hint="' . ms_h($key) . '"' : '';

    return '<article class="stat-card stat-card-' . ms_h($tone) . '"' . $keyAttr . '>' .
        '<span class="stat-label">' . ms_h($label) . '</span>' .
        '<strong class="stat-value"' . $valueAttr . '>' . ms_h($value) . '</strong>' .
        ($hint !== '' ? '<span class="stat-hint"' . $hintAttr . '>' . ms_h($hint) . '</span>' : '') .
        '</article>';
}

function ms_render_google_mark(): string
{
    return '<span class="auth-google-mark" aria-hidden="true"><span>G</span></span>';
}

function ms_render_facebook_mark(): string
{
    return '<span class="auth-facebook-mark" aria-hidden="true"><span>f</span></span>';
}

function ms_notification_message_preview(string $message, int $limit = 96): string
{
    $message = trim($message);
    if ($message === '') {
        return 'No message available.';
    }

    $length = function_exists('mb_strlen') ? mb_strlen($message) : strlen($message);
    if ($length <= $limit) {
        return $message;
    }

    $sliceLength = max(1, $limit - 3);
    if (function_exists('mb_substr')) {
        return rtrim(mb_substr($message, 0, $sliceLength)) . '...';
    }

    return rtrim(substr($message, 0, $sliceLength)) . '...';
}

function ms_render_notification_details(array $notification): string
{
    $message = (string) ($notification['message'] ?? '');
    $serviceName = (string) ($notification['service_name'] ?? '');
    $recipientName = (string) ($notification['recipient_name'] ?? '');
    $channel = (string) ($notification['channel'] ?? '');
    $type = (string) ($notification['type'] ?? '');
    $status = (string) ($notification['status'] ?? '');
    $appointmentStatus = (string) ($notification['appointment_status'] ?? '');
    $scheduledFor = (string) ($notification['scheduled_for'] ?? '');
    $appointmentStart = (string) ($notification['appointment_start'] ?? '');
    $appointmentEnd = (string) ($notification['appointment_end'] ?? '');

    $appointmentWindow = 'n/a';
    if ($appointmentStart !== '') {
        $appointmentWindow = ms_format_datetime($appointmentStart);
        if ($appointmentEnd !== '') {
            $appointmentWindow .= ' - ' . ms_format_datetime($appointmentEnd);
        }
    }

    ob_start();
    ?>
    <details class="notification-details">
        <summary>View message</summary>
        <div class="notification-details__body">
            <p class="notification-details__message"><?= ms_h($message !== '' ? $message : 'No message available.') ?></p>
            <dl class="notification-details__grid">
                <div class="notification-details__field">
                    <dt>Service</dt>
                    <dd><?= ms_h($serviceName !== '' ? $serviceName : 'n/a') ?></dd>
                </div>
                <div class="notification-details__field">
                    <dt>Recipient</dt>
                    <dd><?= ms_h($recipientName !== '' ? $recipientName : 'n/a') ?></dd>
                </div>
                <div class="notification-details__field">
                    <dt>Channel</dt>
                    <dd><?= ms_h($channel !== '' ? ms_channel_label($channel) : 'n/a') ?></dd>
                </div>
                <div class="notification-details__field">
                    <dt>Type</dt>
                    <dd><?= ms_h($type !== '' ? $type : 'n/a') ?></dd>
                </div>
                <div class="notification-details__field">
                    <dt>Status</dt>
                    <dd><?= ms_h($status !== '' ? ucfirst($status) : 'n/a') ?></dd>
                </div>
                <div class="notification-details__field">
                    <dt>Scheduled</dt>
                    <dd><?= ms_h($scheduledFor !== '' ? ms_format_datetime($scheduledFor) : 'n/a') ?></dd>
                </div>
                <div class="notification-details__field">
                    <dt>Appointment status</dt>
                    <dd><?= ms_h($appointmentStatus !== '' ? ucfirst($appointmentStatus) : 'n/a') ?></dd>
                </div>
                <div class="notification-details__field">
                    <dt>Appointment window</dt>
                    <dd><?= ms_h($appointmentWindow) ?></dd>
                </div>
            </dl>
        </div>
    </details>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_notification_actions(array $user, array $notification): string
{
    if (!ms_can_manage_notification($user, $notification)) {
        return '';
    }

    $notificationId = (int) ($notification['id'] ?? 0);
    $returnTo = ms_current_request_uri();
    $type = (string) ($notification['type'] ?? '');
    $canReply = $type === 'message';

    ob_start();
    ?>
    <div class="notification-card__actions">
        <form method="post" class="inline-form notification-card__delete-form" onsubmit="return confirm('Hide this message from your feed?');">
            <input type="hidden" name="action" value="delete_notification">
            <input type="hidden" name="notification_id" value="<?= $notificationId ?>">
            <?= ms_form_meta_fields($returnTo) ?>
            <button class="btn btn-danger btn-small" type="submit">Delete</button>
        </form>

        <?php if ($canReply): ?>
            <details class="message-box notification-card__reply">
                <summary>Reply</summary>
                <form method="post" class="message-form">
                    <input type="hidden" name="action" value="reply_message">
                    <input type="hidden" name="notification_id" value="<?= $notificationId ?>">
                    <?= ms_form_meta_fields($returnTo) ?>
                    <textarea name="message" rows="2" placeholder="Write a reply..." required></textarea>
                    <button class="btn btn-secondary btn-small" type="submit">Send reply</button>
                </form>
            </details>
        <?php endif; ?>
    </div>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_landing(array $flashes): void
{
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | Online Appointment Booking</title>
    <link rel="stylesheet" href="styles.css">
    <script defer src="app.js"></script>
</head>
<body class="landing-body">
<main class="landing-shell auth-shell">
    <section class="auth-panel">
        <div class="panel-heading">
            <span class="eyebrow">Get started</span>
            <h2>Choose an option.</h2>
            <p>Sign in with an email or create a client account.</p>
        </div>
        <?= ms_render_flash_messages($flashes) ?>
        <div class="quick-login-grid">
            <a class="feature-card" href="login.php">
                <span>Login</span>
                <strong>Sign in</strong>
                <p>Open your dashboard.</p>
            </a>
            <a class="feature-card" href="register.php">
                <span>Register</span>
                <strong>Create account</strong>
                <p>Create a client profile.</p>
            </a>
        </div>
    </section>
</main>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_render_login_page(array $flashes): void
{
    $returnTo = 'portal.php';

    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | Login</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="landing-body auth-page-body">
<main class="auth-page-shell">
    <section class="auth-card">
        <div class="auth-brand-row">
            <span class="auth-brand-mark">M</span>
            <span class="auth-brand-name"><?= ms_h(MS_APP_NAME) ?></span>
        </div>
        <h1>Sign in</h1>
        <p class="auth-page-copy">Sign in with your registered name and password, or continue with Google or Facebook.</p>
        <?= ms_render_flash_messages($flashes) ?>

        <form method="post" class="auth-form auth-login-form" id="login-form">
            <input type="hidden" name="action" value="login_existing">
            <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
            <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
            <label>
                <span>Name</span>
                <input type="text" name="name" placeholder="Your registered name" autocomplete="username" required>
            </label>
            <label>
                <span>Password</span>
                <input type="password" name="password" placeholder="Password" autocomplete="current-password" required>
            </label>
            <p class="auth-forgot-row">
                <a href="forgot-password.php">Forgot password?</a>
            </p>
            <button class="btn btn-primary btn-block" type="submit">Sign in</button>
        </form>

        <div class="auth-divider"><span>OR</span></div>

        <div class="auth-social-grid" id="social-option">
            <form method="post" class="auth-social-form">
                <input type="hidden" name="action" value="login_google">
                <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                <button class="auth-provider-btn auth-provider-btn-google" type="submit">
                    <?= ms_render_google_mark() ?>
                    <span>Continue with Google</span>
                </button>
            </form>

            <form method="post" class="auth-social-form">
                <input type="hidden" name="action" value="login_facebook">
                <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                <button class="auth-provider-btn auth-provider-btn-facebook" type="submit">
                    <?= ms_render_facebook_mark() ?>
                    <span>Continue with Facebook</span>
                </button>
            </form>
        </div>

        <p class="auth-footer">
            Need an account? <a href="register.php">Register</a>.
        </p>
    </section>
</main>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_render_forgot_password_page(array $flashes): void
{
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | Forgot password</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="landing-body auth-page-body">
<main class="auth-page-shell">
    <section class="auth-card">
        <div class="auth-brand-row">
            <span class="auth-brand-mark">M</span>
            <span class="auth-brand-name"><?= ms_h(MS_APP_NAME) ?></span>
        </div>
        <h1>Forgot password</h1>
        <p class="auth-page-copy">Enter the email address on your account and we will help you set a new password.</p>
        <?= ms_render_flash_messages($flashes) ?>

        <form method="post" class="auth-form">
            <input type="hidden" name="action" value="request_reset">
            <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
            <label>
                <span>Email</span>
                <input type="email" name="email" placeholder="you@example.com" autocomplete="email" required>
            </label>
            <button class="btn btn-primary btn-block" type="submit">Send reset link</button>
        </form>

        <p class="auth-footer">
            Remembered your password? <a href="login.php">Back to sign in</a>.
        </p>
    </section>
</main>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_render_reset_password_page(array $flashes, string $token): void
{
    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | Reset password</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="landing-body auth-page-body">
<main class="auth-page-shell">
    <section class="auth-card">
        <div class="auth-brand-row">
            <span class="auth-brand-mark">M</span>
            <span class="auth-brand-name"><?= ms_h(MS_APP_NAME) ?></span>
        </div>
        <h1>Reset password</h1>
        <p class="auth-page-copy">Choose a new password for your account.</p>
        <?= ms_render_flash_messages($flashes) ?>

        <form method="post" class="auth-form">
            <input type="hidden" name="action" value="reset_password">
            <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
            <input type="hidden" name="token" value="<?= ms_h($token) ?>">
            <label>
                <span>New password</span>
                <input type="password" name="password" placeholder="At least 8 characters" autocomplete="new-password" required>
            </label>
            <label>
                <span>Confirm new password</span>
                <input type="password" name="password_confirmation" placeholder="Repeat your new password" autocomplete="new-password" required>
            </label>
            <button class="btn btn-primary btn-block" type="submit">Update password</button>
        </form>

        <p class="auth-footer">
            <a href="login.php">Back to sign in</a>.
        </p>
    </section>
</main>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_render_register_page(array $flashes): void
{
    $returnTo = 'portal.php';
    $today = date('Y-m-d');

    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | Register</title>
    <link rel="stylesheet" href="styles.css">
</head>
<body class="landing-body auth-page-body">
<main class="auth-page-shell">
    <section class="auth-card">
        <div class="auth-brand-row">
            <span class="auth-brand-mark">M</span>
            <span class="auth-brand-name"><?= ms_h(MS_APP_NAME) ?></span>
        </div>
        <h1>Create client account</h1>
        <p class="auth-page-copy">Fill in your details to register as a client. Staff and admin accounts are created separately.</p>
        <?= ms_render_flash_messages($flashes) ?>

        <form method="post" class="auth-form auth-register-form">
            <input type="hidden" name="action" value="register_user">
            <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
            <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
            <div class="form-grid form-grid-2">
                <label>
                    <span>Name</span>
                    <input type="text" name="name" placeholder="Your full name" required>
                </label>
                <label>
                    <span>Phone number</span>
                    <input type="tel" name="phone" placeholder="+65 9123 4567" required>
                </label>
            </div>
            <div class="form-grid form-grid-2">
                <label>
                    <span>Country / nationality</span>
                    <select name="country_code" required>
                        <option value="auto">Auto-detect from phone</option>
                        <option value="US">United States</option>
                        <option value="PH">Philippines</option>
                    </select>
                    <small class="muted">Choose Philippines to display prices in pesos.</small>
                </label>
                <label>
                    <span>Birthdate</span>
                    <input type="date" name="birthdate" max="<?= ms_h($today) ?>" required>
                </label>
            </div>
            <div class="form-grid form-grid-2">
                <label>
                    <span>Gmail</span>
                    <input type="email" name="email" placeholder="you@gmail.com" required>
                </label>
                <label>
                    <span>Password</span>
                    <input type="password" name="password" placeholder="Create a password" autocomplete="new-password" required>
                </label>
            </div>
            <p class="fine-print">This form creates client accounts only.</p>
            <button class="btn btn-primary btn-block" type="submit">Create account</button>
        </form>

        <p class="auth-footer">
            Already have an account? <a href="login.php">Log in</a>.
        </p>
    </section>
</main>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_can_manage_appointment(array $user, array $appointment): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }

    if ($user['role'] === 'staff') {
        return (int) $appointment['staff_id'] === (int) $user['id'];
    }

    return (int) $appointment['user_id'] === (int) $user['id'];
}

function ms_can_delete_appointment(array $user, array $appointment): bool
{
    if ($user['role'] === 'admin') {
        return true;
    }

    if (!ms_can_manage_appointment($user, $appointment)) {
        return false;
    }

    $status = (string) ($appointment['status'] ?? '');
    if ($user['role'] === 'client') {
        return in_array($status, ['pending', 'approved', 'cancelled'], true);
    }

    return in_array($status, ['pending', 'approved', 'cancelled'], true);
}

function ms_render_appointment_actions(array $user, array $appointment): string
{
    if (!ms_can_manage_appointment($user, $appointment)) {
        return '<span class="muted">No actions</span>';
    }

    $returnTo = ms_current_request_uri();
    $html = '<div class="action-stack">';

    if ($user['role'] === 'client') {
        if (in_array($appointment['status'], ['pending', 'approved'], true)) {
            $html .= '<a class="btn btn-secondary btn-small" href="' . ms_h(ms_dashboard_url('book', ['edit' => (int) $appointment['id']], 'book')) . '">Reschedule</a>';
            $html .= '<form method="post" class="inline-form">';
            $html .= '<input type="hidden" name="action" value="cancel_appointment">';
            $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
            $html .= ms_form_meta_fields($returnTo);
            $html .= '<button class="btn btn-danger btn-small" type="submit">Cancel</button>';
            $html .= '</form>';
        }

        if (ms_can_delete_appointment($user, $appointment)) {
            $html .= '<form method="post" class="inline-form" onsubmit="return confirm(\'Delete this appointment? This cannot be undone.\')">';
            $html .= '<input type="hidden" name="action" value="delete_appointment">';
            $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
            $html .= ms_form_meta_fields($returnTo);
            $html .= '<button class="btn btn-danger btn-small" type="submit">Delete</button>';
            $html .= '</form>';
        }

        return $html . '</div>';
    }

    if ($appointment['status'] === 'pending') {
        $html .= '<form method="post" class="inline-form">';
        $html .= '<input type="hidden" name="action" value="approve_appointment">';
        $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
        $html .= ms_form_meta_fields($returnTo);
        $html .= '<button class="btn btn-success btn-small" type="submit">Approve</button>';
        $html .= '</form>';
    }

    if ($appointment['status'] === 'approved') {
        $html .= '<form method="post" class="inline-form">';
        $html .= '<input type="hidden" name="action" value="complete_appointment">';
        $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
        $html .= ms_form_meta_fields($returnTo);
        $html .= '<button class="btn btn-primary btn-small" type="submit">Mark complete</button>';
        $html .= '</form>';
    }

    if (in_array($appointment['status'], ['pending', 'approved'], true)) {
        if (($user['role'] ?? '') !== 'admin') {
            $html .= '<a class="btn btn-secondary btn-small" href="' . ms_h(ms_dashboard_url('book', ['edit' => (int) $appointment['id']], 'book')) . '">Edit</a>';
        }
        $html .= '<form method="post" class="inline-form">';
        $html .= '<input type="hidden" name="action" value="cancel_appointment">';
        $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
        $html .= ms_form_meta_fields($returnTo);
        $html .= '<button class="btn btn-danger btn-small" type="submit">Cancel</button>';
        $html .= '</form>';
    }

    if (ms_can_delete_appointment($user, $appointment)) {
        $html .= '<form method="post" class="inline-form" onsubmit="return confirm(\'Delete this appointment? This cannot be undone.\')">';
        $html .= '<input type="hidden" name="action" value="delete_appointment">';
        $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
        $html .= ms_form_meta_fields($returnTo);
        $html .= '<button class="btn btn-danger btn-small" type="submit">Delete</button>';
        $html .= '</form>';
    }

    if ((string) $appointment['payment_status'] !== 'paid') {
        $html .= '<form method="post" class="inline-form">';
        $html .= '<input type="hidden" name="action" value="mark_paid">';
        $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
        $html .= '<input type="hidden" name="payment_provider" value="stripe">';
        $html .= ms_form_meta_fields($returnTo);
        $html .= '<button class="btn btn-sun btn-small" type="submit">Mark paid</button>';
        $html .= '</form>';
    }

    $html .= '<details class="message-box"><summary>Message client</summary>';
    $html .= '<form method="post" class="message-form">';
    $html .= '<input type="hidden" name="action" value="send_message">';
    $html .= '<input type="hidden" name="appointment_id" value="' . (int) $appointment['id'] . '">';
    $html .= ms_form_meta_fields($returnTo);
    $html .= '<textarea name="message" rows="2" placeholder="Write a quick note to the client..." required></textarea>';
    $html .= '<button class="btn btn-secondary btn-small" type="submit">Send</button>';
    $html .= '</form></details>';

    return $html . '</div>';
}

function ms_render_appointments_table(array $user, array $appointments): string
{
    $currencyCode = ms_user_currency_code($user);

    ob_start();
    ?>
    <div class="table-wrap">
        <table class="data-table">
            <thead>
            <tr>
                <th>Appointment</th>
                <th>Client</th>
                <th>Staff</th>
                <th>Status</th>
                <th>Payment</th>
                <th>Calendar</th>
                <th>Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if ($appointments === []): ?>
                <tr>
                    <td colspan="7">
                        <div class="empty-state">
                            <strong>No appointments yet.</strong>
                            <span>Create a booking to populate the calendar.</span>
                        </div>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($appointments as $appointment): ?>
                    <tr>
                        <td>
                            <div class="table-primary">
                                <strong><?= ms_h($appointment['service_name']) ?></strong>
                                <span><?= ms_h(ms_format_datetime($appointment['appointment_start'])) ?></span>
                                <small><?= ms_h(ms_format_datetime($appointment['appointment_end'])) ?></small>
                            </div>
                        </td>
                        <td>
                            <div class="table-stack">
                                <strong><?= ms_h($appointment['client_name']) ?></strong>
                                <span><?= ms_h($appointment['client_email']) ?></span>
                            </div>
                        </td>
                        <td>
                            <div class="table-stack">
                                <strong><?= ms_h($appointment['staff_name']) ?></strong>
                                <span><?= ms_h(ms_money((int) $appointment['price_cents'], $currencyCode)) ?></span>
                            </div>
                        </td>
                        <td><?= ms_status_badge((string) $appointment['status']) ?></td>
                        <td>
                            <div class="badge-stack">
                                <?= ms_payment_badge((string) $appointment['payment_status']) ?>
                                <span class="muted"><?= ms_h((string) $appointment['payment_provider']) ?></span>
                            </div>
                        </td>
                        <td><?= ms_calendar_badge((string) $appointment['calendar_status']) ?></td>
                        <td><?= ms_render_appointment_actions($user, $appointment) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_booking_form(
    array $user,
    array $services,
    array $staffMembers,
    ?array $editAppointment,
    ?int $prefillServiceId = null
): string
{
    $isEditing = $editAppointment !== null;
    $currencyCode = ms_user_currency_code($user);
    $serviceId = (int) ($editAppointment['service_id'] ?? ($prefillServiceId ?? ($services[0]['id'] ?? 0)));
    $staffId = (int) ($editAppointment['staff_id'] ?? 0);
    $date = $editAppointment ? substr((string) $editAppointment['appointment_start'], 0, 10) : ms_now()->modify('+1 day')->format('Y-m-d');
    $time = $editAppointment ? substr((string) $editAppointment['appointment_start'], 11, 5) : '09:00';
    $notes = (string) ($editAppointment['notes'] ?? '');
    $paymentProvider = (string) ($editAppointment['payment_provider'] ?? 'stripe');
    $payNow = !$editAppointment || (string) ($editAppointment['payment_status'] ?? 'unpaid') === 'paid';
    $selectedSlotStart = $editAppointment['appointment_start'] ?? '';
    $selectedSlotEnd = $editAppointment['appointment_end'] ?? '';
    $selectedSlotStaff = $staffId > 0 ? (string) $staffId : '';
    $buttonLabel = $isEditing ? 'Reschedule appointment' : 'Book appointment';
    $returnQuery = [];
    if ($isEditing || $prefillServiceId !== null) {
        $returnQuery['service_id'] = $serviceId;
    }
    $returnTo = ms_dashboard_url('book', $returnQuery);

    ob_start();
    ?>
    <section class="panel panel-book" id="book">
        <div class="panel-heading">
            <span class="eyebrow">Book appointment</span>
            <h2><?= $isEditing ? 'Reschedule appointment' : 'Book appointment' ?></h2>
            <p>Pick a service, date, and staff member.</p>
        </div>
        <div class="booking-grid">
            <form method="post" class="booking-form" id="booking-form">
                <input type="hidden" name="action" value="<?= $isEditing ? 'reschedule_appointment' : 'create_appointment' ?>">
                <input type="hidden" name="appointment_id" value="<?= (int) ($editAppointment['id'] ?? 0) ?>">
                <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                <input type="hidden" name="selected_slot_start" id="selected_slot_start" value="<?= ms_h((string) $selectedSlotStart) ?>">
                <input type="hidden" name="selected_slot_end" id="selected_slot_end" value="<?= ms_h((string) $selectedSlotEnd) ?>">
                <input type="hidden" name="selected_slot_staff_id" id="selected_slot_staff_id" value="<?= ms_h((string) $selectedSlotStaff) ?>">

                <div class="form-grid form-grid-2">
                    <label>
                        <span>Service</span>
                        <select name="service_id" id="service_id" required>
                            <?php foreach ($services as $service): ?>
                                <option value="<?= (int) $service['id'] ?>" <?= $serviceId === (int) $service['id'] ? 'selected' : '' ?>>
                                    <?= ms_h($service['name']) ?> - <?= ms_h(ms_service_price_label($service, $currencyCode)) ?> - <?= (int) $service['duration_minutes'] ?> min
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>
                        <span>Preferred staff</span>
                        <select name="staff_id" id="staff_id">
                            <option value="">Auto assign</option>
                            <?php foreach ($staffMembers as $staff): ?>
                                <option value="<?= (int) $staff['id'] ?>" <?= $staffId === (int) $staff['id'] ? 'selected' : '' ?>>
                                    <?= ms_h($staff['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </div>

                <div class="form-grid form-grid-3">
                    <label>
                        <span>Date</span>
                        <input type="date" name="appointment_date" id="appointment_date" value="<?= ms_h($date) ?>" required>
                    </label>
                    <label>
                        <span>Time</span>
                        <input type="time" name="appointment_time" id="appointment_time" value="<?= ms_h($time) ?>" step="900" required>
                    </label>
                    <label>
                        <span>Payment provider</span>
                        <select name="payment_provider" id="payment_provider">
                            <option value="stripe" <?= $paymentProvider === 'stripe' ? 'selected' : '' ?>>Stripe</option>
                            <option value="paypal" <?= $paymentProvider === 'paypal' ? 'selected' : '' ?>>PayPal</option>
                        </select>
                    </label>
                </div>

                <label class="checkbox-row">
                    <input type="checkbox" name="pay_now" value="1" <?= $payNow ? 'checked' : '' ?>>
                    <span>Capture payment now</span>
                </label>

                <label>
                    <span>Notes</span>
                    <textarea name="notes" rows="4" placeholder="Add symptoms, special requests, salon preferences, or internal notes."><?= ms_h($notes) ?></textarea>
                </label>

                <div class="form-actions">
                    <button class="btn btn-primary" type="submit"><?= ms_h($buttonLabel) ?></button>
                    <?php if ($isEditing): ?>
                        <a class="btn btn-secondary" href="<?= ms_h(ms_dashboard_url('book', $serviceId > 0 ? ['service_id' => $serviceId] : [])) ?>">Clear edit mode</a>
                    <?php endif; ?>
                </div>

                <p class="fine-print">The booking form supports fallback manual entry, but the slot picker on the right gives the fastest, safest selection path.</p>
            </form>

            <aside class="slot-panel">
                <div class="slot-panel__header">
                    <h3>Available slots</h3>
                    <p>Choose a slot and the form will fill staff, start time, and end time for you.</p>
                </div>
                <div id="slot-results" class="slot-results" data-service-label="Select a service to load slots." data-empty-label="No slots available for the current filters."></div>
                <div class="slot-summary">
                    <span class="eyebrow">Selected slot</span>
                    <strong id="selected-slot-label"><?= $selectedSlotStart !== '' ? ms_h(ms_format_datetime((string) $selectedSlotStart)) : 'None selected' ?></strong>
                    <p class="muted">If you pick a time manually, the system will validate the slot before saving.</p>
                </div>
            </aside>
        </div>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_notifications_panel(array $user, array $notifications): string
{
    ob_start();
    ?>
    <section class="panel" id="notifications">
        <div class="panel-heading">
            <span class="eyebrow">Notifications</span>
            <h2>Notifications</h2>
            <p>Notifications are stored locally until external APIs are connected.</p>
        </div>
        <div class="notification-list">
            <?php if ($notifications === []): ?>
                <div class="empty-state">
                    <strong>No notifications yet.</strong>
                    <span>Bookings, approvals, and reminders will populate this feed.</span>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $notification): ?>
                    <article class="notification-card">
                        <div class="notification-card__meta">
                            <?= ms_notification_badge((string) $notification['status']) ?>
                            <span><?= ms_h(ms_channel_label((string) $notification['channel'])) ?></span>
                            <span><?= ms_h((string) $notification['type']) ?></span>
                        </div>
                        <strong><?= ms_h(ms_notification_message_preview((string) $notification['message'])) ?></strong>
                        <p>
                            <?= ms_h((string) $notification['service_name']) ?> -
                            <?= ms_h(ms_format_datetime((string) $notification['scheduled_for'])) ?> -
                            Recipient: <?= ms_h((string) $notification['recipient_name']) ?>
                        </p>
                        <?= ms_render_notification_details($notification) ?>
                        <?= ms_render_notification_actions($user, $notification) ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_management_panels(array $user, array $context): string
{
    if (!in_array($user['role'], ['staff', 'admin'], true)) {
        return '';
    }

    $currencyCode = ms_user_currency_code($user);
    $services = $context['services'] ?? [];
    $staffMembers = $context['staff'] ?? [];
    $users = $context['users'] ?? [];
    $availability = $context['availability'] ?? [];
    $todayAppointments = $context['today_appointments'] ?? [];
    $editUser = $context['edit_user'] ?? null;
    $returnTo = ms_current_request_uri();
    $isAdmin = $user['role'] === 'admin';
    $section = ms_manage_section($user);
    $currentAdminId = (int) ($user['id'] ?? 0);

    ob_start();
    ?>
    <section class="admin-manage" id="manage">
        <?php if ($isAdmin): ?>
            <header class="admin-manage__header">
                <div>
                    <span class="eyebrow">Administration</span>
                    <h2>Clinic management</h2>
                    <p>Manage users, services, availability, and today's schedule from one place.</p>
                </div>
            </header>
            <nav class="admin-manage-tabs" aria-label="Admin sections">
                <a class="admin-manage-tabs__link<?= $section === 'users' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('users')) ?>">Users</a>
                <a class="admin-manage-tabs__link<?= $section === 'services' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('services')) ?>">Services</a>
                <a class="admin-manage-tabs__link<?= $section === 'availability' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('availability')) ?>">Availability</a>
                <a class="admin-manage-tabs__link<?= $section === 'schedule' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('schedule')) ?>">Today</a>
            </nav>
        <?php endif; ?>

        <div class="admin-manage__content">
            <?php if (!$isAdmin || $section === 'schedule'): ?>
                <article class="panel admin-panel">
                    <div class="panel-heading">
                        <span class="eyebrow"><?= $isAdmin ? 'Operations' : 'Staff tools' ?></span>
                        <h2>Today's schedule</h2>
                        <p>Review today's workload and pending approvals.</p>
                    </div>
                    <div class="schedule-list">
                        <?php if ($todayAppointments === []): ?>
                            <div class="empty-state">
                                <strong>No appointments for today.</strong>
                                <span>Bookings will appear here as clients schedule visits.</span>
                            </div>
                        <?php else: ?>
                            <?php foreach ($todayAppointments as $appointment): ?>
                                <article class="mini-card">
                                    <div class="mini-card__row">
                                        <strong><?= ms_h($appointment['service_name']) ?></strong>
                                        <?= ms_status_badge((string) $appointment['status']) ?>
                                    </div>
                                    <p><?= ms_h(ms_format_datetime((string) $appointment['appointment_start'])) ?></p>
                                    <span><?= ms_h($appointment['client_name']) ?> · <?= ms_h($appointment['staff_name']) ?></span>
                                </article>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($isAdmin && $section === 'users'): ?>
                <article class="panel admin-panel">
                    <div class="panel-heading">
                        <span class="eyebrow">Users</span>
                        <h2>User management</h2>
                        <p>Create, edit, or delete client, staff, and admin accounts.</p>
                    </div>

                    <?php if (is_array($editUser)): ?>
                        <form method="post" class="stack-form admin-form-card admin-form-card--edit">
                            <input type="hidden" name="action" value="update_user">
                            <input type="hidden" name="user_id" value="<?= (int) $editUser['id'] ?>">
                            <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                            <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                            <div class="admin-form-card__title-row">
                                <strong>Edit user</strong>
                                <a class="btn btn-secondary btn-small" href="<?= ms_h(ms_manage_url('users')) ?>">Cancel</a>
                            </div>
                            <div class="form-grid form-grid-2">
                                <label>
                                    <span>Name</span>
                                    <input type="text" name="name" value="<?= ms_h((string) $editUser['name']) ?>" required>
                                </label>
                                <label>
                                    <span>Email</span>
                                    <input type="email" name="email" value="<?= ms_h((string) $editUser['email']) ?>" required>
                                </label>
                            </div>
                            <div class="form-grid form-grid-2">
                                <label>
                                    <span>Phone</span>
                                    <input type="text" name="phone" value="<?= ms_h((string) ($editUser['phone'] ?? '')) ?>" placeholder="Optional">
                                </label>
                                <label>
                                    <span>Role</span>
                                    <select name="role"<?= (int) $editUser['id'] === $currentAdminId ? ' disabled' : '' ?>>
                                        <option value="client" <?= $editUser['role'] === 'client' ? 'selected' : '' ?>>Client</option>
                                        <option value="staff" <?= $editUser['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
                                        <option value="admin" <?= $editUser['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                                    </select>
                                    <?php if ((int) $editUser['id'] === $currentAdminId): ?>
                                        <input type="hidden" name="role" value="admin">
                                    <?php endif; ?>
                                </label>
                            </div>
                            <label>
                                <span>New password</span>
                                <input type="password" name="password" autocomplete="new-password" placeholder="Leave blank to keep current password">
                            </label>
                            <button class="btn btn-primary" type="submit">Save changes</button>
                        </form>
                    <?php else: ?>
                        <form method="post" class="stack-form admin-form-card">
                            <input type="hidden" name="action" value="create_user">
                            <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                            <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                            <strong class="admin-form-card__title">Create user</strong>
                            <div class="form-grid form-grid-2">
                                <label>
                                    <span>Name</span>
                                    <input type="text" name="name" placeholder="Full name" required>
                                </label>
                                <label>
                                    <span>Email</span>
                                    <input type="email" name="email" placeholder="user@example.com" required>
                                </label>
                            </div>
                            <label>
                                <span>Role</span>
                                <select name="role">
                                    <option value="client">Client</option>
                                    <option value="staff">Staff</option>
                                    <option value="admin">Admin</option>
                                </select>
                            </label>
                            <button class="btn btn-primary" type="submit">Create user</button>
                        </form>
                    <?php endif; ?>

                    <div class="table-wrap admin-table-wrap">
                        <table class="data-table admin-table">
                            <thead>
                            <tr>
                                <th>User</th>
                                <th>Role</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Actions</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($users as $row): ?>
                                <?php $rowId = (int) $row['id']; ?>
                                <tr<?= is_array($editUser) && (int) $editUser['id'] === $rowId ? ' class="is-editing"' : '' ?>>
                                    <td data-label="User"><?= ms_h($row['name']) ?></td>
                                    <td data-label="Role"><?= ms_role_badge((string) $row['role']) ?></td>
                                    <td data-label="Email"><?= ms_h($row['email']) ?></td>
                                    <td data-label="Phone"><?= trim((string) ($row['phone'] ?? '')) !== '' ? ms_h((string) $row['phone']) : '—' ?></td>
                                    <td data-label="Actions">
                                        <div class="admin-user-actions">
                                            <a class="btn btn-secondary btn-small" href="<?= ms_h(ms_manage_url('users') . '&edit_user=' . $rowId) ?>">Edit</a>
                                            <?php if ($rowId !== $currentAdminId): ?>
                                                <form method="post" class="inline-form" onsubmit="return confirm('Delete <?= ms_h($row['name']) ?>? This cannot be undone.');">
                                                    <input type="hidden" name="action" value="delete_user">
                                                    <input type="hidden" name="user_id" value="<?= $rowId ?>">
                                                    <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                                                    <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                                                    <button class="btn btn-danger btn-small" type="submit">Delete</button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($isAdmin && $section === 'services'): ?>
                <article class="panel admin-panel">
                    <div class="panel-heading">
                        <span class="eyebrow">Services</span>
                        <h2>Service catalog</h2>
                        <p>Add or disable appointment services shown during booking.</p>
                    </div>
                    <form method="post" class="stack-form admin-form-card">
                        <input type="hidden" name="action" value="add_service">
                        <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                        <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                        <div class="form-grid form-grid-3">
                            <label>
                                <span>Service name</span>
                                <input type="text" name="name" placeholder="Service name" required>
                            </label>
                            <label>
                                <span>Duration (minutes)</span>
                                <input type="number" name="duration_minutes" min="15" max="240" step="15" value="30" required>
                            </label>
                            <label>
                                <span>Price (cents)</span>
                                <input type="number" name="price_cents" min="0" step="100" value="3500" required>
                            </label>
                        </div>
                        <label>
                            <span>Description</span>
                            <textarea name="description" rows="3" placeholder="Short service description" required></textarea>
                        </label>
                        <button class="btn btn-primary" type="submit">Add service</button>
                    </form>

                    <div class="admin-service-grid">
                        <?php foreach ($services as $service): ?>
                            <article class="mini-card admin-service-card">
                                <div class="mini-card__row">
                                    <strong><?= ms_h($service['name']) ?></strong>
                                    <?= (int) $service['active'] === 1 ? ms_badge('Active', 'badge-success') : ms_badge('Inactive', 'badge-danger') ?>
                                </div>
                                <p><?= ms_h($service['description']) ?></p>
                                <span><?= (int) $service['duration_minutes'] ?> min · <?= ms_h(ms_service_price_label($service, $currencyCode)) ?></span>
                                <form method="post" class="inline-form">
                                    <input type="hidden" name="action" value="toggle_service">
                                    <input type="hidden" name="service_id" value="<?= (int) $service['id'] ?>">
                                    <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                                    <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                                    <input type="hidden" name="active" value="<?= (int) ($service['active'] ? 0 : 1) ?>">
                                    <button class="btn btn-secondary btn-small" type="submit"><?= (int) $service['active'] === 1 ? 'Disable' : 'Enable' ?></button>
                                </form>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </article>
            <?php endif; ?>

            <?php if ($isAdmin && $section === 'availability'): ?>
                <article class="panel admin-panel">
                    <div class="panel-heading">
                        <span class="eyebrow">Availability</span>
                        <h2>Staff availability</h2>
                        <p>Define weekly windows used by the live slot picker.</p>
                    </div>
                    <form method="post" class="stack-form admin-form-card">
                        <input type="hidden" name="action" value="save_availability">
                        <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                        <input type="hidden" name="return_to" value="<?= ms_h($returnTo) ?>">
                        <div class="form-grid form-grid-4">
                            <label>
                                <span>Staff</span>
                                <select name="staff_id" required>
                                    <?php foreach ($staffMembers as $staff): ?>
                                        <option value="<?= (int) $staff['id'] ?>"><?= ms_h($staff['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                <span>Weekday</span>
                                <select name="weekday" required>
                                    <option value="1">Monday</option>
                                    <option value="2">Tuesday</option>
                                    <option value="3">Wednesday</option>
                                    <option value="4">Thursday</option>
                                    <option value="5">Friday</option>
                                    <option value="6">Saturday</option>
                                    <option value="0">Sunday</option>
                                </select>
                            </label>
                            <label>
                                <span>Start</span>
                                <input type="time" name="start_time" value="09:00" required>
                            </label>
                            <label>
                                <span>End</span>
                                <input type="time" name="end_time" value="17:00" required>
                            </label>
                        </div>
                        <button class="btn btn-primary" type="submit">Save availability</button>
                    </form>

                    <div class="table-wrap admin-table-wrap">
                        <table class="data-table admin-table">
                            <thead>
                            <tr>
                                <th>Staff</th>
                                <th>Day</th>
                                <th>Window</th>
                                <th>State</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($availability as $row): ?>
                                <tr>
                                    <td data-label="Staff"><?= ms_h($row['staff_name']) ?></td>
                                    <td data-label="Day"><?= ms_h(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'][(int) $row['weekday']]) ?></td>
                                    <td data-label="Window"><?= ms_h($row['start_time']) ?> – <?= ms_h($row['end_time']) ?></td>
                                    <td data-label="State"><?= (int) $row['active'] === 1 ? ms_badge('Active', 'badge-success') : ms_badge('Inactive', 'badge-danger') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </article>
            <?php endif; ?>
        </div>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_client_service_gradient(int $index): string
{
    $themes = [
        'linear-gradient(135deg, #111111 0%, #2a1a10 100%)',
        'linear-gradient(135deg, #f97316 0%, #fb923c 100%)',
        'linear-gradient(135deg, #7c2d12 0%, #f59e0b 100%)',
        'linear-gradient(135deg, #1f1f1f 0%, #f97316 100%)',
    ];

    return $themes[$index % count($themes)];
}

function ms_render_client_month_calendar(DateTimeImmutable $reference, ?DateTimeImmutable $highlight = null): string
{
    $start = $reference->modify('first day of this month')->setTime(0, 0, 0);
    $daysInMonth = (int) $start->format('t');
    $leadingDays = (int) $start->format('w');
    $todayKey = ms_now()->format('Y-m-d');
    $highlightKey = $highlight !== null ? $highlight->format('Y-m-d') : null;
    $monthLabel = $start->format('F');
    $yearLabel = $start->format('Y');
    $weekdayLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    ob_start();
    ?>
    <section class="client-rail-card client-calendar-card" aria-label="Calendar">
        <div class="client-rail-card__header">
            <div>
                <span class="eyebrow">Calendar</span>
                <h3><?= ms_h($monthLabel) ?></h3>
            </div>
            <span class="client-year-pill"><?= ms_h($yearLabel) ?></span>
        </div>
        <div class="client-calendar-grid">
            <?php foreach ($weekdayLabels as $label): ?>
                <span class="client-calendar-grid__head"><?= ms_h($label) ?></span>
            <?php endforeach; ?>

            <?php for ($i = 0; $i < $leadingDays; $i++): ?>
                <span class="client-calendar-grid__cell is-empty"></span>
            <?php endfor; ?>

            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                <?php
                $current = $start->setDate((int) $start->format('Y'), (int) $start->format('m'), $day);
                $key = $current->format('Y-m-d');
                $classes = ['client-calendar-grid__cell'];
                if ($key === $todayKey) {
                    $classes[] = 'is-today';
                }
                if ($highlightKey !== null && $key === $highlightKey) {
                    $classes[] = 'is-highlight';
                }
                ?>
                <span class="<?= ms_h(implode(' ', $classes)) ?>"><?= (int) $day ?></span>
            <?php endfor; ?>
        </div>
        <p class="client-calendar-note">
            Today is <?= ms_h(ms_now()->format('D, M j')) ?>.
        </p>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_client_service_cards(array $services, ?string $currencyCode = null): string
{
    if ($services === []) {
        return '<div class="empty-state"><strong>No services yet.</strong><span>Add services in admin to show them here.</span></div>';
    }

    ob_start();
    ?>
    <div class="client-service-grid">
        <?php foreach ($services as $index => $service): ?>
            <?php
            $searchText = strtolower(
                implode(' ', [
                    (string) $service['name'],
                    (string) $service['description'],
                    ms_service_price_label($service, $currencyCode),
                    (string) $service['duration_minutes'],
                ])
            );
            ?>
            <article
                class="client-service-card"
                data-client-search-item
                data-search-text="<?= ms_h($searchText) ?>"
                style="background: <?= ms_h(ms_client_service_gradient((int) $index)) ?>"
            >
                <div class="client-service-card__meta">
                    <span><?= ms_h(ms_service_price_label($service, $currencyCode)) ?></span>
                    <small><?= (int) $service['duration_minutes'] ?> min</small>
                </div>
                <strong><?= ms_h($service['name']) ?></strong>
                <p><?= ms_h($service['description']) ?></p>
                <a class="client-service-card__button" href="<?= ms_h(ms_dashboard_url('book', ['service_id' => (int) $service['id']])) ?>">
                    Book now
                </a>
            </article>
        <?php endforeach; ?>
    </div>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_client_package_rows(array $services, ?string $currencyCode = null): string
{
    if ($services === []) {
        return '<div class="empty-state"><strong>No services available.</strong><span>Once services are added, they will appear here.</span></div>';
    }

    ob_start();
    ?>
    <div class="client-package-list">
        <?php foreach ($services as $index => $service): ?>
            <?php
            $accent = ms_client_service_gradient((int) $index);
            $searchText = strtolower(
                implode(' ', [
                    (string) $service['name'],
                    (string) $service['description'],
                    ms_service_price_label($service, $currencyCode),
                    (string) $service['duration_minutes'],
                ])
            );
            ?>
            <button
                type="button"
                class="client-package-row"
                data-client-search-item
                data-search-text="<?= ms_h($searchText) ?>"
                data-select-service="<?= (int) $service['id'] ?>"
                style="--package-accent: <?= ms_h($accent) ?>"
            >
                <span class="client-package-row__dot" aria-hidden="true"></span>
                <span class="client-package-row__body">
                    <strong><?= ms_h($service['name']) ?></strong>
                    <span><?= ms_h(ms_service_price_label($service, $currencyCode)) ?> - <?= (int) $service['duration_minutes'] ?> min</span>
                </span>
                <span class="client-package-row__cta">Book</span>
            </button>
        <?php endforeach; ?>
    </div>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_client_appointments_list(array $user, array $appointments): string
{
    $currencyCode = ms_user_currency_code($user);

    ob_start();
    ?>
    <div class="client-appointments-list">
        <?php if ($appointments === []): ?>
            <div class="empty-state">
                <strong>No appointments yet.</strong>
                <span>Start by booking your first appointment.</span>
            </div>
        <?php else: ?>
            <?php foreach ($appointments as $appointment): ?>
                <?php
                $searchText = strtolower(
                    implode(' ', [
                        (string) $appointment['service_name'],
                        (string) $appointment['staff_name'],
                        (string) $appointment['status'],
                        (string) $appointment['payment_status'],
                        ms_format_datetime((string) $appointment['appointment_start']),
                    ])
                );
                ?>
                <article class="client-appointment-row" data-client-search-item data-search-text="<?= ms_h($searchText) ?>">
                    <div class="client-appointment-row__main">
                        <span class="client-avatar" aria-hidden="true"><?= ms_h(strtoupper(substr((string) $appointment['service_name'], 0, 1))) ?></span>
                        <div>
                            <strong><?= ms_h($appointment['service_name']) ?></strong>
                            <span><?= ms_h($appointment['staff_name']) ?></span>
                        </div>
                    </div>
                    <div class="client-appointment-row__meta">
                        <strong><?= ms_h(ms_format_datetime((string) $appointment['appointment_start'])) ?></strong>
                        <span><?= (int) $appointment['duration_minutes'] ?> min - <?= ms_h(ms_money((int) $appointment['price_cents'], $currencyCode)) ?></span>
                    </div>
                    <div class="client-appointment-row__status">
                        <?= ms_status_badge((string) $appointment['status']) ?>
                        <?= ms_payment_badge((string) $appointment['payment_status']) ?>
                    </div>
                    <div class="client-appointment-row__actions">
                        <?= ms_render_appointment_actions($user, $appointment) ?>
                    </div>
                </article>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_client_notifications_card(array $user, array $notifications, int $limit = 4): string
{
    $items = $limit > 0 ? array_slice($notifications, 0, $limit) : $notifications;

    ob_start();
    ?>
    <section class="client-rail-card client-notifications-card" id="notifications">
        <div class="client-rail-card__header">
            <div>
                <span class="eyebrow">Notifications</span>
                <h3>Recent activity</h3>
            </div>
            <span class="client-year-pill"><?= (int) count($notifications) ?></span>
        </div>
        <div class="client-feed-list">
            <?php if ($items === []): ?>
                <div class="empty-state">
                    <strong>No notifications yet.</strong>
                    <span>New bookings and reminders will appear here.</span>
                </div>
            <?php else: ?>
                <?php foreach ($items as $notification): ?>
                    <?php
                    $searchText = strtolower(
                        implode(' ', [
                            (string) $notification['message'],
                            (string) $notification['service_name'],
                            (string) $notification['channel'],
                            (string) $notification['type'],
                            (string) $notification['recipient_name'],
                        ])
                    );
                    ?>
                    <article class="client-feed-item" data-client-search-item data-search-text="<?= ms_h($searchText) ?>">
                        <div class="client-feed-item__meta">
                            <?= ms_notification_badge((string) $notification['status']) ?>
                            <span><?= ms_h(ms_channel_label((string) $notification['channel'])) ?></span>
                        </div>
                        <strong><?= ms_h(ms_notification_message_preview((string) $notification['message'])) ?></strong>
                        <span>
                            <?= ms_h((string) $notification['service_name']) ?> -
                            <?= ms_h(ms_format_datetime((string) $notification['scheduled_for'])) ?>
                        </span>
                        <?= ms_render_notification_details($notification) ?>
                        <?= ms_render_notification_actions($user, $notification) ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_profile_view(array $user): string
{
    $name = (string) ($user['name'] ?? 'Client');
    $email = (string) ($user['email'] ?? '');
    $phone = (string) ($user['phone'] ?? '');
    $birthdate = (string) ($user['birthdate'] ?? '');
    $countrySource = ms_user_country_source($user);
    $countryCode = ms_user_country_code($user);
    $currencyCode = ms_user_currency_code($user);
    $countrySelection = $countrySource === 'auto' ? 'auto' : ms_normalize_country_code((string) ($user['country_code'] ?? ''));
    $role = ucfirst((string) ($user['role'] ?? 'client'));
    $provider = ucfirst((string) ($user['provider'] ?? 'local'));

    ob_start();
    ?>
    <section class="panel" id="profile">
        <div class="panel-heading">
            <span class="eyebrow">Profile</span>
            <h2>Edit account</h2>
            <p>Update your MediSched details, profile photo, and password in one place.</p>
        </div>
        <div class="profile-editor">
            <div class="mini-grid profile-summary-grid">
                <article class="mini-card">
                    <div class="mini-card__row">
                        <strong>Profile</strong>
                        <?= ms_render_user_avatar($user, 'profile-avatar-preview') ?>
                    </div>
                    <p><?= ms_h($name) ?></p>
                    <span><?= ms_h($role) ?></span>
                </article>
                <article class="mini-card">
                    <strong>Email</strong>
                    <p><?= ms_h($email !== '' ? $email : 'No email on file') ?></p>
                    <span>Used for sign-in and updates.</span>
                </article>
                <article class="mini-card">
                    <strong>Phone</strong>
                    <p><?= ms_h($phone !== '' ? $phone : 'No phone on file') ?></p>
                    <span>Used for SMS reminders.</span>
                </article>
                <article class="mini-card">
                    <strong>Birthdate</strong>
                    <p><?= ms_h(ms_format_birthdate($birthdate)) ?></p>
                    <span>Used for account verification and identity details.</span>
                </article>
                <article class="mini-card">
                    <strong>Country / currency</strong>
                    <p><?= ms_h(ms_country_label($countryCode) . ' - ' . ucfirst(ms_currency_label($currencyCode))) ?></p>
                    <span>Prices display in your local currency.</span>
                </article>
                <article class="mini-card">
                    <strong>Session</strong>
                    <p><?= ms_h('Sign-in method: ' . $provider) ?></p>
                    <form method="post" class="inline-form">
                        <input type="hidden" name="action" value="logout">
                        <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                        <button class="btn btn-secondary btn-small btn-block" type="submit">Logout</button>
                    </form>
                </article>
            </div>

            <form method="post" enctype="multipart/form-data" class="panel profile-form-card">
                <div class="panel-heading">
                    <span class="eyebrow">Edit profile</span>
                    <h2>Update details</h2>
                    <p>Change your contact details, password, or profile photo whenever you need to.</p>
                </div>
                <input type="hidden" name="action" value="update_profile">
                <?= ms_form_meta_fields() ?>
                <div class="form-grid form-grid-2">
                    <label>
                        <span>Full name</span>
                        <input type="text" name="name" value="<?= ms_h($name) ?>" autocomplete="name" required>
                    </label>
                    <label>
                        <span>Email address</span>
                        <input type="email" name="email" value="<?= ms_h($email) ?>" autocomplete="email" required>
                    </label>
                    <label class="profile-field--wide">
                        <span>Phone number</span>
                        <input type="text" name="phone" value="<?= ms_h($phone) ?>" autocomplete="tel" placeholder="Enter your phone number">
                    </label>
                    <label>
                        <span>Birthdate</span>
                        <input type="date" name="birthdate" value="<?= ms_h($birthdate) ?>" max="<?= ms_h(date('Y-m-d')) ?>" autocomplete="bday">
                        <small class="muted">Leave this blank only if you want to keep your current birthdate.</small>
                    </label>
                    <label class="profile-field--wide">
                        <span>Country / nationality</span>
                        <select name="country_code" required>
                            <option value="auto" <?= $countrySelection === 'auto' ? 'selected' : '' ?>>Auto-detect from phone</option>
                            <option value="US" <?= $countrySelection === 'US' ? 'selected' : '' ?>>United States</option>
                            <option value="PH" <?= $countrySelection === 'PH' ? 'selected' : '' ?>>Philippines</option>
                        </select>
                        <small class="muted">Auto-detect is recommended for Filipino phone numbers.</small>
                    </label>
                </div>
                <label class="profile-upload-field">
                    <span>Profile picture</span>
                    <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif">
                    <small>PNG, JPG, WebP, or GIF up to 2 MB.</small>
                </label>
                <div class="form-grid form-grid-2">
                    <label>
                        <span>New password</span>
                        <input type="password" name="password" autocomplete="new-password" placeholder="Leave blank to keep your current password">
                    </label>
                    <label>
                        <span>Confirm new password</span>
                        <input type="password" name="password_confirmation" autocomplete="new-password" placeholder="Repeat the new password">
                    </label>
                </div>
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit">Save changes</button>
                    <a class="btn btn-secondary" href="<?= ms_h(ms_dashboard_url('overview')) ?>">Back to dashboard</a>
                </div>
            </form>
        </div>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_calendar_event_card(array $user, array $appointment): string
{
    $currencyCode = ms_user_currency_code($user);
    $start = ms_parse_datetime((string) $appointment['appointment_start']);
    $end = ms_parse_datetime((string) $appointment['appointment_end']);
    $role = (string) ($user['role'] ?? 'client');
    $counterpartyLabel = $role === 'client' ? 'Staff' : 'Client';
    $counterparty = $role === 'client'
        ? (string) ($appointment['staff_name'] ?? '')
        : (string) ($appointment['client_name'] ?? '');
    $calendarStatus = (string) ($appointment['calendar_status'] ?? 'queued');
    $timeRange = $start->format('g:i A') . ' - ' . $end->format('g:i A');

    ob_start();
    ?>
    <article class="calendar-event-card">
        <div class="calendar-event-card__meta">
            <div class="calendar-event-card__time">
                <strong><?= ms_h($timeRange) ?></strong>
                <span><?= ms_h(ms_format_datetime((string) $appointment['appointment_start'])) ?></span>
            </div>
            <div class="badge-stack">
                <?= ms_status_badge((string) $appointment['status']) ?>
                <?= ms_payment_badge((string) $appointment['payment_status']) ?>
                <?= ms_calendar_badge($calendarStatus) ?>
            </div>
        </div>
        <div class="calendar-event-card__body">
            <strong><?= ms_h((string) $appointment['service_name']) ?></strong>
            <span><?= ms_h($counterpartyLabel . ': ' . $counterparty) ?></span>
            <p><?= ms_h((int) $appointment['duration_minutes'] . ' min - ' . ms_money((int) $appointment['price_cents'], $currencyCode)) ?></p>
        </div>
        <div class="calendar-event-card__actions">
            <?= ms_render_appointment_actions($user, $appointment) ?>
        </div>
    </article>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_calendar_month_grid(array $appointments, DateTimeImmutable $reference, DateTimeImmutable $selectedDay, string $view): string
{
    $appointmentsByDay = ms_group_appointments_by_day($appointments);
    $todayKey = ms_now()->format('Y-m-d');
    $selectedKey = $selectedDay->format('Y-m-d');
    $monthKey = $reference->format('Y-m');
    $monthLabel = $reference->format('F Y');
    $weekdayLabels = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    $daysInMonth = (int) $reference->format('t');
    $leadingDays = (int) $reference->format('w');
    $previousMonth = $reference->modify('-1 month')->format('Y-m');
    $nextMonth = $reference->modify('+1 month')->format('Y-m');

    ob_start();
    ?>
    <section class="panel calendar-month-panel" id="calendar-month">
        <div class="calendar-toolbar">
            <div class="calendar-toolbar__title">
                <span class="eyebrow">Month view</span>
                <h2><?= ms_h($monthLabel) ?></h2>
                <p>Click a day to inspect the schedule for that date.</p>
            </div>
            <div class="calendar-toolbar__actions">
                <a class="btn btn-secondary btn-small" href="<?= ms_h(ms_dashboard_url($view, ['month' => $previousMonth, 'day' => $previousMonth . '-01'], 'calendar-month')) ?>">Previous</a>
                <a class="btn btn-secondary btn-small" href="<?= ms_h(ms_dashboard_url($view, ['month' => $nextMonth, 'day' => $nextMonth . '-01'], 'calendar-month')) ?>">Next</a>
            </div>
        </div>

        <div class="calendar-grid">
            <?php foreach ($weekdayLabels as $label): ?>
                <span class="calendar-grid__head"><?= ms_h($label) ?></span>
            <?php endforeach; ?>

            <?php for ($i = 0; $i < $leadingDays; $i++): ?>
                <span class="calendar-grid__day is-empty" aria-hidden="true"></span>
            <?php endfor; ?>

            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                <?php
                $current = $reference->setDate((int) $reference->format('Y'), (int) $reference->format('m'), $day)->setTime(0, 0, 0);
                $dayKey = $current->format('Y-m-d');
                $count = isset($appointmentsByDay[$dayKey]) ? count($appointmentsByDay[$dayKey]) : 0;
                $classes = ['calendar-grid__day'];
                if ($dayKey === $todayKey) {
                    $classes[] = 'is-today';
                }
                if ($dayKey === $selectedKey) {
                    $classes[] = 'is-selected';
                }
                if ($count > 0) {
                    $classes[] = 'has-events';
                }
                $ariaLabel = $current->format('l, F j, Y');
                $ariaLabel .= $count > 0 ? ', ' . $count . ' appointment' . ($count > 1 ? 's' : '') : ', no appointments';
                ?>
                <a
                    class="<?= ms_h(implode(' ', $classes)) ?>"
                    href="<?= ms_h(ms_dashboard_url($view, ['month' => $monthKey, 'day' => $dayKey], 'calendar-month')) ?>"
                    aria-label="<?= ms_h($ariaLabel) ?>"
                >
                    <span class="calendar-grid__day-number"><?= (int) $day ?></span>
                    <span class="calendar-grid__day-meta">
                        <?= $count > 0 ? ms_h((string) $count . ' appt' . ($count > 1 ? 's' : '')) : 'Open' ?>
                    </span>
                </a>
            <?php endfor; ?>
        </div>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_calendar_dashboard(array $user, array $appointments, array $summary, array $context, string $view): string
{
    $reference = $context['calendar_reference'] ?? ms_dashboard_calendar_reference();
    $selectedDay = $context['calendar_selected_day'] ?? ms_dashboard_calendar_selected_day($reference, $appointments);
    $selectedKey = $selectedDay->format('Y-m-d');
    $appointmentsByDay = ms_group_appointments_by_day($appointments);
    $selectedAppointments = $appointmentsByDay[$selectedKey] ?? [];
    $selectedAppointments = array_values($selectedAppointments);
    usort($selectedAppointments, static function (array $a, array $b): int {
        return [$a['appointment_start'], $a['id']] <=> [$b['appointment_start'], $b['id']];
    });

    $now = ms_datetime_string(ms_now());
    $upcomingAppointments = array_values(array_filter($appointments, static function (array $appointment) use ($now): bool {
        return (string) ($appointment['appointment_start'] ?? '') >= $now;
    }));
    usort($upcomingAppointments, static function (array $a, array $b): int {
        return [$a['appointment_start'], $a['id']] <=> [$b['appointment_start'], $b['id']];
    });
    $upcomingAppointments = array_slice($upcomingAppointments, 0, 5);

    $selectedCount = (int) count($selectedAppointments);
    $nextAppointment = $summary['next_appointment'] ?? null;
    $nextLabel = $nextAppointment
        ? ms_format_datetime((string) $nextAppointment['appointment_start'])
        : 'No upcoming appointment';

    ob_start();
    ?>
    <section class="hero-panel hero-panel--compact calendar-hero" id="calendar">
        <div class="hero-kicker">Calendar</div>
        <h1>See every appointment on the calendar.</h1>
        <p class="hero-copy">
            Pick a day to review the schedule, status, and actions. The calendar stays in sync with the appointments you can access.
        </p>
        <div class="hero-stats">
            <?= ms_render_stat_card('Total', (string) ($summary['total'] ?? 0), 'Appointments in your scope', 'accent', 'total') ?>
            <?= ms_render_stat_card('Today', (string) ($summary['today'] ?? 0), 'Appointments scheduled for today', 'success', 'today') ?>
            <?= ms_render_stat_card('Pending', (string) ($summary['pending'] ?? 0), 'Waiting for action', 'sun', 'pending') ?>
            <?= ms_render_stat_card('Selected day', (string) $selectedCount, $selectedDay->format('l, M j, Y'), 'neutral', 'selected_day') ?>
            <?= ms_render_stat_card('Next up', $nextAppointment ? 'Soon' : 'Idle', $nextLabel, 'success', 'next') ?>
        </div>
    </section>

    <section class="calendar-layout">
        <div class="calendar-layout__main">
            <?= ms_render_calendar_month_grid($appointments, $reference, $selectedDay, $view) ?>
        </div>

        <aside class="calendar-sidebar">
            <section class="panel calendar-agenda-panel">
                <div class="panel-heading">
                    <span class="eyebrow">Selected day</span>
                    <h2><?= ms_h($selectedDay->format('l, M j, Y')) ?></h2>
                    <p><?= $selectedCount ?> appointment<?= $selectedCount === 1 ? '' : 's' ?> scheduled.</p>
                </div>
                <div class="calendar-event-list">
                    <?php if ($selectedAppointments === []): ?>
                        <div class="empty-state">
                            <strong>No appointments on this day.</strong>
                            <span>Choose another date or create a new booking.</span>
                        </div>
                    <?php else: ?>
                        <?php foreach ($selectedAppointments as $appointment): ?>
                            <?= ms_render_calendar_event_card($user, $appointment) ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <section class="panel calendar-upcoming-panel">
                <div class="panel-heading">
                    <span class="eyebrow">Upcoming</span>
                    <h2>Next schedules</h2>
                    <p>Future appointments in chronological order.</p>
                </div>
                <div class="calendar-event-list">
                    <?php if ($upcomingAppointments === []): ?>
                        <div class="empty-state">
                            <strong>No upcoming appointments.</strong>
                            <span>Bookings you make will appear here.</span>
                        </div>
                    <?php else: ?>
                        <?php foreach ($upcomingAppointments as $appointment): ?>
                            <?= ms_render_calendar_event_card($user, $appointment) ?>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </aside>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_client_dashboard(array $user, array $context, array $flashes): void
{
    $summary = $context['summary'] ?? [];
    $appointments = $context['appointments'] ?? [];
    $services = $context['services'] ?? [];
    $staffMembers = $context['staff'] ?? [];
    $notifications = $context['notifications'] ?? [];
    $editAppointment = $context['edit_appointment'] ?? null;
    $dashboardView = (string) ($context['dashboard_view'] ?? ms_dashboard_current_view($user));
    $selectedServiceId = isset($context['selected_service_id']) && (int) $context['selected_service_id'] > 0
        ? (int) $context['selected_service_id']
        : null;
    $nextAppointment = $summary['next_appointment'] ?? null;
    $upcomingLabel = $nextAppointment
        ? ms_format_datetime((string) $nextAppointment['appointment_start'])
        : 'No upcoming appointment';
    $pageTitle = ms_dashboard_view_label($dashboardView, $user);
    $currencyCode = ms_user_currency_code($user);

    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | <?= ms_h($pageTitle) ?></title>
    <link rel="stylesheet" href="styles.css">
    <script defer src="app.js"></script>
</head>
<body class="app-body client-app-body client-view-<?= ms_h($dashboardView) ?>" data-currency-code="<?= ms_h($currencyCode) ?>">
<div class="client-dashboard-shell">
    <aside class="client-sidebar">
        <a class="client-brand" href="<?= ms_h(ms_dashboard_url('overview')) ?>">
            <span class="brand-mark">M</span>
            <span class="client-brand__text">
                <strong><?= ms_h(MS_APP_NAME) ?></strong>
                <small>Client portal</small>
            </span>
        </a>

        <nav class="client-menu" aria-label="Primary menu">
            <span class="client-menu__label">Primary Menu</span>
            <a class="client-menu__link<?= $dashboardView === 'overview' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('overview')) ?>"><span class="client-menu__icon"></span>Dashboard</a>
            <a class="client-menu__link<?= $dashboardView === 'services' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('services')) ?>"><span class="client-menu__icon"></span>Services</a>
            <a class="client-menu__link<?= $dashboardView === 'book' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('book')) ?>"><span class="client-menu__icon"></span>Book</a>
            <a class="client-menu__link<?= $dashboardView === 'appointments' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('appointments')) ?>"><span class="client-menu__icon"></span>Appointments</a>
            <a class="client-menu__link<?= $dashboardView === 'calendar' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('calendar')) ?>"><span class="client-menu__icon"></span>Calendar</a>
            <a class="client-menu__link<?= $dashboardView === 'notifications' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('notifications')) ?>"><span class="client-menu__icon"></span>Notifications</a>
        </nav>

        <nav class="client-menu" aria-label="Profile menu">
            <span class="client-menu__label">Profile</span>
            <a class="client-menu__link<?= $dashboardView === 'profile' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('profile')) ?>"><span class="client-menu__icon"></span>Profile settings</a>
            <a class="client-menu__link" href="<?= ms_h(ms_dashboard_url('book')) ?>"><span class="client-menu__icon"></span>Quick booking</a>
        </nav>

        <section class="client-profile-card">
            <?= ms_render_user_avatar($user, 'client-profile-card__avatar') ?>
            <strong><?= ms_h($user['name']) ?></strong>
            <span><?= ms_h(ucfirst((string) $user['role'])) ?></span>
            <form method="post">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                <button class="btn btn-secondary btn-small btn-block" type="submit">Logout</button>
            </form>
        </section>
    </aside>

    <main class="client-workspace">
        <header class="client-topbar">
            <div class="client-topbar__title">
                <span class="client-topbar__eyebrow">Client portal</span>
                <strong><?= ms_h($pageTitle) ?></strong>
            </div>
            <div class="client-topbar__actions">
                <span class="client-pill">
                    <?= ms_render_user_avatar($user, 'client-pill__avatar') ?>
                    <?= ms_role_badge((string) $user['role']) ?>
                    <span><?= ms_h($user['name']) ?></span>
                </span>
            </div>
        </header>

        <?= ms_render_flash_messages($flashes) ?>

        <?php if ($dashboardView === 'overview'): ?>
            <section class="client-hero" id="overview">
                <div class="client-hero__content">
                    <span class="eyebrow">Welcome back</span>
                    <h1>Hi <?= ms_h($user['name']) ?>, your schedule is ready.</h1>
                    <p>Book, reschedule, and keep track of reminders in one clean place.</p>
                    <div class="client-hero__actions">
                        <a class="btn btn-primary" href="<?= ms_h(ms_dashboard_url('book')) ?>">Book now</a>
                        <a class="btn btn-secondary" href="<?= ms_h(ms_dashboard_url('appointments')) ?>">My appointments</a>
                    </div>
                    <div class="client-hero__metrics">
                        <div class="client-metric">
                            <span>Appointments</span>
                            <strong><?= (int) ($summary['total'] ?? 0) ?></strong>
                        </div>
                        <div class="client-metric">
                            <span>Today</span>
                            <strong><?= (int) ($summary['today'] ?? 0) ?></strong>
                        </div>
                        <div class="client-metric">
                            <span>Pending</span>
                            <strong><?= (int) ($summary['pending'] ?? 0) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="client-hero__figure" aria-hidden="true">
                    <div class="client-hero__orb"></div>
                    <?= ms_render_user_avatar($user, 'client-hero__avatar') ?>
                    <div class="client-hero__floating">
                        <span>Next appointment</span>
                        <strong><?= $nextAppointment ? ms_h((string) $nextAppointment['service_name']) : 'None scheduled' ?></strong>
                        <small><?= ms_h($upcomingLabel) ?></small>
                    </div>
                </div>
            </section>
        <?php elseif ($dashboardView === 'services'): ?>
            <section class="client-section" id="services">
                <div class="client-section__heading">
                    <div>
                        <span class="eyebrow">Categories</span>
                        <h2>Services</h2>
                    </div>
                    <a class="client-section__link" href="<?= ms_h(ms_dashboard_url('book')) ?>">Go to booking</a>
                </div>
            <?= ms_render_client_service_cards($services, $currencyCode) ?>
            </section>
        <?php elseif ($dashboardView === 'book'): ?>
            <?= ms_render_booking_form($user, $services, $staffMembers, $editAppointment, $selectedServiceId) ?>
        <?php elseif ($dashboardView === 'appointments'): ?>
            <section class="panel" id="appointments">
                <div class="panel-heading">
                    <span class="eyebrow">My appointments</span>
                    <h2>Appointment list</h2>
                    <p>Manage the bookings you already made.</p>
                </div>
                <?= ms_render_client_appointments_list($user, $appointments) ?>
            </section>
        <?php elseif ($dashboardView === 'calendar'): ?>
            <?= ms_render_calendar_dashboard($user, $context['calendar_appointments'] ?? $appointments, $summary, $context, $dashboardView) ?>
        <?php elseif ($dashboardView === 'notifications'): ?>
            <?= ms_render_client_notifications_card($user, $notifications, 0) ?>
        <?php elseif ($dashboardView === 'profile'): ?>
            <?= ms_render_profile_view($user) ?>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_render_admin_integrations_panel(): string
{
    ob_start();
    ?>
    <section class="panel admin-panel admin-panel--integrations">
        <div class="panel-heading">
            <span class="eyebrow">Integrations</span>
            <h2>System integrations</h2>
            <p>OAuth, calendar sync, notifications, and payments status.</p>
        </div>
        <div class="integration-grid">
            <article class="integration-card">
                <?= ms_badge('OAuth ready', 'badge-success') ?>
                <strong>Authentication</strong>
                <p>Google and Facebook sign-in are wired through OAuth configuration.</p>
            </article>
            <article class="integration-card">
                <?= ms_badge('Synced', 'badge-success') ?>
                <strong>Calendar</strong>
                <p>Calendar references are ready for an API bridge.</p>
            </article>
            <article class="integration-card">
                <?= ms_badge('Queued', 'badge-warning') ?>
                <strong>Notifications</strong>
                <p>Confirmation and reminder notifications are queued locally.</p>
            </article>
            <article class="integration-card">
                <?= ms_badge('Sandbox', 'badge-warning') ?>
                <strong>Payments</strong>
                <p>Stripe and PayPal hooks are ready for later wiring.</p>
            </article>
        </div>
    </section>
    <?php
    return trim((string) ob_get_clean());
}

function ms_render_admin_dashboard(array $user, array $context, array $flashes): void
{
    $summary = $context['summary'] ?? [];
    $appointments = $context['appointments'] ?? [];
    $services = $context['services'] ?? [];
    $staffMembers = $context['staff'] ?? [];
    $notifications = $context['notifications'] ?? [];
    $editAppointment = $context['edit_appointment'] ?? null;
    $dashboardView = (string) ($context['dashboard_view'] ?? ms_dashboard_current_view($user));
    $manageSection = ms_manage_section($user);
    $selectedServiceId = isset($context['selected_service_id']) && (int) $context['selected_service_id'] > 0
        ? (int) $context['selected_service_id']
        : null;

    $nextAppointment = $summary['next_appointment'] ?? null;
    $nextLabel = $nextAppointment
        ? ms_format_datetime((string) $nextAppointment['appointment_start']) . ' - ' . $nextAppointment['service_name']
        : 'No upcoming appointment';
    $pageTitle = ms_dashboard_view_label($dashboardView, $user);
    $currencyCode = ms_user_currency_code($user);

    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | <?= ms_h($pageTitle) ?></title>
    <link rel="stylesheet" href="styles.css">
    <script defer src="app.js"></script>
</head>
<body class="app-body admin-app-body admin-view-<?= ms_h($dashboardView) ?>" data-currency-code="<?= ms_h($currencyCode) ?>">
<div class="admin-dashboard-shell">
    <aside class="admin-sidebar">
        <a class="admin-brand" href="<?= ms_h(ms_dashboard_url('overview')) ?>">
            <span class="brand-mark">M</span>
            <span class="admin-brand__text">
                <strong><?= ms_h(MS_APP_NAME) ?></strong>
                <small>Admin portal</small>
            </span>
        </a>

        <nav class="admin-menu" aria-label="Main menu">
            <span class="admin-menu__label">Dashboard</span>
            <a class="admin-menu__link<?= $dashboardView === 'overview' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('overview')) ?>"><span class="admin-menu__icon"></span>Overview</a>
            <a class="admin-menu__link<?= $dashboardView === 'appointments' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('appointments')) ?>"><span class="admin-menu__icon"></span>Appointments</a>
            <a class="admin-menu__link<?= $dashboardView === 'calendar' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('calendar')) ?>"><span class="admin-menu__icon"></span>Calendar</a>
            <a class="admin-menu__link<?= $dashboardView === 'notifications' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('notifications')) ?>"><span class="admin-menu__icon"></span>Notifications</a>
        </nav>

        <nav class="admin-menu" aria-label="Administration menu">
            <span class="admin-menu__label">Administration</span>
            <a class="admin-menu__link<?= $dashboardView === 'manage' && $manageSection === 'users' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('users')) ?>"><span class="admin-menu__icon"></span>Users</a>
            <a class="admin-menu__link<?= $dashboardView === 'manage' && $manageSection === 'services' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('services')) ?>"><span class="admin-menu__icon"></span>Services</a>
            <a class="admin-menu__link<?= $dashboardView === 'manage' && $manageSection === 'availability' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('availability')) ?>"><span class="admin-menu__icon"></span>Availability</a>
            <a class="admin-menu__link<?= $dashboardView === 'manage' && $manageSection === 'schedule' ? ' is-active' : '' ?>" href="<?= ms_h(ms_manage_url('schedule')) ?>"><span class="admin-menu__icon"></span>Today</a>
        </nav>

        <nav class="admin-menu" aria-label="Account menu">
            <span class="admin-menu__label">Account</span>
            <a class="admin-menu__link<?= $dashboardView === 'profile' ? ' is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('profile')) ?>"><span class="admin-menu__icon"></span>Profile</a>
        </nav>

        <section class="admin-profile-card">
            <?= ms_render_user_avatar($user, 'admin-profile-card__avatar') ?>
            <strong><?= ms_h($user['name']) ?></strong>
            <?= ms_role_badge((string) $user['role']) ?>
            <form method="post">
                <input type="hidden" name="action" value="logout">
                <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
                <button class="btn btn-secondary btn-small btn-block" type="submit">Logout</button>
            </form>
        </section>
    </aside>

    <main class="admin-workspace">
        <header class="admin-topbar">
            <div class="admin-topbar__title">
                <span class="admin-topbar__eyebrow">Administrator</span>
                <strong><?= ms_h($pageTitle) ?></strong>
            </div>
        </header>

        <?= ms_render_flash_messages($flashes) ?>

        <?php if ($dashboardView === 'overview'): ?>
            <section class="hero-panel hero-panel--compact admin-hero" id="overview">
                <div class="hero-kicker">Admin overview</div>
                <h1><?= ms_h($user['name']) ?>, clinic operations at a glance.</h1>
                <p class="hero-copy">Track appointments, revenue, pending approvals, and system activity from one dashboard.</p>
                <div class="hero-stats">
                    <?= ms_render_stat_card('Total', (string) ($summary['total'] ?? 0), 'All appointments', 'accent', 'total') ?>
                    <?= ms_render_stat_card('Today', (string) ($summary['today'] ?? 0), 'Scheduled today', 'success', 'today') ?>
                    <?= ms_render_stat_card('Pending', (string) ($summary['pending'] ?? 0), 'Needs action', 'sun', 'pending') ?>
                    <?= ms_render_stat_card('Revenue', ms_money((int) ($summary['revenue_cents'] ?? 0), $currencyCode), 'Captured payments', 'accent', 'revenue') ?>
                    <?= ms_render_stat_card('Notifications', (string) ($summary['queued_notifications'] ?? 0), 'Queued messages', 'neutral', 'notifications') ?>
                    <?= ms_render_stat_card('Next up', $nextAppointment ? 'Soon' : 'Idle', $nextLabel, 'success', 'next') ?>
                </div>
            </section>
            <div class="admin-quick-links">
                <a class="admin-quick-card" href="<?= ms_h(ms_manage_url('users')) ?>"><strong>Users</strong><span>Manage accounts and roles</span></a>
                <a class="admin-quick-card" href="<?= ms_h(ms_manage_url('services')) ?>"><strong>Services</strong><span>Update booking catalog</span></a>
                <a class="admin-quick-card" href="<?= ms_h(ms_manage_url('availability')) ?>"><strong>Availability</strong><span>Staff weekly hours</span></a>
                <a class="admin-quick-card" href="<?= ms_h(ms_manage_url('schedule')) ?>"><strong>Today</strong><span>View today's schedule</span></a>
            </div>
            <?= ms_render_admin_integrations_panel() ?>
        <?php elseif ($dashboardView === 'appointments'): ?>
            <section class="panel admin-panel" id="appointments">
                <div class="panel-heading">
                    <span class="eyebrow">Appointments</span>
                    <h2>All appointments</h2>
                    <p>Approve, cancel, complete, reschedule, or message clients.</p>
                </div>
                <?= ms_render_appointments_table($user, $appointments) ?>
            </section>
        <?php elseif ($dashboardView === 'calendar'): ?>
            <?= ms_render_calendar_dashboard($user, $context['calendar_appointments'] ?? $appointments, $summary, $context, $dashboardView) ?>
        <?php elseif ($dashboardView === 'notifications'): ?>
            <?= ms_render_notifications_panel($user, $notifications) ?>
        <?php elseif ($dashboardView === 'profile'): ?>
            <?= ms_render_profile_view($user) ?>
        <?php elseif ($dashboardView === 'manage'): ?>
            <?= ms_render_management_panels($user, $context) ?>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_render_dashboard(array $user, array $context, array $flashes): void
{
    if (($user['role'] ?? '') === 'client') {
        ms_render_client_dashboard($user, $context, $flashes);
        return;
    }

    if (($user['role'] ?? '') === 'admin') {
        ms_render_admin_dashboard($user, $context, $flashes);
        return;
    }

    $summary = $context['summary'] ?? [];
    $appointments = $context['appointments'] ?? [];
    $services = $context['services'] ?? [];
    $staffMembers = $context['staff'] ?? [];
    $notifications = $context['notifications'] ?? [];
    $editAppointment = $context['edit_appointment'] ?? null;
    $todayAppointments = $context['today_appointments'] ?? [];
    $dashboardView = (string) ($context['dashboard_view'] ?? ms_dashboard_current_view($user));
    $selectedServiceId = isset($context['selected_service_id']) && (int) $context['selected_service_id'] > 0
        ? (int) $context['selected_service_id']
        : null;

    $nextAppointment = $summary['next_appointment'] ?? null;
    $nextLabel = $nextAppointment
        ? ms_format_datetime((string) $nextAppointment['appointment_start']) . ' - ' . $nextAppointment['service_name']
        : 'No upcoming appointment';
    $pageTitle = ms_dashboard_view_label($dashboardView, $user);

    ob_start();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= ms_h(MS_APP_NAME) ?> | <?= ms_h($pageTitle) ?></title>
    <link rel="stylesheet" href="styles.css">
    <script defer src="app.js"></script>
</head>
<body class="app-body staff-app-body staff-view-<?= ms_h($dashboardView) ?>" data-currency-code="<?= ms_h(ms_user_currency_code($user)) ?>">
<div class="backdrop backdrop-a"></div>
<div class="backdrop backdrop-b"></div>
<header class="topbar">
    <div class="brand-block">
        <a href="<?= ms_h(ms_dashboard_url('overview')) ?>" class="brand">
            <span class="brand-mark">M</span>
            <span><?= ms_h(MS_APP_NAME) ?></span>
        </a>
        <span class="brand-copy">Online appointment booking and management</span>
    </div>
    <nav class="topnav">
        <a class="<?= $dashboardView === 'overview' ? 'is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('overview')) ?>">Overview</a>
        <a class="<?= $dashboardView === 'book' ? 'is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('book')) ?>">Book</a>
        <a class="<?= $dashboardView === 'appointments' ? 'is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('appointments')) ?>">Appointments</a>
        <a class="<?= $dashboardView === 'calendar' ? 'is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('calendar')) ?>">Calendar</a>
        <a class="<?= $dashboardView === 'notifications' ? 'is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('notifications')) ?>">Notifications</a>
        <a class="<?= $dashboardView === 'profile' ? 'is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('profile')) ?>">Profile</a>
        <a class="<?= $dashboardView === 'manage' ? 'is-active' : '' ?>" href="<?= ms_h(ms_dashboard_url('manage')) ?>">Manage</a>
    </nav>
    <div class="user-pill">
        <?= ms_render_user_avatar($user, 'user-pill__avatar') ?>
        <?= ms_role_badge((string) $user['role']) ?>
        <span><?= ms_h($user['name']) ?></span>
        <form method="post" class="inline-form">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf" value="<?= ms_h(ms_csrf_token()) ?>">
            <button class="btn btn-secondary btn-small" type="submit">Logout</button>
        </form>
    </div>
</header>

<main class="app-shell">
    <?= ms_render_flash_messages($flashes) ?>

    <?php if ($dashboardView === 'overview'): ?>
        <section class="hero-panel hero-panel--compact" id="overview">
            <div class="hero-kicker">Welcome back</div>
            <h1><?= ms_h($user['name']) ?>, your schedule is live and ready.</h1>
            <p class="hero-copy">
                Role: <?= ms_h(ucfirst($user['role'])) ?>.
                The dashboard tracks confirmations, reminders, approvals, and payment status in one place.
            </p>
            <div class="hero-stats">
                <?= ms_render_stat_card('Total', (string) ($summary['total'] ?? 0), 'Appointments in your scope', 'accent', 'total') ?>
                <?= ms_render_stat_card('Today', (string) ($summary['today'] ?? 0), 'Appointments scheduled for today', 'success', 'today') ?>
                <?= ms_render_stat_card('Pending', (string) ($summary['pending'] ?? 0), 'Requires review or action', 'sun', 'pending') ?>
                <?= ms_render_stat_card('Revenue', ms_money((int) ($summary['revenue_cents'] ?? 0), ms_user_currency_code($user)), 'Captured payments', 'accent', 'revenue') ?>
                <?= ms_render_stat_card('Notifications', (string) ($summary['queued_notifications'] ?? 0), 'Queued or due for dispatch', 'neutral', 'notifications') ?>
                <?= ms_render_stat_card('Next up', $nextAppointment ? 'Soon' : 'Idle', $nextLabel, 'success', 'next') ?>
            </div>
        </section>
    <?php elseif ($dashboardView === 'book'): ?>
        <?= ms_render_booking_form($user, $services, $staffMembers, $editAppointment, $selectedServiceId) ?>
    <?php elseif ($dashboardView === 'appointments'): ?>
        <section class="panel" id="appointments">
            <div class="panel-heading">
                <span class="eyebrow">Appointments</span>
                <h2>Appointment list</h2>
                <p>Approve, cancel, complete, reschedule, or message clients.</p>
            </div>
            <?= ms_render_appointments_table($user, $appointments) ?>
        </section>
    <?php elseif ($dashboardView === 'calendar'): ?>
        <?= ms_render_calendar_dashboard($user, $context['calendar_appointments'] ?? $appointments, $summary, $context, $dashboardView) ?>
    <?php elseif ($dashboardView === 'notifications'): ?>
        <?= ms_render_notifications_panel($user, $notifications) ?>
    <?php elseif ($dashboardView === 'profile'): ?>
        <?= ms_render_profile_view($user) ?>
    <?php elseif ($dashboardView === 'manage'): ?>
        <?= ms_render_management_panels($user, $context) ?>
    <?php endif; ?>
</main>
</body>
</html>
    <?php
    echo trim((string) ob_get_clean());
}

function ms_render_page(?array $user, array $context = []): void
{
    $flashes = $context['flashes'] ?? [];

    if ($user === null) {
        ms_render_landing($flashes);
        return;
    }

    ms_render_dashboard($user, $context, $flashes);
}
