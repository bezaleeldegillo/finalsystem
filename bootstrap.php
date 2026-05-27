<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Singapore');

const MS_APP_NAME = 'MediSched';
const MS_TIMEZONE = 'Asia/Singapore';
const MS_DATA_DIR = __DIR__ . '/data';
const MS_AVATAR_DIR = MS_DATA_DIR . '/avatars';
const MS_SESSION_DIR = MS_DATA_DIR . '/sessions';
const MS_SLOT_STEP_MINUTES = 15;
const MS_SEEDED_ADMIN_PASSWORD_HASH = '$2y$10$UHmraRISN8.HiCioqqWaA.L28zu.sWYxYg4NBsgqDQa6xZR2zScg.';

function ms_load_env_file(?string $path = null): void
{
    static $loaded = false;
    if ($loaded) {
        return;
    }

    $loaded = true;
    $path ??= __DIR__ . '/.env';
    if (!is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }

        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        if ($key === '') {
            continue;
        }

        $value = trim($value);
        if (
            (str_starts_with($value, '"') && str_ends_with($value, '"'))
            || (str_starts_with($value, "'") && str_ends_with($value, "'"))
        ) {
            $value = substr($value, 1, -1);
        }

        if (getenv($key) !== false) {
            continue;
        }

        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
    }
}

ms_load_env_file();

if (!is_dir(MS_DATA_DIR)) {
    mkdir(MS_DATA_DIR, 0775, true);
}

if (!is_dir(MS_AVATAR_DIR)) {
    mkdir(MS_AVATAR_DIR, 0775, true);
}

if (!is_dir(MS_SESSION_DIR)) {
    mkdir(MS_SESSION_DIR, 0775, true);
}

session_save_path(MS_SESSION_DIR);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function ms_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $databaseName = ms_db_name();

    try {
        $pdo = ms_mysql_pdo($databaseName);
    } catch (PDOException $exception) {
        if ((int) ($exception->errorInfo[1] ?? 0) !== 1049) {
            throw $exception;
        }

        $serverPdo = ms_mysql_pdo(null);
        $serverPdo->exec(
            'CREATE DATABASE IF NOT EXISTS ' . ms_mysql_quote_identifier($databaseName) .
            ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci'
        );

        $pdo = ms_mysql_pdo($databaseName);
    }

    ms_bootstrap_schema($pdo);
    ms_seed_initial_data($pdo);

    return $pdo;
}

function ms_env_string(string $key, string $default): string
{
    $value = getenv($key);
    if ($value === false && isset($_ENV[$key])) {
        $value = $_ENV[$key];
    }

    if ($value === false) {
        return $default;
    }

    $value = trim((string) $value);
    return $value === '' ? $default : $value;
}

function ms_env_int(string $key, int $default): int
{
    $value = getenv($key);
    if ($value === false) {
        return $default;
    }

    $value = trim((string) $value);
    return $value === '' ? $default : (int) $value;
}

function ms_db_name(): string
{
    $databaseName = ms_env_string('MS_DB_NAME', 'medisched');
    if (!preg_match('/^[A-Za-z0-9_]+$/', $databaseName)) {
        throw new RuntimeException('MS_DB_NAME may only contain letters, numbers, and underscores.');
    }

    return $databaseName;
}

function ms_mysql_quote_identifier(string $identifier): string
{
    return '`' . str_replace('`', '``', $identifier) . '`';
}

function ms_pdo_options(): array
{
    return [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ];
}

function ms_mysql_dsn(?string $database = null): string
{
    $host = ms_env_string('MS_DB_HOST', '127.0.0.1');
    $port = ms_env_int('MS_DB_PORT', 3306);
    $charset = ms_env_string('MS_DB_CHARSET', 'utf8mb4');

    $dsn = sprintf('mysql:host=%s;port=%d;charset=%s', $host, $port, $charset);
    if ($database !== null && $database !== '') {
        $dsn .= ';dbname=' . $database;
    }

    return $dsn;
}

function ms_mysql_pdo(?string $database = null): PDO
{
    return new PDO(
        ms_mysql_dsn($database),
        ms_env_string('MS_DB_USER', 'root'),
        ms_env_string('MS_DB_PASS', ''),
        ms_pdo_options()
    );
}

function ms_request_scheme(): string
{
    $forwardedProto = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    if ($forwardedProto === 'https') {
        return 'https';
    }

    $https = strtolower(trim((string) ($_SERVER['HTTPS'] ?? '')));
    return ($https !== '' && $https !== 'off') ? 'https' : 'http';
}

function ms_app_base_url(): string
{
    $configured = rtrim(ms_env_string('MS_APP_URL', ''), '/');
    if ($configured !== '') {
        return $configured;
    }

    $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/portal.php'));
    $basePath = rtrim(str_replace('\\', '/', dirname($scriptName)), '/');
    if ($basePath === '' || $basePath === '.') {
        $basePath = '';
    }

    return ms_request_scheme() . '://' . $host . $basePath;
}

function ms_app_url(string $path = ''): string
{
    $path = ltrim($path, '/');
    $baseUrl = rtrim(ms_app_base_url(), '/');
    return $path === '' ? $baseUrl . '/' : $baseUrl . '/' . $path;
}

function ms_internal_redirect_target(?string $target): string
{
    $target = trim((string) $target);
    if ($target === '') {
        return 'portal.php';
    }

    if (preg_match('~^https?://~i', $target)) {
        return 'portal.php';
    }

    if (str_contains($target, "\n") || str_contains($target, "\r")) {
        return 'portal.php';
    }

    if (in_array($target, ['login.php', 'register.php'], true)) {
        return 'portal.php';
    }

    return $target;
}

function ms_redirect(string $target): never
{
    header('Location: ' . ms_internal_redirect_target($target));
    exit;
}

