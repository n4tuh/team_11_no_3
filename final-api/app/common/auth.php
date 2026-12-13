<?php
declare(strict_types=1);

// Shared permission checks for every API. Usage at the top of a controller:
//
//   require_once __DIR__ . '/../common/auth.php';
//   api_init();
//   $user = require_user();          // 401 if not logged in / locked, 403 if admin session
//   $uid = current_user_id();        // always from the session, never from $_GET / body
//   ... WHERE id = :id AND user_id = :uid
//
// Admin APIs call require_admin() instead (403 for a user session).

require_once __DIR__ . '/api.php';
require_once __DIR__ . '/db.php';

/**
 * Start the PHP session once per request with safe cookie settings.
 */
function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name('CRM_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => ($_SERVER['HTTPS'] ?? '') === 'on',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

/**
 * Require a logged-in user. users.status is read again from the DB on every
 * request: a locked, deleted or not-yet-activated account loses its session
 * immediately. Returns $_SESSION['user'] (id, email, name, avatar, role, login_at).
 */
function require_user(): array
{
    start_session();
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        if (isset($_SESSION['admin'])) {
            throw new ApiException(403, 'Bạn không có quyền truy cập chức năng này.');
        }
        throw new ApiException(401, 'Vui lòng đăng nhập.');
    }

    $statement = db()->prepare('SELECT status FROM users WHERE id = :id');
    $statement->execute(['id' => $user['id']]);
    $status = $statement->fetchColumn();
    if ($status === false || (int) $status !== 1) {
        destroy_session();
        throw new ApiException(401, 'Phiên đăng nhập đã hết hiệu lực. Vui lòng đăng nhập lại.');
    }
    return $user;
}

/**
 * Require a logged-in admin. A user session is rejected with 403.
 * Returns $_SESSION['admin'] (id, login_id, role, login_at).
 */
function require_admin(): array
{
    start_session();
    $admin = $_SESSION['admin'] ?? null;
    if (!is_array($admin)) {
        if (isset($_SESSION['user'])) {
            throw new ApiException(403, 'Bạn không có quyền truy cập chức năng này.');
        }
        throw new ApiException(401, 'Vui lòng đăng nhập.');
    }
    return $admin;
}

/**
 * The id of the logged-in user, taken from the session only.
 * Call require_user() first in the same request.
 */
function current_user_id(): int
{
    $user = $_SESSION['user'] ?? null;
    if (!is_array($user)) {
        throw new ApiException(401, 'Vui lòng đăng nhập.');
    }
    return (int) $user['id'];
}

/**
 * Save a successful login. Only one role is kept per session.
 * $role is 'user' or 'admin'; $data holds the public fields to keep.
 */
function login_session(string $role, array $data): array
{
    start_session();
    session_regenerate_id(true);
    unset($_SESSION['user'], $_SESSION['admin']);
    $data['role'] = $role;
    $data['login_at'] = date('Y-m-d H:i:s');
    $_SESSION[$role] = $data;
    return $data;
}

/**
 * Log out completely and remove the session cookie.
 */
function destroy_session(): void
{
    start_session();
    $_SESSION = [];
    $params = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 3600,
        'path' => $params['path'],
        'httponly' => $params['httponly'],
        'samesite' => $params['samesite'],
        'secure' => $params['secure'],
    ]);
    session_destroy();
}

/**
 * Shared password rule for register (No3) and profile (No5):
 * 8 to 32 characters with at least one letter and one digit.
 * Returns the spec error message, or null when the password is valid.
 */
function password_rule_error(string $password): ?string
{
    $length = mb_strlen($password, 'UTF-8');
    if ($length < 8 || $length > 32) {
        return 'Mật khẩu từ 8 đến 32 ký tự.';
    }
    if (!preg_match('/\p{L}/u', $password) || !preg_match('/\d/', $password)) {
        return 'Mật khẩu phải có cả chữ và số.';
    }
    return null;
}
