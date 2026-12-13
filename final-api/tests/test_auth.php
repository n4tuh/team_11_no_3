<?php
declare(strict_types=1);

// Tests for app/common/auth.php (#3). Run from final-api: php tests/test_auth.php
require __DIR__ . '/lib.php';
require_once dirname(__DIR__) . '/app/common/auth.php';

// Test-only endpoints: log in without the login API, then call user / admin APIs.
$probe = <<<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/common/auth.php';
api_init();
$action = $_GET['action'] ?? '';
if ($action === 'login_user') {
    login_session('user', ['id' => (int) $_GET['id'], 'email' => 'x', 'name' => 'x', 'avatar' => '']);
    json_response(true, 'ok');
}
if ($action === 'login_admin') {
    login_session('admin', ['id' => 1, 'login_id' => 'admin001']);
    json_response(true, 'ok');
}
if ($action === 'user') {
    $user = require_user();
    json_response(true, 'ok', ['uid' => current_user_id(), 'role' => $user['role']]);
}
if ($action === 'admin') {
    $admin = require_admin();
    json_response(true, 'ok', ['role' => $admin['role']]);
}
if ($action === 'uid_without_login') {
    start_session();
    json_response(true, 'ok', ['uid' => current_user_id()]);
}
PHP;

reset_db();
start_server([], ['tests_probe/auth_probe.php' => $probe]);
$u1 = add_user('user1@example.com', 'Passw0rd1');
$u2 = add_user('user2@example.com', 'Passw0rd2');
$p = '/tests_probe/auth_probe.php?action=';

echo "Not logged in\n";
check_response(http('anon', 'GET', $p . 'user'), 401, 'Vui lòng đăng nhập.', 'user API without login -> 401');
check_response(http('anon', 'GET', $p . 'admin'), 401, 'Vui lòng đăng nhập.', 'admin API without login -> 401');
check_response(http('anon', 'GET', $p . 'uid_without_login'), 401, null, 'current_user_id() without login -> 401');

echo "User session\n";
http('u1', 'GET', $p . 'login_user&id=' . $u1);
[$code, $json] = http('u1', 'GET', $p . 'user&user_id=' . $u2);
check($code === 200 && $json['data']['uid'] === $u1, 'current_user_id() comes from the session, not the URL', $json);
check($json['data']['role'] === 'user', 'session role = user');
check_response(http('u1', 'GET', $p . 'admin'), 403, null, 'user calls admin API -> 403');

echo "Admin session\n";
http('ad', 'GET', $p . 'login_admin');
check_response(http('ad', 'GET', $p . 'admin'), 200, null, 'admin calls admin API -> 200');
check_response(http('ad', 'GET', $p . 'user'), 403, null, 'admin calls user API -> 403');

echo "One role per session\n";
http('both', 'GET', $p . 'login_admin');
http('both', 'GET', $p . 'login_user&id=' . $u2);
check_response(http('both', 'GET', $p . 'admin'), 403, null, 'logging in as user drops the admin role');

echo "Status re-read on every request\n";
http('u2', 'GET', $p . 'login_user&id=' . $u2);
check_response(http('u2', 'GET', $p . 'user'), 200, null, 'active user -> 200');
test_pdo()->exec('UPDATE users SET status = 2 WHERE id = ' . $u2);
check_response(http('u2', 'GET', $p . 'user'), 401, 'Phiên đăng nhập đã hết hiệu lực. Vui lòng đăng nhập lại.', 'locked user -> 401 on next request');
test_pdo()->exec('UPDATE users SET status = 1 WHERE id = ' . $u2);
check_response(http('u2', 'GET', $p . 'user'), 401, 'Vui lòng đăng nhập.', 'session stays destroyed after unlock (must log in again)');
http('u1', 'GET', $p . 'login_user&id=' . $u1);
test_pdo()->exec('DELETE FROM users WHERE id = ' . $u1);
check_response(http('u1', 'GET', $p . 'user'), 401, null, 'deleted user -> 401');

echo "password_rule_error()\n";
check(password_rule_error('abc12') === 'Mật khẩu từ 8 đến 32 ký tự.', 'too short');
check(password_rule_error(str_repeat('a1', 17)) === 'Mật khẩu từ 8 đến 32 ký tự.', 'too long (34)');
check(password_rule_error('abcdefgh') === 'Mật khẩu phải có cả chữ và số.', 'letters only');
check(password_rule_error('12345678') === 'Mật khẩu phải có cả chữ và số.', 'digits only');
check(password_rule_error('mậtkhẩu1') === null, 'Vietnamese letters + digit ok');
check(password_rule_error(str_repeat('a1', 16)) === null, '32 chars ok');

finish();
