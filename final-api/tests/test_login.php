<?php
declare(strict_types=1);

// Tests for the login API (#4). Run from final-api: php tests/test_login.php
require __DIR__ . '/lib.php';

reset_db();
start_server();
$api = '/app/controller/login.php';
$u1 = add_user('user1@example.com', 'Passw0rd1', 1, 'Nguyễn Văn An');
$u2 = add_user('user2@example.com', 'Passw0rd2', 1, 'Trần Thị Hoa');
add_user('pending@example.com', 'Passw0rd3', 0);
add_user('locked@example.com', 'Passw0rd4', 2);
add_admin('admin001', 'admin123');
add_admin('admin002', 'admin123', 0);
// An admin whose login_id is also a user email: users must win (step 1).
add_admin('user1@example.com', 'adminpass');

$login = fn (string $client, mixed $id, mixed $pw) => http($client, 'POST', $api, ['login_id' => $id, 'password' => $pw]);

echo "Validation (server side)\n";
[$code, $json] = $login('v', '', '');
check($code === 422 && $json['errors']['login_id'] === 'Hãy nhập login id' && $json['errors']['password'] === 'Hãy nhập password', 'empty fields', $json);
[$code, $json] = $login('v', 'abc', '12345');
check($code === 422 && $json['errors']['login_id'] === 'Hãy nhập login id tối thiểu 4 ký tự' && $json['errors']['password'] === 'Hãy nhập mật khẩu tối thiểu 6 ký tự', 'too short', $json);
[$code, $json] = $login('v', ['x'], 123456);
check($code === 422 && isset($json['errors']['login_id'], $json['errors']['password']), 'non-string values rejected', $json);
check_response(http('v', 'POST', $api, 'login_id=user1@example.com', ['Content-Type: application/x-www-form-urlencoded']), 415, null, 'non-JSON body -> 415');

echo "Wrong credentials: one message, no hint about which table\n";
$wrong = 'Tài khoản hoặc mật khẩu không đúng.';
check_response($login('w', 'user1@example.com', 'wrongpass1'), 401, $wrong, 'user, wrong password');
check_response($login('w', 'nobody@example.com', 'whatever1'), 401, $wrong, 'unknown login');
check_response($login('w', 'admin001', 'wrongpass'), 401, $wrong, 'admin, wrong password');
check_response($login('w', 'admin002', 'admin123'), 401, $wrong, 'admin with actived_flag = 0');
check_response($login('w', 'user1@example.com', 'adminpass'), 401, $wrong, 'users checked first: admin password of same login_id does not work');
check_response($login('w', str_repeat('a', 300), 'whatever1'), 401, $wrong, 'very long login id');
check_response(http('w', 'GET', $api), 401, null, 'failed logins leave no session');

echo "User status\n";
check_response($login('s', 'pending@example.com', 'Passw0rd3'), 403, 'Tài khoản chưa được kích hoạt. Vui lòng kiểm tra email.', 'status 0');
check_response($login('s', 'locked@example.com', 'Passw0rd4'), 403, 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.', 'status 2');
check_response($login('s', 'pending@example.com', 'wrongpass1'), 401, $wrong, 'status 0 + wrong password -> generic message');

echo "User login\n";
[$code, $json] = $login('u1', ' user1@example.com ', 'Passw0rd1');
check($code === 200 && $json['data']['role'] === 'user' && $json['data']['id'] === $u1 && $json['data']['name'] === 'Nguyễn Văn An', 'logs in as user', $json);
check(!isset($json['data']['password']), 'password hash never returned');
$lastLogin = test_pdo()->query('SELECT last_login FROM users WHERE id = ' . $u1)->fetchColumn();
check($lastLogin !== null && abs(strtotime($lastLogin) - time()) < 60, 'last_login updated', $lastLogin);
[$code, $json] = http('u1', 'GET', $api);
check($code === 200 && $json['data']['email'] === 'user1@example.com' && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $json['data']['login_at']), 'GET returns the logged-in user (name, avatar, login_at)', $json);

echo "Session id changes on login (session fixation)\n";
http('fix', 'GET', $api);
$jar = sys_get_temp_dir() . '/crm_jar_' . getmypid() . '_fix';
file_put_contents($jar, "127.0.0.1\tFALSE\t/\tFALSE\t0\tCRM_SESSID\tattackerchosenid123456\n");
$login('fix', 'user2@example.com', 'Passw0rd2');
check(!str_contains((string) file_get_contents($jar), 'attackerchosenid123456'), 'session id regenerated');

echo "Admin login\n";
[$code, $json] = $login('ad', 'admin001', 'admin123');
check($code === 200 && $json['data']['role'] === 'admin' && $json['data']['login_id'] === 'admin001', 'logs in as admin', $json);
[$code, $json] = http('ad', 'GET', $api);
check($code === 200 && $json['data']['role'] === 'admin', 'GET returns the admin');

echo "Lock while logged in\n";
$login('u2', 'user2@example.com', 'Passw0rd2');
test_pdo()->exec('UPDATE users SET status = 2 WHERE id = ' . $u2);
check_response(http('u2', 'GET', $api), 401, null, 'locked user is logged out on the next request');
check_response($login('u2', 'user2@example.com', 'Passw0rd2'), 403, 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.', 'and cannot log in again');

echo "Logout\n";
check_response(http('u1', 'DELETE', $api), 200, 'Đã đăng xuất.', 'user logout');
check_response(http('u1', 'GET', $api), 401, null, 'user session removed');
check_response(http('ad', 'DELETE', $api), 200, 'Đã đăng xuất.', 'admin logout');
check_response(http('ad', 'GET', $api), 401, null, 'admin session removed');
check_response(http('anon', 'DELETE', $api), 200, null, 'logout without session is harmless');
check_response(http('anon', 'PUT', $api, []), 405, null, 'PUT -> 405');

finish();