function ms_bootstrap_schema(PDO $pdo): void
{
    $statements = [
        <<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(191) NOT NULL,
    email VARCHAR(191) NOT NULL,
    phone VARCHAR(50) NOT NULL DEFAULT '',
    birthdate DATE DEFAULT NULL,
    country_code VARCHAR(2) NOT NULL DEFAULT 'US',
    country_source VARCHAR(10) NOT NULL DEFAULT 'auto',
    role VARCHAR(20) NOT NULL,
    provider VARCHAR(50) NOT NULL DEFAULT 'local',
    provider_user_id VARCHAR(191) DEFAULT NULL,
    avatar_path VARCHAR(255) DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS services (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(191) NOT NULL,
    description TEXT NOT NULL,
    duration_minutes SMALLINT UNSIGNED NOT NULL,
    price_cents INT UNSIGNED NOT NULL DEFAULT 0,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_services_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS availability (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    staff_id INT UNSIGNED NOT NULL,
    weekday TINYINT UNSIGNED NOT NULL,
    start_time CHAR(5) NOT NULL,
    end_time CHAR(5) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_availability_staff_weekday (staff_id, weekday, active, start_time),
    CONSTRAINT fk_availability_staff FOREIGN KEY (staff_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS appointments (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    service_id INT UNSIGNED NOT NULL,
    staff_id INT UNSIGNED NOT NULL,
    appointment_start DATETIME NOT NULL,
    appointment_end DATETIME NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending',
    payment_status VARCHAR(20) NOT NULL DEFAULT 'unpaid',
    payment_provider VARCHAR(50) NOT NULL DEFAULT 'stripe',
    payment_reference VARCHAR(191) DEFAULT NULL,
    calendar_status VARCHAR(20) NOT NULL DEFAULT 'queued',
    calendar_reference VARCHAR(191) DEFAULT NULL,
    notes TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_appointments_staff_start (staff_id, appointment_start),
    KEY idx_appointments_user_start (user_id, appointment_start),
    CONSTRAINT fk_appointments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_appointments_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE,
    CONSTRAINT fk_appointments_staff FOREIGN KEY (staff_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    appointment_id INT UNSIGNED NOT NULL,
    recipient_user_id INT UNSIGNED NOT NULL,
    channel VARCHAR(20) NOT NULL,
    type VARCHAR(50) NOT NULL,
    message TEXT NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued',
    scheduled_for DATETIME NOT NULL,
    sent_at DATETIME DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_notifications_recipient_status (recipient_user_id, status, scheduled_for),
    CONSTRAINT fk_notifications_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_notifications_recipient FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS notification_hides (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    notification_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    hidden_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_notification_hides_notification_user (notification_id, user_id),
    KEY idx_notification_hides_user (user_id, hidden_at),
    CONSTRAINT fk_notification_hides_notification FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
    CONSTRAINT fk_notification_hides_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
        <<<'SQL'
CREATE TABLE IF NOT EXISTS password_reset_tokens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_password_reset_token_hash (token_hash),
    KEY idx_password_reset_user_expires (user_id, expires_at),
    CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
SQL,
    ];

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }

    ms_ensure_user_auth_columns($pdo);
    ms_ensure_appointment_columns($pdo);
}

function ms_ensure_user_auth_columns(PDO $pdo): void
{
    $columns = [];
    $stmt = $pdo->prepare(
        'SELECT column_name
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = :table_name'
    );
    $stmt->execute([':table_name' => 'users']);

    foreach ($stmt->fetchAll() as $row) {
        $columns[(string) $row['column_name']] = true;
    }

    if (!isset($columns['phone'])) {
        $pdo->exec("ALTER TABLE users ADD COLUMN phone VARCHAR(50) NOT NULL DEFAULT ''");
    }

    if (!isset($columns['birthdate'])) {
        $pdo->exec('ALTER TABLE users ADD COLUMN birthdate DATE DEFAULT NULL');
    }

    if (!isset($columns['country_code'])) {
        $pdo->exec("ALTER TABLE users ADD COLUMN country_code VARCHAR(2) NOT NULL DEFAULT 'US'");
    }

    if (!isset($columns['country_source'])) {
        $pdo->exec("ALTER TABLE users ADD COLUMN country_source VARCHAR(10) NOT NULL DEFAULT 'auto'");
    }

    if (!isset($columns['password_hash'])) {
        $pdo->exec("ALTER TABLE users ADD COLUMN password_hash VARCHAR(255) NOT NULL DEFAULT ''");
    }

    if (!isset($columns['avatar_path'])) {
        $pdo->exec('ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) DEFAULT NULL');
    }
}

function ms_ensure_appointment_columns(PDO $pdo): void
{
    $columns = [];
    $stmt = $pdo->prepare(
        'SELECT column_name
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = :table_name'
    );
    $stmt->execute([':table_name' => 'appointments']);

    foreach ($stmt->fetchAll() as $row) {
        $columns[(string) $row['column_name']] = true;
    }

    if (!isset($columns['calendar_status'])) {
        $pdo->exec("ALTER TABLE appointments ADD COLUMN calendar_status VARCHAR(20) NOT NULL DEFAULT 'queued'");
    }

    if (!isset($columns['calendar_reference'])) {
        $pdo->exec('ALTER TABLE appointments ADD COLUMN calendar_reference VARCHAR(191) DEFAULT NULL');
    }
}

function ms_cleanup_legacy_seed_data(PDO $pdo): void
{
    $pdo->exec(
        <<<'SQL'
DELETE FROM users
WHERE email LIKE '%@medisched.test'
SQL
    );
}

function ms_seed_initial_data(PDO $pdo): void
{
    ms_cleanup_legacy_seed_data($pdo);

    $admin = ms_upsert_user($pdo, 'System Admin', 'admin@medisched.local', 'admin', 'system');
    if (trim((string) ($admin['password_hash'] ?? '')) === '') {
        $stmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
        $stmt->execute([
            ':password_hash' => MS_SEEDED_ADMIN_PASSWORD_HASH,
            ':id' => (int) $admin['id'],
        ]);
    }
    $staffOne = ms_upsert_user($pdo, 'Front Desk', 'staff@medisched.local', 'staff', 'system');

    ms_upsert_service($pdo, 'General Consultation', 'Quick help for routine needs and first-time visits.', 30, 3500, 1);
    ms_upsert_service($pdo, 'Specialist Review', 'Longer session for follow-up questions and recommendations.', 45, 6000, 1);
    ms_upsert_service($pdo, 'Wellness Session', 'Extended appointment for guided service or care.', 60, 8000, 1);

    for ($weekday = 1; $weekday <= 5; $weekday++) {
        ms_upsert_availability($pdo, (int) $staffOne['id'], $weekday, '09:00', '17:00', 1);
    }
}

function ms_now(): DateTimeImmutable
{
    return new DateTimeImmutable('now', new DateTimeZone(MS_TIMEZONE));
}

function ms_date_string(DateTimeInterface $dateTime): string
{
    return $dateTime->format('Y-m-d');
}

function ms_datetime_string(DateTimeInterface $dateTime): string
{
    return $dateTime->format('Y-m-d H:i:s');
}

function ms_parse_datetime(string $value): DateTimeImmutable
{
    $dateTime = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $value, new DateTimeZone(MS_TIMEZONE));
    if ($dateTime instanceof DateTimeImmutable) {
        return $dateTime;
    }

    $dateTime = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $value, new DateTimeZone(MS_TIMEZONE));
    if ($dateTime instanceof DateTimeImmutable) {
        return $dateTime;
    }

    return new DateTimeImmutable($value, new DateTimeZone(MS_TIMEZONE));
}

function ms_format_datetime(?string $value): string
{
    if ($value === null || $value === '') {
        return 'n/a';
    }

    $dateTime = ms_parse_datetime($value);
    return $dateTime->format('D, M j, g:i A');
}

function ms_money(int $cents, ?string $currencyCode = null): string
{
    $currencyCode = $currencyCode !== null && $currencyCode !== ''
        ? strtoupper(trim($currencyCode))
        : 'USD';

    return ms_currency_symbol($currencyCode) . number_format($cents / 100, 2);
}

function ms_h(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

function ms_user_avatar_path(array $user): ?string
{
    $avatarPath = trim((string) ($user['avatar_path'] ?? ''));
    return $avatarPath !== '' ? str_replace('\\', '/', $avatarPath) : null;
}

function ms_user_avatar_url(array $user): ?string
{
    $avatarPath = ms_user_avatar_path($user);
    if ($avatarPath === null) {
        return null;
    }

    $absolutePath = __DIR__ . '/' . ltrim($avatarPath, '/');
    if (!is_file($absolutePath)) {
        return null;
    }

    return $avatarPath;
}

function ms_user_avatar_initial(array $user): string
{
    $seed = trim((string) ($user['name'] ?? ''));
    if ($seed === '') {
        $seed = trim((string) ($user['email'] ?? 'U'));
    }

    $initial = strtoupper(substr($seed, 0, 1));
    return $initial !== '' ? $initial : 'U';
}

function ms_country_code_from_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
    if ($digits === '') {
        return 'US';
    }

    if (str_starts_with($digits, '63') || str_starts_with($digits, '0063') || preg_match('/^09\d{9}$/', $digits) === 1) {
        return 'PH';
    }

    return 'US';
}

function ms_normalize_country_code(?string $countryCode): string
{
    $countryCode = strtoupper(trim((string) $countryCode));
    return preg_match('/^[A-Z]{2}$/', $countryCode) === 1 ? $countryCode : 'US';
}

function ms_normalize_country_source(?string $countrySource): string
{
    $countrySource = strtolower(trim((string) $countrySource));
    return $countrySource === 'manual' ? 'manual' : 'auto';
}

function ms_resolve_country_choice(string $countryCode, string $phone): array
{
    $countrySelection = strtolower(trim($countryCode));
    $countrySource = $countrySelection === '' || $countrySelection === 'auto' ? 'auto' : 'manual';
    $resolvedCountryCode = $countrySource === 'auto'
        ? ms_country_code_from_phone($phone)
        : ms_normalize_country_code($countryCode);

    return [
        'country_code' => $resolvedCountryCode,
        'country_source' => $countrySource,
    ];
}

function ms_normalize_birthdate(?string $birthdate): ?string
{
    $birthdate = trim((string) $birthdate);
    if ($birthdate === '') {
        return null;
    }

    $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d', $birthdate, new DateTimeZone(MS_TIMEZONE));
    $errors = DateTimeImmutable::getLastErrors();
    if ($dateTime === false || ($errors !== false && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0))) {
        throw new RuntimeException('Please enter a valid birthdate.');
    }

    if ($dateTime->format('Y-m-d') !== $birthdate) {
        throw new RuntimeException('Please enter a valid birthdate.');
    }

    if ($dateTime > ms_now()) {
        throw new RuntimeException('Birthdate cannot be in the future.');
    }

    return $dateTime->format('Y-m-d');
}

function ms_format_birthdate(?string $birthdate): string
{
    $birthdate = trim((string) $birthdate);
    if ($birthdate === '') {
        return 'Not set';
    }

    $dateTime = DateTimeImmutable::createFromFormat('!Y-m-d', $birthdate, new DateTimeZone(MS_TIMEZONE));
    if ($dateTime === false) {
        return $birthdate;
    }

    return $dateTime->format('M j, Y');
}

function ms_country_label(string $countryCode): string
{
    return match (ms_normalize_country_code($countryCode)) {
        'PH' => 'Philippines',
        'US' => 'United States',
        default => 'United States',
    };
}

function ms_currency_code_for_country(string $countryCode): string
{
    return match (ms_normalize_country_code($countryCode)) {
        'PH' => 'PHP',
        default => 'USD',
    };
}

function ms_currency_symbol(string $currencyCode): string
{
    return match (strtoupper(trim($currencyCode))) {
        'PHP' => '₱',
        default => '$',
    };
}

function ms_currency_label(string $currencyCode): string
{
    return match (strtoupper(trim($currencyCode))) {
        'PHP' => 'peso',
        'USD' => 'US dollar',
        default => strtoupper(trim($currencyCode)),
    };
}

function ms_user_country_source(array $user): string
{
    return ms_normalize_country_source((string) ($user['country_source'] ?? 'auto'));
}

function ms_user_country_code(array $user): string
{
    if (ms_user_country_source($user) === 'manual') {
        return ms_normalize_country_code((string) ($user['country_code'] ?? ''));
    }

    return ms_country_code_from_phone((string) ($user['phone'] ?? ''));
}

function ms_user_currency_code(array $user): string
{
    return ms_currency_code_for_country(ms_user_country_code($user));
}

function ms_render_user_avatar(array $user, string $class): string
{
    $avatarUrl = ms_user_avatar_url($user);
    $classes = trim($class . ($avatarUrl !== null ? ' has-avatar' : ''));

    if ($avatarUrl !== null) {
        return '<span class="' . ms_h($classes) . '" role="img" aria-label="' . ms_h((string) ($user['name'] ?? 'User') . ' profile photo') . '">' .
            '<img src="' . ms_h($avatarUrl) . '" alt="" aria-hidden="true" loading="lazy" decoding="async">' .
            '</span>';
    }

    return '<span class="' . ms_h($classes) . '" aria-hidden="true">' . ms_h(ms_user_avatar_initial($user)) . '</span>';
}

function ms_delete_avatar_file(?string $avatarPath): void
{
    $avatarPath = str_replace('\\', '/', trim((string) $avatarPath));
    if ($avatarPath === '' || !str_starts_with($avatarPath, 'data/avatars/')) {
        return;
    }

    $absolutePath = __DIR__ . '/' . ltrim($avatarPath, '/');
    if (is_file($absolutePath)) {
        @unlink($absolutePath);
    }
}

function ms_store_avatar_upload(array $file, int $userId): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($error === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Please choose an image to upload.');
    }

    if ($error !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Unable to upload the profile photo.');
    }

    $tmpName = (string) ($file['tmp_name'] ?? '');
    if ($tmpName === '' || !is_uploaded_file($tmpName)) {
        throw new RuntimeException('The uploaded file could not be verified.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        throw new RuntimeException('The uploaded photo is empty.');
    }

    if ($size > 2 * 1024 * 1024) {
        throw new RuntimeException('Profile photos must be 2 MB or smaller.');
    }

    $imageInfo = @getimagesize($tmpName);
    if ($imageInfo === false || !isset($imageInfo['mime'])) {
        throw new RuntimeException('Please upload a valid image file.');
    }

    $mimeType = (string) $imageInfo['mime'];
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($extensions[$mimeType])) {
        throw new RuntimeException('Please upload a JPG, PNG, WebP, or GIF image.');
    }

    $filename = sprintf('user-%d-%s.%s', $userId, bin2hex(random_bytes(8)), $extensions[$mimeType]);
    $relativePath = 'data/avatars/' . $filename;
    $absolutePath = __DIR__ . '/' . $relativePath;

    if (!move_uploaded_file($tmpName, $absolutePath)) {
        throw new RuntimeException('Unable to save the uploaded photo.');
    }

    return $relativePath;
}

function ms_update_user_profile(
    PDO $pdo,
    int $userId,
    string $name,
    string $email,
    string $phone,
    string $countryCode,
    ?string $passwordHash = null,
    ?string $avatarPath = null,
    ?string $birthdate = null
): array {
    $name = trim($name);
    $email = strtolower(trim($email));
    $phone = trim($phone);
    $countryChoice = ms_resolve_country_choice($countryCode, $phone);
    $resolvedCountryCode = $countryChoice['country_code'];
    $countrySource = $countryChoice['country_source'];
    $birthdate = trim((string) $birthdate);
    $normalizedBirthdate = $birthdate !== '' ? ms_normalize_birthdate($birthdate) : null;

    if ($name === '') {
        throw new RuntimeException('Name is required.');
    }

    if ($email === '') {
        throw new RuntimeException('Email is required.');
    }

    $current = ms_user_by_id($pdo, $userId);
    if (!$current) {
        throw new RuntimeException('Your account could not be found.');
    }

    $existing = ms_user_by_email($pdo, $email);
    if ($existing && (int) $existing['id'] !== $userId) {
        throw new RuntimeException('That email address is already in use.');
    }

    $sql = <<<SQL
UPDATE users
SET name = :name,
    email = :email,
    phone = :phone,
    birthdate = COALESCE(:birthdate, birthdate),
    country_code = :country_code,
    country_source = :country_source
SQL;
    $params = [
        ':name' => $name,
        ':email' => $email,
        ':phone' => $phone,
        ':birthdate' => $normalizedBirthdate,
        ':country_code' => $resolvedCountryCode,
        ':country_source' => $countrySource,
        ':id' => $userId,
    ];

    if ($passwordHash !== null && $passwordHash !== '') {
        $sql .= ', password_hash = :password_hash';
        $params[':password_hash'] = $passwordHash;
    }

    if ($avatarPath !== null) {
        $sql .= ', avatar_path = :avatar_path';
        $params[':avatar_path'] = $avatarPath;
    }

    $sql .= ' WHERE id = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return ms_user_by_id($pdo, $userId);
}

function ms_flash(string $type, string $message): void
{
    $_SESSION['ms_flash'] ??= [];
    $_SESSION['ms_flash'][] = ['type' => $type, 'message' => $message];
}

function ms_consume_flash(): array
{
    $flash = $_SESSION['ms_flash'] ?? [];
    unset($_SESSION['ms_flash']);
    return $flash;
}

function ms_csrf_token(): string
{
    if (!isset($_SESSION['ms_csrf']) || !is_string($_SESSION['ms_csrf']) || $_SESSION['ms_csrf'] === '') {
        $_SESSION['ms_csrf'] = bin2hex(random_bytes(16));
    }

    return $_SESSION['ms_csrf'];
}

function ms_require_csrf(): void
{
    $token = (string) ($_POST['csrf'] ?? '');
    if ($token === '' || !hash_equals(ms_csrf_token(), $token)) {
        throw new RuntimeException('Invalid security token.');
    }
}

function ms_login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['ms_user_id'] = (int) $user['id'];
}

