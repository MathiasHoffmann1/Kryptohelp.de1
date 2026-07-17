<?php
declare(strict_types=1);

// Update these values after uploading to your hosting account.
// In most cPanel/phpMyAdmin setups the host is "localhost".
const DB_HOST = 'localhost';
const DB_NAME = 'cryptovault';
const DB_USER = 'YOUR_DATABASE_USER';
const DB_PASS = 'YOUR_DATABASE_PASSWORD';
const DB_CHARSET = 'utf8mb4';

// Set this on the server. Generate with:
// php -r "echo password_hash('your-new-admin-password', PASSWORD_DEFAULT), PHP_EOL;"
const ADMIN_PASSWORD_HASH = '';

function db(): PDO
{
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    return new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}

function json_response(array $payload, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

function json_value($value): string
{
    return json_encode($value, JSON_UNESCAPED_SLASHES);
}

function json_read(?string $value, $fallback = null)
{
    if ($value === null || $value === '') return $fallback;
    $decoded = json_decode($value, true);
    return json_last_error() === JSON_ERROR_NONE ? $decoded : $fallback;
}

function cryptovault_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;

    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function cryptovault_admin_password_ok(string $password): bool
{
    $hash = trim((string)(getenv('CRYPTOVAULT_ADMIN_PASSWORD_HASH') ?: ADMIN_PASSWORD_HASH));
    if ($hash !== '') {
        return password_verify($password, $hash);
    }

    $plain = (string)(getenv('CRYPTOVAULT_ADMIN_PASSWORD') ?: '');
    return $plain !== '' && hash_equals($plain, $password);
}

function cryptovault_is_admin_session(): bool
{
    cryptovault_start_session();
    return !empty($_SESSION['cryptovault_admin']);
}

function cryptovault_require_admin(): void
{
    if (!cryptovault_is_admin_session()) {
        json_response(['ok' => false, 'error' => 'Admin authentication required'], 403);
    }
}

function cryptovault_current_user_id(): string
{
    cryptovault_start_session();
    return trim((string)($_SESSION['cryptovault_user_id'] ?? ''));
}

function cryptovault_require_user(): string
{
    $userId = cryptovault_current_user_id();
    if ($userId === '') {
        json_response(['ok' => false, 'error' => 'User authentication required'], 401);
    }
    return $userId;
}

function cryptovault_set_user_session(string $userId): void
{
    cryptovault_start_session();
    session_regenerate_id(true);
    $_SESSION['cryptovault_user_id'] = $userId;
    unset($_SESSION['cryptovault_admin']);
}

function cryptovault_set_admin_session(): void
{
    cryptovault_start_session();
    session_regenerate_id(true);
    $_SESSION['cryptovault_admin'] = true;
    unset($_SESSION['cryptovault_user_id']);
}

function cryptovault_clear_session(): void
{
    cryptovault_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
    }
    session_destroy();
}
