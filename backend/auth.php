<?php
declare(strict_types=1);

require_once __DIR__ . '/http.php';

function start_secure_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $sameSite = getenv('SESSION_SAMESITE') ?: 'Lax';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.cookie_httponly', '1');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => $sameSite,
    ]);

    session_start();
}

function ensure_csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function require_csrf_token(): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        error_response('Invalid CSRF token', 403);
    }
}

function is_authenticated(): bool
{
    return !empty($_SESSION['auth']) && $_SESSION['auth'] === true;
}

function require_authenticated(): void
{
    if (!is_authenticated()) {
        error_response('Unauthorized', 401);
    }
}

/**
 * @return 'student'|'teacher'|'admin'|null
 */
function current_user_role(): ?string
{
    $role = $_SESSION['user_role'] ?? null;
    if (!is_string($role) || $role === '') {
        if (!empty($_SESSION['admin']) && $_SESSION['admin'] === true) {
            return 'admin';
        }
        return null;
    }

    if (!in_array($role, ['student', 'teacher', 'admin'], true)) {
        return null;
    }
    return $role;
}

function require_role(string ...$roles): void
{
    require_authenticated();
    $role = current_user_role();
    if ($role === null || !in_array($role, $roles, true)) {
        error_response('Forbidden', 403);
    }
}

function require_admin(): void
{
    require_role('admin');
}

function current_user_id(): ?int
{
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id) || $id <= 0) {
        return null;
    }
    return $id;
}

function current_user_email(): ?string
{
    $email = $_SESSION['user_email'] ?? null;
    if (!is_string($email) || $email === '') {
        return null;
    }
    return $email;
}

function current_user_first_name(): ?string
{
    $firstName = $_SESSION['user_first_name'] ?? null;
    if (!is_string($firstName) || $firstName === '') {
        return null;
    }
    return $firstName;
}

function current_user_last_name(): ?string
{
    $lastName = $_SESSION['user_last_name'] ?? null;
    if (!is_string($lastName) || $lastName === '') {
        return null;
    }
    return $lastName;
}

function current_user_email_verified(): bool
{
    return !empty($_SESSION['user_email_verified']) && $_SESSION['user_email_verified'] === true;
}

function login_as_admin(int $adminId, string $username): void
{
    $_SESSION['auth'] = true;
    $_SESSION['user_role'] = 'admin';
    $_SESSION['user_id'] = $adminId;
    $_SESSION['user_username'] = $username;
    $_SESSION['admin'] = true;
    $_SESSION['admin_id'] = $adminId;
    $_SESSION['admin_username'] = $username;
}

function login_as_user(array $user): void
{
    $role = (string)($user['role'] ?? '');
    if (!in_array($role, ['student', 'teacher'], true)) {
        error_response('Invalid user role', 500);
    }

    $_SESSION['auth'] = true;
    $_SESSION['user_role'] = $role;
    $_SESSION['user_id'] = (int)($user['id'] ?? 0);
    $_SESSION['user_email'] = (string)($user['email'] ?? '');
    $_SESSION['user_first_name'] = (string)($user['first_name'] ?? '');
    $_SESSION['user_last_name'] = (string)($user['last_name'] ?? '');
    $_SESSION['user_email_verified'] = !empty($user['email_verified_at']);
}

function current_admin_id(): ?int
{
    if (current_user_role() !== 'admin') {
        return null;
    }

    $id = $_SESSION['user_id'] ?? ($_SESSION['admin_id'] ?? null);
    if (!is_int($id) || $id <= 0) {
        return null;
    }
    return $id;
}

start_secure_session();