function ms_logout_user(): void
{
    unset($_SESSION['ms_user_id']);
}

function ms_current_user(PDO $pdo): ?array
{
    $userId = (int) ($_SESSION['ms_user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    return ms_user_by_id($pdo, $userId);
}

function ms_require_login(PDO $pdo): array
{
    $user = ms_current_user($pdo);
    if (!$user) {
        throw new RuntimeException('Please sign in first.');
    }

    return $user;
}

function ms_user_by_id(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $userId]);
    $user = $stmt->fetch();

    return $user !== false ? $user : null;
}

function ms_user_by_email(PDO $pdo, string $email): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE email = :email LIMIT 1');
    $stmt->execute([':email' => strtolower(trim($email))]);
    $user = $stmt->fetch();

    return $user !== false ? $user : null;
}

function ms_user_by_provider(PDO $pdo, string $provider, string $providerUserId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE provider = :provider AND provider_user_id = :provider_user_id LIMIT 1');
    $stmt->execute([
        ':provider' => strtolower(trim($provider)),
        ':provider_user_id' => trim($providerUserId),
    ]);
    $user = $stmt->fetch();

    return $user !== false ? $user : null;
}

function ms_user_by_name(PDO $pdo, string $name): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM users WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $stmt->execute([':name' => trim($name)]);
    $user = $stmt->fetch();

    return $user !== false ? $user : null;
}

function ms_users(PDO $pdo): array
{
    $stmt = $pdo->query('SELECT * FROM users ORDER BY role DESC, name ASC');
    return $stmt->fetchAll();
}

function ms_upsert_user(
    PDO $pdo,
    string $name,
    string $email,
    string $role,
    string $provider = 'local',
    ?string $providerUserId = null,
    ?string $phone = null,
    ?string $passwordHash = null,
    ?string $avatarPath = null,
    ?string $countryCode = null,
    ?string $countrySource = null
): array
{
    $email = strtolower(trim($email));
    $name = trim($name);
    $phone = $phone !== null ? trim($phone) : null;
    $role = in_array($role, ['client', 'staff', 'admin'], true) ? $role : 'client';
    $countryCode = $countryCode !== null ? ms_normalize_country_code($countryCode) : null;
    $countrySource = $countrySource !== null ? ms_normalize_country_source($countrySource) : null;

    $existing = ms_user_by_email($pdo, $email);

    if ($existing) {
        $stmt = $pdo->prepare(
            'UPDATE users
             SET name = :name,
                 role = :role,
                 provider = :provider,
                 provider_user_id = COALESCE(:provider_user_id, provider_user_id),
                 phone = COALESCE(:phone, phone),
                 country_code = COALESCE(:country_code, country_code),
                 country_source = COALESCE(:country_source, country_source),
                 password_hash = COALESCE(:password_hash, password_hash),
                 avatar_path = COALESCE(:avatar_path, avatar_path)
             WHERE id = :id'
        );
        $stmt->execute([
            ':name' => $name,
            ':role' => $role,
            ':provider' => $provider,
            ':provider_user_id' => $providerUserId,
            ':phone' => $phone,
            ':country_code' => $countryCode,
            ':country_source' => $countrySource,
            ':password_hash' => $passwordHash,
            ':avatar_path' => $avatarPath,
            ':id' => $existing['id'],
        ]);

        return ms_user_by_id($pdo, (int) $existing['id']);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone, country_code, country_source, role, provider, provider_user_id, password_hash, avatar_path)
         VALUES (:name, :email, :phone, :country_code, :country_source, :role, :provider, :provider_user_id, :password_hash, :avatar_path)'
    );
    $stmt->execute([
        ':name' => $name,
        ':email' => $email,
        ':phone' => $phone ?? '',
        ':country_code' => $countryCode ?? ms_country_code_from_phone((string) ($phone ?? '')),
        ':country_source' => $countrySource ?? 'auto',
        ':role' => $role,
        ':provider' => $provider,
        ':provider_user_id' => $providerUserId,
        ':password_hash' => $passwordHash ?? '',
        ':avatar_path' => $avatarPath,
    ]);

    return ms_user_by_id($pdo, (int) $pdo->lastInsertId());
}

function ms_services(PDO $pdo, bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM services';
    if ($activeOnly) {
        $sql .= ' WHERE active = 1';
    }
    $sql .= ' ORDER BY active DESC, name ASC';

    return $pdo->query($sql)->fetchAll();
}

function ms_service_by_id(PDO $pdo, int $serviceId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM services WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $serviceId]);
    $service = $stmt->fetch();

    return $service !== false ? $service : null;
}

function ms_service_by_name(PDO $pdo, string $name): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM services WHERE name = :name LIMIT 1');
    $stmt->execute([':name' => $name]);
    $service = $stmt->fetch();

    return $service !== false ? $service : null;
}

function ms_upsert_service(PDO $pdo, string $name, string $description, int $durationMinutes, int $priceCents, int $active = 1): array
{
    $existing = ms_service_by_name($pdo, $name);
    $now = ms_datetime_string(ms_now());

    if ($existing) {
        $stmt = $pdo->prepare(
            'UPDATE services
             SET description = :description,
                 duration_minutes = :duration_minutes,
                 price_cents = :price_cents,
                 active = :active,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->execute([
            ':description' => $description,
            ':duration_minutes' => $durationMinutes,
            ':price_cents' => $priceCents,
            ':active' => $active,
            ':updated_at' => $now,
            ':id' => $existing['id'],
        ]);

        return ms_service_by_id($pdo, (int) $existing['id']);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO services (name, description, duration_minutes, price_cents, active, created_at, updated_at)
         VALUES (:name, :description, :duration_minutes, :price_cents, :active, :created_at, :updated_at)'
    );
    $stmt->execute([
        ':name' => $name,
        ':description' => $description,
        ':duration_minutes' => $durationMinutes,
        ':price_cents' => $priceCents,
        ':active' => $active,
        ':created_at' => $now,
        ':updated_at' => $now,
    ]);

    return ms_service_by_id($pdo, (int) $pdo->lastInsertId());
}

function ms_staff_members(PDO $pdo, bool $activeOnly = true): array
{
    $sql = "SELECT * FROM users WHERE role = 'staff'";
    if ($activeOnly) {
        $sql .= " AND email IS NOT NULL";
    }
    $sql .= ' ORDER BY name ASC';

    return $pdo->query($sql)->fetchAll();
}

function ms_upsert_availability(PDO $pdo, int $staffId, int $weekday, string $startTime, string $endTime, int $active = 1): int
{
    $startTime = substr($startTime, 0, 5);
    $endTime = substr($endTime, 0, 5);

    $stmt = $pdo->prepare(
        'SELECT id FROM availability
         WHERE staff_id = :staff_id AND weekday = :weekday AND start_time = :start_time AND end_time = :end_time
         LIMIT 1'
    );
    $stmt->execute([
        ':staff_id' => $staffId,
        ':weekday' => $weekday,
        ':start_time' => $startTime,
        ':end_time' => $endTime,
    ]);
    $existingId = $stmt->fetchColumn();

    if ($existingId) {
        $update = $pdo->prepare('UPDATE availability SET active = :active WHERE id = :id');
        $update->execute([
            ':active' => $active,
            ':id' => $existingId,
        ]);

        return (int) $existingId;
    }

    $insert = $pdo->prepare(
        'INSERT INTO availability (staff_id, weekday, start_time, end_time, active, created_at)
         VALUES (:staff_id, :weekday, :start_time, :end_time, :active, :created_at)'
    );
    $insert->execute([
        ':staff_id' => $staffId,
        ':weekday' => $weekday,
        ':start_time' => $startTime,
        ':end_time' => $endTime,
        ':active' => $active,
        ':created_at' => ms_datetime_string(ms_now()),
    ]);

    return (int) $pdo->lastInsertId();
}

function ms_availability_for_staff(PDO $pdo, int $staffId, int $weekday): array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM availability
         WHERE staff_id = :staff_id AND weekday = :weekday AND active = 1
         ORDER BY start_time ASC'
    );
    $stmt->execute([
        ':staff_id' => $staffId,
        ':weekday' => $weekday,
    ]);

    return $stmt->fetchAll();
}

function ms_is_slot_available(PDO $pdo, int $staffId, string $start, string $end, ?int $excludeAppointmentId = null): bool
{
    $sql = <<<'SQL'
SELECT COUNT(*) FROM appointments
WHERE staff_id = :staff_id
  AND status IN ('pending', 'approved', 'completed')
  AND appointment_start < :end
  AND appointment_end > :start
SQL;
    if ($excludeAppointmentId !== null) {
        $sql .= ' AND id != :exclude_id';
    }

    $stmt = $pdo->prepare($sql);
    $params = [
        ':staff_id' => $staffId,
        ':start' => $start,
        ':end' => $end,
    ];
    if ($excludeAppointmentId !== null) {
        $params[':exclude_id'] = $excludeAppointmentId;
    }

    $stmt->execute($params);

    return (int) $stmt->fetchColumn() === 0;
}

function ms_staff_available_for_window(PDO $pdo, int $staffId, DateTimeImmutable $start, DateTimeImmutable $end, ?int $excludeAppointmentId = null): bool
{
    $weekday = (int) $start->format('w');
    $windows = ms_availability_for_staff($pdo, $staffId, $weekday);
    if ($windows === []) {
        return false;
    }

    $matchesWindow = false;
    $startTime = $start->format('H:i');
    $endTime = $end->format('H:i');

    foreach ($windows as $window) {
        if ($startTime >= $window['start_time'] && $endTime <= $window['end_time']) {
            $matchesWindow = true;
            break;
        }
    }

    if (!$matchesWindow) {
        return false;
    }

    return ms_is_slot_available($pdo, $staffId, ms_datetime_string($start), ms_datetime_string($end), $excludeAppointmentId);
}

function ms_pick_staff_for_window(PDO $pdo, DateTimeImmutable $start, DateTimeImmutable $end, ?int $preferredStaffId = null, ?int $excludeAppointmentId = null): ?array
{
    if ($preferredStaffId !== null && $preferredStaffId > 0) {
        $staff = ms_user_by_id($pdo, $preferredStaffId);
        if ($staff && $staff['role'] === 'staff' && ms_staff_available_for_window($pdo, (int) $staff['id'], $start, $end, $excludeAppointmentId)) {
            return $staff;
        }
        return null;
    }

    foreach (ms_staff_members($pdo) as $staff) {
        if (ms_staff_available_for_window($pdo, (int) $staff['id'], $start, $end, $excludeAppointmentId)) {
            return $staff;
        }
    }

    return null;
}

function ms_generate_slots(PDO $pdo, int $serviceId, string $dateYmd, ?int $preferredStaffId = null): array
{
    $service = ms_service_by_id($pdo, $serviceId);
    if (!$service || (int) $service['active'] !== 1) {
        return [];
    }

    $requestedDate = new DateTimeImmutable($dateYmd . ' 00:00:00', new DateTimeZone(MS_TIMEZONE));
    $weekday = (int) $requestedDate->format('w');
    $now = ms_now();
    $serviceDuration = (int) $service['duration_minutes'];
    $slots = [];

    $staffList = [];
    if ($preferredStaffId !== null && $preferredStaffId > 0) {
        $staff = ms_user_by_id($pdo, $preferredStaffId);
        if ($staff && $staff['role'] === 'staff') {
            $staffList = [$staff];
        }
    } else {
        $staffList = ms_staff_members($pdo);
    }

    foreach ($staffList as $staff) {
        $availability = ms_availability_for_staff($pdo, (int) $staff['id'], $weekday);
        foreach ($availability as $window) {
            $cursor = DateTimeImmutable::createFromFormat(
                'Y-m-d H:i',
                $dateYmd . ' ' . $window['start_time'],
                new DateTimeZone(MS_TIMEZONE)
            );
            $windowEnd = DateTimeImmutable::createFromFormat(
                'Y-m-d H:i',
                $dateYmd . ' ' . $window['end_time'],
                new DateTimeZone(MS_TIMEZONE)
            );

            if (!$cursor instanceof DateTimeImmutable || !$windowEnd instanceof DateTimeImmutable) {
                continue;
            }

            while ($cursor->modify('+' . $serviceDuration . ' minutes') <= $windowEnd) {
                $slotEnd = $cursor->modify('+' . $serviceDuration . ' minutes');
                if ($cursor >= $now && ms_is_slot_available($pdo, (int) $staff['id'], ms_datetime_string($cursor), ms_datetime_string($slotEnd))) {
                    $slots[] = [
                        'staff_id' => (int) $staff['id'],
                        'staff_name' => $staff['name'],
                        'start' => ms_datetime_string($cursor),
                        'end' => ms_datetime_string($slotEnd),
                        'label' => $cursor->format('g:i A') . ' - ' . $slotEnd->format('g:i A') . ' · ' . $staff['name'],
                    ];
                }

                $cursor = $cursor->modify('+' . MS_SLOT_STEP_MINUTES . ' minutes');
            }
        }
    }

    usort($slots, static function (array $a, array $b): int {
        return [$a['start'], $a['staff_name']] <=> [$b['start'], $b['staff_name']];
    });

    return $slots;
}

function ms_appointment_by_id(PDO $pdo, int $appointmentId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT a.*, u.name AS client_name, u.email AS client_email, u.role AS client_role,
                s.name AS service_name, s.description AS service_description, s.duration_minutes, s.price_cents,
                staff.name AS staff_name, staff.email AS staff_email
         FROM appointments a
         JOIN users u ON u.id = a.user_id
         JOIN services s ON s.id = a.service_id
         JOIN users staff ON staff.id = a.staff_id
         WHERE a.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $appointmentId]);
    $appointment = $stmt->fetch();

    return $appointment !== false ? $appointment : null;
}

function ms_appointment_scope_sql(array $user): array
{
    if ($user['role'] === 'admin') {
        return ['1 = 1', []];
    }

    if ($user['role'] === 'staff') {
        return ['a.staff_id = :scope_user_id', [':scope_user_id' => (int) $user['id']]];
    }

    return ['a.user_id = :scope_user_id', [':scope_user_id' => (int) $user['id']]];
}

function ms_appointments(PDO $pdo, array $user, string $sort = 'desc'): array
{
    [$where, $params] = ms_appointment_scope_sql($user);

    $sql = <<<SQL
SELECT a.*, u.name AS client_name, u.email AS client_email,
       s.name AS service_name, s.duration_minutes, s.price_cents,
       staff.name AS staff_name
FROM appointments a
JOIN users u ON u.id = a.user_id
JOIN services s ON s.id = a.service_id
JOIN users staff ON staff.id = a.staff_id
WHERE {$where}
ORDER BY a.appointment_start {$sort}, a.id DESC
SQL;
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

function ms_notifications(PDO $pdo, array $user): array
{
    if ($user['role'] === 'admin') {
        $sql = <<<SQL
SELECT n.*, a.appointment_start, a.appointment_end, a.status AS appointment_status,
       u.name AS recipient_name, s.name AS service_name
FROM notifications n
JOIN appointments a ON a.id = n.appointment_id
JOIN users u ON u.id = n.recipient_user_id
JOIN services s ON s.id = a.service_id
LEFT JOIN notification_hides nh ON nh.notification_id = n.id AND nh.user_id = :viewer_user_id
WHERE nh.id IS NULL
ORDER BY n.scheduled_for DESC, n.id DESC
SQL;
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':viewer_user_id' => (int) $user['id']]);

        return $stmt->fetchAll();
    }

    $stmt = $pdo->prepare(
        'SELECT n.*, a.appointment_start, a.appointment_end, a.status AS appointment_status,
                u.name AS recipient_name, s.name AS service_name
         FROM notifications n
         JOIN appointments a ON a.id = n.appointment_id
         JOIN users u ON u.id = n.recipient_user_id
         JOIN services s ON s.id = a.service_id
         LEFT JOIN notification_hides nh ON nh.notification_id = n.id AND nh.user_id = :viewer_user_id
         WHERE (n.recipient_user_id = :recipient_user_id
            OR a.staff_id = :staff_user_id)
           AND nh.id IS NULL
         ORDER BY n.scheduled_for DESC, n.id DESC'
    );
    $stmt->execute([
        ':viewer_user_id' => (int) $user['id'],
        ':recipient_user_id' => (int) $user['id'],
        ':staff_user_id' => (int) $user['id'],
    ]);

    return $stmt->fetchAll();
}

function ms_summary(PDO $pdo, array $user): array
{
    [$where, $params] = ms_appointment_scope_sql($user);
    $today = ms_now();
    $todayStart = $today->setTime(0, 0, 0);
    $todayEnd = $todayStart->modify('+1 day');
    $todayStartStr = ms_datetime_string($todayStart);
    $todayEndStr = ms_datetime_string($todayEnd);

    $countSql = "SELECT COUNT(*) FROM appointments a WHERE {$where}";
    $stmt = $pdo->prepare($countSql);
    $stmt->execute($params);
    $total = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a WHERE {$where} AND a.status = 'pending'");
    $stmt->execute($params);
    $pending = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a WHERE {$where} AND a.status = 'approved'");
    $stmt->execute($params);
    $approved = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM appointments a WHERE {$where} AND a.status = 'completed'");
    $stmt->execute($params);
    $completed = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM appointments a WHERE {$where} AND a.appointment_start >= :today_start AND a.appointment_start < :today_end"
    );
    $stmt->execute($params + [':today_start' => $todayStartStr, ':today_end' => $todayEndStr]);
    $todayCount = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COALESCE(SUM(CASE WHEN a.payment_status = 'paid' THEN s.price_cents ELSE 0 END), 0)
         FROM appointments a
         JOIN services s ON s.id = a.service_id
         WHERE {$where}"
    );
    $stmt->execute($params);
    $revenue = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM notifications n
         JOIN appointments a ON a.id = n.appointment_id
         LEFT JOIN notification_hides nh ON nh.notification_id = n.id AND nh.user_id = :viewer_user_id
         WHERE n.status = 'queued'
           AND n.scheduled_for <= :now
           AND nh.id IS NULL
           AND ({$where})"
    );
    $stmt->execute($params + [
        ':viewer_user_id' => (int) $user['id'],
        ':now' => ms_datetime_string($today),
    ]);
    $queuedNotifications = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare(
        "SELECT a.*, u.name AS client_name, s.name AS service_name
         FROM appointments a
         JOIN users u ON u.id = a.user_id
         JOIN services s ON s.id = a.service_id
         WHERE {$where} AND a.appointment_start >= :now
         ORDER BY a.appointment_start ASC
         LIMIT 1"
    );
    $stmt->execute($params + [':now' => ms_datetime_string($today)]);
    $nextAppointment = $stmt->fetch();

    return [
        'total' => $total,
        'pending' => $pending,
        'approved' => $approved,
        'completed' => $completed,
        'today' => $todayCount,
        'revenue_cents' => $revenue,
        'queued_notifications' => $queuedNotifications,
        'next_appointment' => $nextAppointment !== false ? $nextAppointment : null,
    ];
}

function ms_dispatch_notifications(PDO $pdo): int
{
    $now = ms_datetime_string(ms_now());
    $stmt = $pdo->prepare(
        'SELECT * FROM notifications
         WHERE status = \'queued\' AND scheduled_for <= :now
         ORDER BY scheduled_for ASC, id ASC'
    );
    $stmt->execute([':now' => $now]);
    $items = $stmt->fetchAll();

    if ($items === []) {
        return 0;
    }

    $update = $pdo->prepare('UPDATE notifications SET status = :status, sent_at = :sent_at WHERE id = :id');

    foreach ($items as $item) {
        $update->execute([
            ':status' => 'sent',
            ':sent_at' => $now,
            ':id' => $item['id'],
        ]);
    }

    return count($items);
}

function ms_queue_notification(PDO $pdo, int $appointmentId, int $recipientUserId, string $channel, string $type, string $message, DateTimeImmutable $scheduledFor): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO notifications (appointment_id, recipient_user_id, channel, type, message, status, scheduled_for, created_at)
         VALUES (:appointment_id, :recipient_user_id, :channel, :type, :message, :status, :scheduled_for, :created_at)'
    );
    $stmt->execute([
        ':appointment_id' => $appointmentId,
        ':recipient_user_id' => $recipientUserId,
        ':channel' => $channel,
        ':type' => $type,
        ':message' => $message,
        ':status' => 'queued',
        ':scheduled_for' => ms_datetime_string($scheduledFor),
        ':created_at' => ms_datetime_string(ms_now()),
    ]);

    return (int) $pdo->lastInsertId();
}

function ms_hide_notification(PDO $pdo, int $notificationId, int $userId): void
{
    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO notification_hides (notification_id, user_id, hidden_at)
         VALUES (:notification_id, :user_id, :hidden_at)'
    );
    $stmt->execute([
        ':notification_id' => $notificationId,
        ':user_id' => $userId,
        ':hidden_at' => ms_datetime_string(ms_now()),
    ]);
}

function ms_notification_by_id(PDO $pdo, int $notificationId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT n.*, a.user_id AS appointment_user_id, a.staff_id AS appointment_staff_id,
                a.appointment_start, a.appointment_end, a.status AS appointment_status,
                client.name AS client_name, staff.name AS staff_name,
                recipient.name AS recipient_name, s.name AS service_name
         FROM notifications n
         JOIN appointments a ON a.id = n.appointment_id
         JOIN users client ON client.id = a.user_id
         JOIN users staff ON staff.id = a.staff_id
         JOIN users recipient ON recipient.id = n.recipient_user_id
         JOIN services s ON s.id = a.service_id
         WHERE n.id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $notificationId]);
    $notification = $stmt->fetch();

    return $notification !== false ? $notification : null;
}

function ms_can_manage_notification(array $user, array $notification): bool
{
    if (($user['role'] ?? '') === 'admin') {
        return true;
    }

    $userId = (int) ($user['id'] ?? 0);
    $recipientId = (int) ($notification['recipient_user_id'] ?? 0);
    $staffId = (int) ($notification['appointment_staff_id'] ?? 0);

    return $userId > 0 && ($userId === $recipientId || $userId === $staffId);
}

function ms_notification_reply_target(array $user, array $notification): int
{
    if (($user['role'] ?? '') === 'client') {
        return (int) ($notification['appointment_staff_id'] ?? 0);
    }

    return (int) ($notification['appointment_user_id'] ?? 0);
}

function ms_send_appointment_message(PDO $pdo, int $appointmentId, int $recipientUserId, string $message, ?int $senderUserId = null): void
{
    $appointment = ms_appointment_by_id($pdo, $appointmentId);
    if (!$appointment) {
        throw new RuntimeException('Appointment not found.');
    }

    $now = ms_now();
    ms_queue_notification($pdo, $appointmentId, $recipientUserId, 'in_app', 'message', $message, $now);

    if ($senderUserId !== null && $senderUserId > 0 && $senderUserId !== $recipientUserId) {
        $recipientName = (int) $appointment['user_id'] === $recipientUserId
            ? (string) $appointment['client_name']
            : (string) $appointment['staff_name'];
        $senderMessage = sprintf('Message sent to %s: %s', $recipientName, $message);
        ms_queue_notification($pdo, $appointmentId, $senderUserId, 'in_app', 'message_sent', $senderMessage, $now);
    }

    ms_dispatch_notifications($pdo);
}

function ms_seed_notifications_for_appointment(PDO $pdo, int $appointmentId, string $eventType = 'created'): void
{
    $appointment = ms_appointment_by_id($pdo, $appointmentId);
    if (!$appointment) {
        return;
    }

    $clientId = (int) $appointment['user_id'];
    $staffId = (int) $appointment['staff_id'];
    $serviceName = $appointment['service_name'];
    $start = ms_parse_datetime($appointment['appointment_start']);
    $end = ms_parse_datetime($appointment['appointment_end']);
    $now = ms_now();

    $baseMessage = sprintf(
        '%s for %s on %s (%s - %s).',
        ucfirst($eventType),
        $serviceName,
        $start->format('D, M j'),
        $start->format('g:i A'),
        $end->format('g:i A')
    );

    ms_queue_notification($pdo, $appointmentId, $clientId, 'email', $eventType, $baseMessage, $now);
    ms_queue_notification($pdo, $appointmentId, $clientId, 'sms', $eventType, $baseMessage, $now);

    if ($staffId > 0) {
        $staffMessage = sprintf(
            'Staff notice: %s assigned to %s at %s.',
            $serviceName,
            $appointment['client_name'],
            $start->format('D, M j g:i A')
        );
        ms_queue_notification($pdo, $appointmentId, $staffId, 'in_app', 'staff_notice', $staffMessage, $now);
    }

    $reminderTime = $start->modify('-24 hours');
    if ($reminderTime > $now) {
        ms_queue_notification(
            $pdo,
            $appointmentId,
            $clientId,
            'sms',
            'reminder',
            'Reminder: your ' . $serviceName . ' appointment is coming up tomorrow.',
            $reminderTime
        );
    }
}

function ms_sync_calendar(PDO $pdo, int $appointmentId, string $provider = 'google'): void
{
    $reference = sprintf('%s_%s_%s', $provider, $appointmentId, strtoupper(bin2hex(random_bytes(3))));
    $stmt = $pdo->prepare(
        'UPDATE appointments
         SET calendar_status = :calendar_status,
             calendar_reference = :calendar_reference,
             updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        ':calendar_status' => 'synced',
        ':calendar_reference' => $reference,
        ':updated_at' => ms_datetime_string(ms_now()),
        ':id' => $appointmentId,
    ]);
}

function ms_update_appointment_status(PDO $pdo, int $appointmentId, string $status, bool $notify = true, string $note = ''): void
{
    if (!in_array($status, ['pending', 'approved', 'cancelled', 'completed'], true)) {
        throw new RuntimeException('Unsupported appointment status.');
    }

    $appointment = ms_appointment_by_id($pdo, $appointmentId);
    if (!$appointment) {
        throw new RuntimeException('Appointment not found.');
    }

    $paymentStatus = (string) $appointment['payment_status'];
    if ($status === 'cancelled' && $paymentStatus === 'paid') {
        $paymentStatus = 'refunded';
    }

    $notes = (string) $appointment['notes'];
    if ($note !== '') {
        $notes = $notes === '' ? $note : $notes . "\n" . $note;
    }

    $stmt = $pdo->prepare(
        'UPDATE appointments
         SET status = :status,
             payment_status = :payment_status,
             notes = :notes,
             updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        ':status' => $status,
        ':payment_status' => $paymentStatus,
        ':notes' => $notes,
        ':updated_at' => ms_datetime_string(ms_now()),
        ':id' => $appointmentId,
    ]);

    ms_sync_calendar($pdo, $appointmentId, 'google');

    if ($notify) {
        $message = sprintf(
            'Appointment %s for %s is now %s.',
            $appointment['service_name'],
            $appointment['client_name'],
            $status
        );
        $now = ms_now();
        ms_queue_notification($pdo, $appointmentId, (int) $appointment['user_id'], 'email', $status, $message, $now);
        ms_queue_notification($pdo, $appointmentId, (int) $appointment['user_id'], 'sms', $status, $message, $now);
        if ((int) $appointment['staff_id'] > 0) {
            ms_queue_notification($pdo, $appointmentId, (int) $appointment['staff_id'], 'in_app', $status, $message, $now);
        }
        ms_dispatch_notifications($pdo);
    }
}

function ms_delete_appointment(PDO $pdo, int $appointmentId): void
{
    $appointment = ms_appointment_by_id($pdo, $appointmentId);
    if (!$appointment) {
        throw new RuntimeException('Appointment not found.');
    }

    $stmt = $pdo->prepare('DELETE FROM appointments WHERE id = :id');
    $stmt->execute([':id' => $appointmentId]);
}

function ms_update_appointment_payment(PDO $pdo, int $appointmentId, string $provider, string $paymentStatus = 'paid'): void
{
    $appointment = ms_appointment_by_id($pdo, $appointmentId);
    if (!$appointment) {
        throw new RuntimeException('Appointment not found.');
    }

    $paymentStatus = in_array($paymentStatus, ['unpaid', 'paid', 'refunded'], true) ? $paymentStatus : 'paid';
    $reference = sprintf('%s_%s', $provider, strtoupper(bin2hex(random_bytes(5))));

    $stmt = $pdo->prepare(
        'UPDATE appointments
         SET payment_status = :payment_status,
             payment_provider = :payment_provider,
             payment_reference = :payment_reference,
             updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        ':payment_status' => $paymentStatus,
        ':payment_provider' => $provider,
        ':payment_reference' => $reference,
        ':updated_at' => ms_datetime_string(ms_now()),
        ':id' => $appointmentId,
    ]);

    $message = sprintf('%s payment recorded for %s.', ucfirst($paymentStatus), $appointment['service_name']);
    ms_queue_notification($pdo, $appointmentId, (int) $appointment['user_id'], 'email', 'payment', $message, ms_now());
    ms_dispatch_notifications($pdo);
}

function ms_create_appointment(
    PDO $pdo,
    int $userId,
    int $serviceId,
    int $staffId,
    string $start,
    string $end,
    string $notes = '',
    string $paymentProvider = 'stripe',
    bool $payNow = false
): int {
    $service = ms_service_by_id($pdo, $serviceId);
    if (!$service || (int) $service['active'] !== 1) {
        throw new RuntimeException('Selected service is not available.');
    }

    $staff = ms_user_by_id($pdo, $staffId);
    if (!$staff || $staff['role'] !== 'staff') {
        throw new RuntimeException('Please choose a valid staff member.');
    }

    $startDateTime = ms_parse_datetime($start);
    $endDateTime = ms_parse_datetime($end);
    if ($startDateTime >= $endDateTime) {
        throw new RuntimeException('Appointment end time must be after the start time.');
    }

    if ($startDateTime <= ms_now()) {
        throw new RuntimeException('Please choose a future appointment time.');
    }

    if (!ms_staff_available_for_window($pdo, $staffId, $startDateTime, $endDateTime)) {
        throw new RuntimeException('That slot is no longer available.');
    }

    $pdo->beginTransaction();
    try {
        $paymentStatus = $payNow || (int) $service['price_cents'] === 0 ? 'paid' : 'unpaid';
        $paymentReference = $paymentStatus === 'paid' ? sprintf('%s_%s', $paymentProvider, strtoupper(bin2hex(random_bytes(5)))) : null;

        $stmt = $pdo->prepare(
            'INSERT INTO appointments
                (user_id, service_id, staff_id, appointment_start, appointment_end, status, payment_status,
                 payment_provider, payment_reference, calendar_status, calendar_reference, notes, created_at, updated_at)
             VALUES
                (:user_id, :service_id, :staff_id, :appointment_start, :appointment_end, :status, :payment_status,
                 :payment_provider, :payment_reference, :calendar_status, :calendar_reference, :notes, :created_at, :updated_at)'
        );
        $stmt->execute([
            ':user_id' => $userId,
            ':service_id' => $serviceId,
            ':staff_id' => $staffId,
            ':appointment_start' => ms_datetime_string($startDateTime),
            ':appointment_end' => ms_datetime_string($endDateTime),
            ':status' => 'pending',
            ':payment_status' => $paymentStatus,
            ':payment_provider' => $paymentProvider,
            ':payment_reference' => $paymentReference,
            ':calendar_status' => 'queued',
            ':calendar_reference' => null,
            ':notes' => $notes,
            ':created_at' => ms_datetime_string(ms_now()),
            ':updated_at' => ms_datetime_string(ms_now()),
        ]);

        $appointmentId = (int) $pdo->lastInsertId();
        ms_sync_calendar($pdo, $appointmentId, 'google');
        ms_seed_notifications_for_appointment($pdo, $appointmentId, 'created');
        ms_dispatch_notifications($pdo);

        $pdo->commit();

        return $appointmentId;
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function ms_reschedule_appointment(
    PDO $pdo,
    int $appointmentId,
    int $serviceId,
    int $staffId,
    string $start,
    string $end,
    string $notes = '',
    string $paymentProvider = 'stripe',
    bool $payNow = false
): void {
    $appointment = ms_appointment_by_id($pdo, $appointmentId);
    if (!$appointment) {
        throw new RuntimeException('Appointment not found.');
    }

    $startDateTime = ms_parse_datetime($start);
    $endDateTime = ms_parse_datetime($end);

    if ($startDateTime <= ms_now()) {
        throw new RuntimeException('Please choose a future appointment time.');
    }

    if (!ms_staff_available_for_window($pdo, $staffId, $startDateTime, $endDateTime, $appointmentId)) {
        throw new RuntimeException('The new slot is not available.');
    }

    $service = ms_service_by_id($pdo, $serviceId);
    if (!$service || (int) $service['active'] !== 1) {
        throw new RuntimeException('Selected service is not available.');
    }

    $paymentStatus = (string) $appointment['payment_status'];
    if ($payNow && $paymentStatus !== 'paid') {
        $paymentStatus = 'paid';
    }

    $stmt = $pdo->prepare(
        'UPDATE appointments
         SET service_id = :service_id,
             staff_id = :staff_id,
             appointment_start = :appointment_start,
             appointment_end = :appointment_end,
             status = :status,
             payment_status = :payment_status,
             payment_provider = :payment_provider,
             payment_reference = :payment_reference,
             notes = :notes,
             updated_at = :updated_at
         WHERE id = :id'
    );
    $stmt->execute([
        ':service_id' => $serviceId,
        ':staff_id' => $staffId,
        ':appointment_start' => ms_datetime_string($startDateTime),
        ':appointment_end' => ms_datetime_string($endDateTime),
        ':status' => 'pending',
        ':payment_status' => $paymentStatus,
        ':payment_provider' => $paymentProvider,
        ':payment_reference' => $paymentStatus === 'paid' ? sprintf('%s_%s', $paymentProvider, strtoupper(bin2hex(random_bytes(5)))) : $appointment['payment_reference'],
        ':notes' => $notes,
        ':updated_at' => ms_datetime_string(ms_now()),
        ':id' => $appointmentId,
    ]);

    ms_sync_calendar($pdo, $appointmentId, 'google');
    ms_seed_notifications_for_appointment($pdo, $appointmentId, 'rescheduled');
    ms_dispatch_notifications($pdo);
}

function ms_send_client_message(PDO $pdo, int $appointmentId, string $message, ?int $senderUserId = null): void
{
    $appointment = ms_appointment_by_id($pdo, $appointmentId);
    if (!$appointment) {
        throw new RuntimeException('Appointment not found.');
    }

    ms_send_appointment_message($pdo, $appointmentId, (int) $appointment['user_id'], $message, $senderUserId);
}

function ms_reply_to_notification(PDO $pdo, array $senderUser, int $notificationId, string $message): void
{
    $notification = ms_notification_by_id($pdo, $notificationId);
    if (!$notification) {
        throw new RuntimeException('Notification not found.');
    }

    $recipientUserId = ms_notification_reply_target($senderUser, $notification);
    if ($recipientUserId <= 0) {
        throw new RuntimeException('Unable to determine the reply recipient.');
    }

    ms_send_appointment_message($pdo, (int) $notification['appointment_id'], $recipientUserId, $message, (int) $senderUser['id']);
}

function ms_create_admin_user(
    PDO $pdo,
    string $name,
    string $email,
    string $role = 'client',
    string $provider = 'local',
    ?string $phone = null,
    ?string $passwordHash = null
): array
{
    return ms_upsert_user($pdo, $name, $email, $role, $provider, null, $phone, $passwordHash);
}

function ms_register_user(
    PDO $pdo,
    string $name,
    string $phone,
    string $email,
    string $password,
    string $countryCode,
    string $birthdate,
    string $provider = 'local'
): array
{
    $email = strtolower(trim($email));
    $name = trim($name);
    $phone = trim($phone);
    $password = (string) $password;
    $birthdate = ms_normalize_birthdate($birthdate);
    $role = 'client';

    if ($name === '') {
        throw new RuntimeException('Name is required.');
    }
    if ($phone === '') {
        throw new RuntimeException('Phone number is required.');
    }
    if ($email === '') {
        throw new RuntimeException('Email is required.');
    }
    if ($password === '') {
        throw new RuntimeException('Password is required.');
    }
    if ($birthdate === null) {
        throw new RuntimeException('Please enter your birthdate.');
    }

    if (ms_user_by_email($pdo, $email)) {
        throw new RuntimeException('An account already exists for that email. Please log in instead.');
    }

    $countryChoice = ms_resolve_country_choice($countryCode, $phone);

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone, birthdate, country_code, country_source, role, provider, provider_user_id, password_hash)
         VALUES (:name, :email, :phone, :birthdate, :country_code, :country_source, :role, :provider, :provider_user_id, :password_hash)'
    );
    $stmt->execute([
        ':name' => $name,
        ':email' => $email,
        ':phone' => $phone,
        ':birthdate' => $birthdate,
        ':country_code' => $countryChoice['country_code'],
        ':country_source' => $countryChoice['country_source'],
        ':role' => $role,
        ':provider' => $provider,
        ':provider_user_id' => null,
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);

    return ms_user_by_id($pdo, (int) $pdo->lastInsertId());
}

function ms_validate_new_password(string $password, string $passwordConfirmation): void
{
    $password = (string) $password;
    $passwordConfirmation = (string) $passwordConfirmation;

    if ($password === '' || $passwordConfirmation === '') {
        throw new RuntimeException('Please enter and confirm your new password.');
    }

    if ($password !== $passwordConfirmation) {
        throw new RuntimeException('The password confirmation does not match.');
    }

    if (strlen($password) < 8) {
        throw new RuntimeException('Password must be at least 8 characters long.');
    }
}

function ms_password_reset_show_link(): bool
{
    $flag = strtolower(ms_env_string('MS_PASSWORD_RESET_SHOW_LINK', 'auto'));
    if (in_array($flag, ['0', 'false', 'off', 'no'], true)) {
        return false;
    }

    if (in_array($flag, ['1', 'true', 'on', 'yes'], true)) {
        return true;
    }

    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;

    return in_array($host, ['localhost', '127.0.0.1'], true);
}

function ms_password_reset_url(string $token): string
{
    return ms_app_url('reset-password.php?token=' . rawurlencode($token));
}

function ms_password_reset_can_use_email(string $email): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    return !str_ends_with($email, '@oauth.medisched.local');
}

function ms_password_reset_request(PDO $pdo, string $email): ?string
{
    $email = strtolower(trim($email));
    if (!ms_password_reset_can_use_email($email)) {
        return null;
    }

    $user = ms_user_by_email($pdo, $email);
    if ($user === null) {
        return null;
    }

    $token = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $token);
    $expiresAt = ms_datetime_string(ms_now()->modify('+1 hour'));

    $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id')
        ->execute([':user_id' => (int) $user['id']]);

    $stmt = $pdo->prepare(
        'INSERT INTO password_reset_tokens (user_id, token_hash, expires_at)
         VALUES (:user_id, :token_hash, :expires_at)'
    );
    $stmt->execute([
        ':user_id' => (int) $user['id'],
        ':token_hash' => $tokenHash,
        ':expires_at' => $expiresAt,
    ]);

    return $token;
}

function ms_password_reset_lookup(PDO $pdo, string $token): ?array
{
    $token = trim($token);
    if ($token === '') {
        return null;
    }

    $tokenHash = hash('sha256', $token);
    $stmt = $pdo->prepare(
        'SELECT prt.*, u.name, u.email
         FROM password_reset_tokens prt
         JOIN users u ON u.id = prt.user_id
         WHERE prt.token_hash = :token_hash
           AND prt.expires_at > :now
         LIMIT 1'
    );
    $stmt->execute([
        ':token_hash' => $tokenHash,
        ':now' => ms_datetime_string(ms_now()),
    ]);

    $row = $stmt->fetch();
    return $row ?: null;
}

function ms_password_reset_complete(PDO $pdo, string $token, string $password, string $passwordConfirmation): void
{
    ms_validate_new_password($password, $passwordConfirmation);

    $reset = ms_password_reset_lookup($pdo, $token);
    if ($reset === null) {
        throw new RuntimeException('This password reset link is invalid or has expired.');
    }

    $userId = (int) $reset['user_id'];
    $stmt = $pdo->prepare('UPDATE users SET password_hash = :password_hash WHERE id = :id');
    $stmt->execute([
        ':password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ':id' => $userId,
    ]);

    $pdo->prepare('DELETE FROM password_reset_tokens WHERE user_id = :user_id')
        ->execute([':user_id' => $userId]);
}

function ms_oauth_provider_configured(string $provider): bool
{
    $settings = ms_oauth_provider_settings($provider);

    return $settings['client_id'] !== '' && $settings['client_secret'] !== '';
}

function ms_oauth_demo_enabled(): bool
{
    $flag = strtolower(ms_env_string('MS_OAUTH_DEMO', 'auto'));
    if (in_array($flag, ['0', 'false', 'off', 'no'], true)) {
        return false;
    }

    if (in_array($flag, ['1', 'true', 'on', 'yes'], true)) {
        return true;
    }

    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost')));
    $host = preg_replace('/:\d+$/', '', $host) ?? $host;

    return in_array($host, ['localhost', '127.0.0.1'], true);
}

function ms_oauth_use_demo(string $provider): bool
{
    return ms_oauth_demo_enabled() && !ms_oauth_provider_configured($provider);
}

function ms_oauth_provider_ready(string $provider): bool
{
    return ms_oauth_provider_configured($provider) || ms_oauth_use_demo($provider);
}

function ms_oauth_demo_profile(string $provider): array
{
    $provider = strtolower(trim($provider));

    return match ($provider) {
        'google' => [
            'provider_user_id' => 'local-demo-google',
            'email' => 'google.demo@medisched.local',
            'name' => 'Google User',
        ],
        'facebook' => [
            'provider_user_id' => 'local-demo-facebook',
            'email' => 'facebook.demo@medisched.local',
            'name' => 'Facebook User',
        ],
        default => throw new RuntimeException('Unsupported OAuth provider: ' . $provider),
    };
}

function ms_oauth_provider_settings(string $provider): array
{
    $provider = strtolower(trim($provider));

    return match ($provider) {
        'google' => [
            'label' => 'Google',
            'client_id' => ms_env_string('MS_GOOGLE_CLIENT_ID', ''),
            'client_secret' => ms_env_string('MS_GOOGLE_CLIENT_SECRET', ''),
            'authorize_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url' => 'https://oauth2.googleapis.com/token',
            'profile_url' => 'https://openidconnect.googleapis.com/v1/userinfo',
            'scope' => 'openid email profile',
            'profile_transport' => 'bearer',
        ],
        'facebook' => [
            'label' => 'Facebook',
            'client_id' => ms_env_string('MS_FACEBOOK_APP_ID', ''),
            'client_secret' => ms_env_string('MS_FACEBOOK_APP_SECRET', ''),
            'authorize_url' => 'https://www.facebook.com/v22.0/dialog/oauth',
            'token_url' => 'https://graph.facebook.com/v22.0/oauth/access_token',
            'profile_url' => 'https://graph.facebook.com/v22.0/me?fields=id,name,email,picture.type(large)',
            'scope' => 'email,public_profile',
            'profile_transport' => 'query',
        ],
        default => throw new RuntimeException('Unsupported OAuth provider: ' . $provider),
    };
}

function ms_oauth_redirect_uri(?string $provider = null): string
{
    return ms_app_url('login.php');
}

function ms_oauth_callback_pending(): bool
{
    if (trim((string) ($_GET['oauth_demo'] ?? '')) === '1') {
        return true;
    }

    if (trim((string) ($_GET['code'] ?? '')) !== '') {
        return true;
    }

    return trim((string) ($_GET['error'] ?? '')) !== '';
}

function ms_oauth_resolve_provider(): ?string
{
    $fromQuery = strtolower(trim((string) ($_GET['oauth_provider'] ?? '')));
    if (in_array($fromQuery, ['google', 'facebook'], true)) {
        return $fromQuery;
    }

    $state = trim((string) ($_GET['state'] ?? ''));
    if ($state === '') {
        return null;
    }

    $session = $_SESSION['ms_oauth'] ?? null;
    if (!is_array($session)) {
        return null;
    }

    $sessionState = trim((string) ($session['state'] ?? ''));
    if ($sessionState === '' || !hash_equals($sessionState, $state)) {
        return null;
    }

    $provider = strtolower(trim((string) ($session['provider'] ?? '')));

    return in_array($provider, ['google', 'facebook'], true) ? $provider : null;
}

function ms_http_request_json(string $method, string $url, array $headers = [], ?array $fields = null): array
{
    $method = strtoupper(trim($method));
    $requestUrl = $url;
    $requestBody = null;

    if ($fields !== null) {
        $query = http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
        if ($method === 'GET') {
            $requestUrl .= (str_contains($requestUrl, '?') ? '&' : '?') . $query;
        } else {
            $requestBody = $query;
        }
    }

    $normalizedHeaders = [];
    $hasContentType = false;
    foreach ($headers as $key => $value) {
        $headerLine = is_int($key)
            ? trim((string) $value)
            : trim((string) $key) . ': ' . trim((string) $value);
        if ($headerLine === '') {
            continue;
        }
        if (stripos($headerLine, 'content-type:') === 0) {
            $hasContentType = true;
        }
        $normalizedHeaders[] = $headerLine;
    }

    if ($requestBody !== null && !$hasContentType) {
        $normalizedHeaders[] = 'Content-Type: application/x-www-form-urlencoded';
    }

    if (function_exists('curl_init')) {
        $curl = curl_init($requestUrl);
        if ($curl === false) {
            throw new RuntimeException('Unable to start the OAuth request.');
        }

        $curlOptions = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $normalizedHeaders,
        ];

        if ($method === 'GET') {
            $curlOptions[CURLOPT_HTTPGET] = true;
        } elseif ($method === 'POST') {
            $curlOptions[CURLOPT_POST] = true;
        } else {
            $curlOptions[CURLOPT_CUSTOMREQUEST] = $method;
        }

        if ($requestBody !== null) {
            $curlOptions[CURLOPT_POSTFIELDS] = $requestBody;
        }

        curl_setopt_array($curl, $curlOptions);
        $responseBody = curl_exec($curl);
        if ($responseBody === false) {
            $error = curl_error($curl);
            curl_close($curl);
            throw new RuntimeException('Unable to contact the sign-in provider: ' . $error);
        }

        $statusCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        return ['status' => $statusCode, 'body' => (string) $responseBody];
    }

    $context = stream_context_create([
        'http' => array_filter([
            'method' => $method,
            'header' => implode("\r\n", $normalizedHeaders),
            'ignore_errors' => true,
            'timeout' => 20,
            'content' => $requestBody,
        ], static fn ($value): bool => $value !== null),
    ]);

    $responseBody = @file_get_contents($requestUrl, false, $context);
    $statusCode = 0;
    if (isset($http_response_header[0]) && preg_match('/\s(\d{3})\s/', $http_response_header[0], $matches)) {
        $statusCode = (int) $matches[1];
    }

    if ($responseBody === false) {
        $error = error_get_last()['message'] ?? 'Unable to contact the sign-in provider.';
        throw new RuntimeException($error);
    }

    return ['status' => $statusCode, 'body' => (string) $responseBody];
}

function ms_http_json(string $method, string $url, array $headers = [], ?array $fields = null): array
{
    $response = ms_http_request_json($method, $url, $headers, $fields);
    $decoded = json_decode($response['body'], true);

    if (!is_array($decoded)) {
        throw new RuntimeException('The sign-in provider returned an unexpected response.');
    }

    if ($response['status'] < 200 || $response['status'] >= 300) {
        $message = $decoded['error_description'] ?? null;
        if ($message === null && isset($decoded['error'])) {
            $error = $decoded['error'];
            if (is_array($error)) {
                $message = (string) ($error['message'] ?? $error['error_user_msg'] ?? '');
            } elseif (is_string($error)) {
                $message = $error;
            }
        }

        throw new RuntimeException($message !== null && $message !== '' ? $message : 'The sign-in provider rejected the request.');
    }

    return $decoded;
}

function ms_oauth_fallback_email(string $provider, string $providerUserId): string
{
    $provider = strtolower(trim($provider));
    $digest = substr(hash('sha256', $provider . '|' . trim($providerUserId)), 0, 16);
    return $provider . '-' . $digest . '@oauth.medisched.local';
}

function ms_oauth_is_fallback_email(string $email): bool
{
    return str_ends_with(strtolower(trim($email)), '@oauth.medisched.local');
}

function ms_oauth_normalize_profile(string $provider, array $profile): array
{
    $provider = strtolower(trim($provider));

    return match ($provider) {
        'google' => [
            'provider_user_id' => trim((string) ($profile['sub'] ?? '')),
            'email' => trim((string) ($profile['email'] ?? '')),
            'name' => trim((string) ($profile['name'] ?? '')),
            'avatar_url' => trim((string) ($profile['picture'] ?? '')),
        ],
        'facebook' => [
            'provider_user_id' => trim((string) ($profile['id'] ?? '')),
            'email' => trim((string) ($profile['email'] ?? '')),
            'name' => trim((string) ($profile['name'] ?? '')),
            'avatar_url' => trim((string) (($profile['picture']['data']['url'] ?? '') ?: '')),
        ],
        default => throw new RuntimeException('Unsupported OAuth provider: ' . $provider),
    };
}

function ms_oauth_link_user(PDO $pdo, string $provider, array $profile): array
{
    $provider = strtolower(trim($provider));
    $providerUserId = trim((string) ($profile['provider_user_id'] ?? ''));
    if ($providerUserId === '') {
        throw new RuntimeException('The sign-in provider did not return a user identifier.');
    }

    $email = strtolower(trim((string) ($profile['email'] ?? '')));
    if ($email === '') {
        $email = ms_oauth_fallback_email($provider, $providerUserId);
    }

    $name = trim((string) ($profile['name'] ?? ''));
    if ($name === '') {
        $name = ucfirst($provider) . ' User';
    }

    $user = ms_user_by_provider($pdo, $provider, $providerUserId);
    if ($user === null) {
        $user = ms_user_by_email($pdo, $email);
    }

    if ($user !== null) {
        $sql = <<<SQL
UPDATE users
SET name = :name,
    provider = :provider,
    provider_user_id = :provider_user_id
SQL;
        $params = [
            ':name' => $name,
            ':provider' => $provider,
            ':provider_user_id' => $providerUserId,
            ':id' => (int) $user['id'],
        ];

        $storedEmail = strtolower(trim((string) ($user['email'] ?? '')));
        if ($storedEmail === '' || ms_oauth_is_fallback_email($storedEmail)) {
            $sql .= ', email = :email';
            $params[':email'] = $email;
        }

        $sql .= ' WHERE id = :id';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return ms_user_by_id($pdo, (int) $user['id']);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO users (name, email, phone, birthdate, country_code, country_source, role, provider, provider_user_id, password_hash)
         VALUES (:name, :email, :phone, :birthdate, :country_code, :country_source, :role, :provider, :provider_user_id, :password_hash)'
    );
    $stmt->execute([
        ':name' => $name,
        ':email' => $email,
        ':phone' => '',
        ':birthdate' => null,
        ':country_code' => 'US',
        ':country_source' => 'auto',
        ':role' => 'client',
        ':provider' => $provider,
        ':provider_user_id' => $providerUserId,
        ':password_hash' => '',
    ]);

    return ms_user_by_id($pdo, (int) $pdo->lastInsertId());
}

function ms_oauth_start_login(string $provider, string $returnTo): never
{
    $provider = strtolower(trim($provider));
    $settings = ms_oauth_provider_settings($provider);

    $state = bin2hex(random_bytes(16));
    $_SESSION['ms_oauth'] = [
        'provider' => $provider,
        'state' => $state,
        'return_to' => $returnTo,
        'demo' => ms_oauth_use_demo($provider),
    ];

    if (ms_oauth_use_demo($provider)) {
        $callback = ms_app_url('login.php') . '?' . http_build_query([
            'oauth_demo' => '1',
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);
        header('Location: ' . $callback, true, 302);
        exit;
    }

    if ($settings['client_id'] === '' || $settings['client_secret'] === '') {
        throw new RuntimeException($settings['label'] . ' sign-in is not configured yet. Add the OAuth client ID and secret to continue.');
    }

    $query = [
        'client_id' => $settings['client_id'],
        'redirect_uri' => ms_oauth_redirect_uri($provider),
        'response_type' => 'code',
        'scope' => $settings['scope'],
        'state' => $state,
    ];

    if ($provider === 'google') {
        $query['prompt'] = 'select_account';
        $query['access_type'] = 'online';
        $query['include_granted_scopes'] = 'true';
    }

    $authorizationUrl = $settings['authorize_url'] . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    header('Location: ' . $authorizationUrl, true, 302);
    exit;
}

function ms_oauth_handle_callback(PDO $pdo): void
{
    if (!ms_oauth_callback_pending()) {
        return;
    }

    $provider = ms_oauth_resolve_provider();
    if ($provider === null) {
        throw new RuntimeException('Your social sign-in session expired. Please try again.');
    }

    $settings = ms_oauth_provider_settings($provider);
    $session = $_SESSION['ms_oauth'] ?? null;
    if (!is_array($session) || strtolower(trim((string) ($session['provider'] ?? ''))) !== $provider) {
        throw new RuntimeException('Your social sign-in session expired. Please try again.');
    }

    $isDemo = !empty($session['demo']);
    unset($_SESSION['ms_oauth']);

    $error = trim((string) ($_GET['error'] ?? ''));
    if ($error !== '') {
        $description = trim((string) ($_GET['error_description'] ?? ''));
        $message = $settings['label'] . ' sign-in was cancelled.';
        if ($description !== '') {
            $message = $description;
        } elseif ($error !== 'access_denied') {
            $message = $settings['label'] . ' sign-in failed: ' . $error;
        }

        ms_flash('error', $message);
        ms_redirect('login.php#social-option');
    }

    $expectedState = (string) ($session['state'] ?? '');
    $receivedState = trim((string) ($_GET['state'] ?? ''));
    if ($expectedState === '' || $receivedState === '' || !hash_equals($expectedState, $receivedState)) {
        throw new RuntimeException('Your social sign-in session expired. Please try again.');
    }

    if ($isDemo && trim((string) ($_GET['oauth_demo'] ?? '')) === '1') {
        $profile = ms_oauth_demo_profile($provider);
        $user = ms_oauth_link_user($pdo, $provider, $profile);
        ms_login_user($user);

        $returnTo = ms_internal_redirect_target((string) ($session['return_to'] ?? 'portal.php'));
        ms_flash('success', $settings['label'] . ' sign-in complete. Welcome, ' . (string) $user['name'] . '.');
        ms_redirect($returnTo);
    }

    $code = trim((string) ($_GET['code'] ?? ''));
    if ($code === '') {
        throw new RuntimeException('The sign-in provider did not return an authorization code.');
    }

    $tokenResponse = $provider === 'google'
        ? ms_http_json('POST', $settings['token_url'], [], [
            'code' => $code,
            'client_id' => $settings['client_id'],
            'client_secret' => $settings['client_secret'],
            'redirect_uri' => ms_oauth_redirect_uri($provider),
            'grant_type' => 'authorization_code',
        ])
        : ms_http_json('GET', $settings['token_url'], [], [
            'client_id' => $settings['client_id'],
            'client_secret' => $settings['client_secret'],
            'redirect_uri' => ms_oauth_redirect_uri($provider),
            'code' => $code,
        ]);

    $accessToken = trim((string) ($tokenResponse['access_token'] ?? ''));
    if ($accessToken === '') {
        throw new RuntimeException('The sign-in provider did not return an access token.');
    }

    if ($provider === 'google') {
        $profileResponse = ms_http_json('GET', $settings['profile_url'], [
            'Authorization' => 'Bearer ' . $accessToken,
        ]);
    } else {
        $profileUrl = $settings['profile_url'] . '&access_token=' . rawurlencode($accessToken);
        $appSecretProof = hash_hmac('sha256', $accessToken, $settings['client_secret']);
        $profileUrl .= '&appsecret_proof=' . rawurlencode($appSecretProof);
        $profileResponse = ms_http_json('GET', $profileUrl);
    }

    $profile = ms_oauth_normalize_profile($provider, $profileResponse);
    $user = ms_oauth_link_user($pdo, $provider, $profile);
    ms_login_user($user);

    $returnTo = ms_internal_redirect_target((string) ($session['return_to'] ?? 'portal.php'));
    ms_flash('success', $settings['label'] . ' sign-in complete. Welcome, ' . (string) $user['name'] . '.');
    ms_redirect($returnTo);
}

function ms_update_user_role(PDO $pdo, int $userId, string $role): void
{
    $role = in_array($role, ['client', 'staff', 'admin'], true) ? $role : 'client';
    $stmt = $pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
    $stmt->execute([
        ':role' => $role,
        ':id' => $userId,
    ]);
}

function ms_admin_count_users_by_role(PDO $pdo, string $role): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE role = :role');
    $stmt->execute([':role' => $role]);

    return (int) $stmt->fetchColumn();
}

function ms_admin_update_user(
    PDO $pdo,
    int $userId,
    string $name,
    string $email,
    string $role,
    string $phone = '',
    ?string $password = null
): array {
    $name = trim($name);
    $email = strtolower(trim($email));
    $phone = trim($phone);
    $role = in_array($role, ['client', 'staff', 'admin'], true) ? $role : 'client';
    $password = $password !== null ? trim($password) : '';

    if ($name === '') {
        throw new RuntimeException('Name is required.');
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Please enter a valid email address.');
    }

    $current = ms_user_by_id($pdo, $userId);
    if ($current === null) {
        throw new RuntimeException('User not found.');
    }

    $existing = ms_user_by_email($pdo, $email);
    if ($existing !== null && (int) $existing['id'] !== $userId) {
        throw new RuntimeException('That email address is already in use.');
    }

    if ($password !== '' && strlen($password) < 8) {
        throw new RuntimeException('Password must be at least 8 characters long.');
    }

    $sql = <<<SQL
UPDATE users
SET name = :name,
    email = :email,
    phone = :phone,
    role = :role
SQL;
    $params = [
        ':name' => $name,
        ':email' => $email,
        ':phone' => $phone,
        ':role' => $role,
        ':id' => $userId,
    ];

    if ($password !== '') {
        $sql .= ', password_hash = :password_hash';
        $params[':password_hash'] = password_hash($password, PASSWORD_DEFAULT);
    }

    $sql .= ' WHERE id = :id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return ms_user_by_id($pdo, $userId);
}

function ms_admin_delete_user(PDO $pdo, int $userId, int $actingAdminId): void
{
    if ($userId <= 0) {
        throw new RuntimeException('User not found.');
    }

    if ($userId === $actingAdminId) {
        throw new RuntimeException('You cannot delete your own account while signed in.');
    }

    $target = ms_user_by_id($pdo, $userId);
    if ($target === null) {
        throw new RuntimeException('User not found.');
    }

    if ((string) ($target['role'] ?? '') === 'admin' && ms_admin_count_users_by_role($pdo, 'admin') <= 1) {
        throw new RuntimeException('You cannot delete the last administrator account.');
    }

    $avatarPath = trim((string) ($target['avatar_path'] ?? ''));
    if ($avatarPath !== '') {
        ms_delete_avatar_file($avatarPath);
    }

    $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
    $stmt->execute([':id' => $userId]);
}

function ms_create_or_update_availability(PDO $pdo, int $staffId, int $weekday, string $startTime, string $endTime, int $active = 1): int
{
    return ms_upsert_availability($pdo, $staffId, $weekday, $startTime, $endTime, $active);
}

function ms_availability_rows(PDO $pdo): array
{
    $sql = <<<SQL
SELECT a.*, staff.name AS staff_name
FROM availability a
JOIN users staff ON staff.id = a.staff_id
ORDER BY staff.name ASC, a.weekday ASC, a.start_time ASC
SQL;

    return $pdo->query($sql)->fetchAll();
}

function ms_toggle_service(PDO $pdo, int $serviceId, int $active): void
{
    $stmt = $pdo->prepare('UPDATE services SET active = :active, updated_at = :updated_at WHERE id = :id');
    $stmt->execute([
        ':active' => $active ? 1 : 0,
        ':updated_at' => ms_datetime_string(ms_now()),
        ':id' => $serviceId,
    ]);
}

function ms_upcoming_slots(PDO $pdo, int $serviceId, int $daysAhead = 7, ?int $preferredStaffId = null): array
{
    $slots = [];
    $today = ms_now();
    for ($offset = 0; $offset < $daysAhead; $offset++) {
        $date = $today->modify('+' . $offset . ' day')->format('Y-m-d');
        foreach (ms_generate_slots($pdo, $serviceId, $date, $preferredStaffId) as $slot) {
            $slots[] = $slot;
        }
    }

    return $slots;
}
