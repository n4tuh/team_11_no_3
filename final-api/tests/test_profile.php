<?php
declare(strict_types=1);

// Tests for No5 Hồ sơ (#10): app/controller/profile.php. Run from final-api: php tests/test_profile.php
require __DIR__ . '/lib.php';

// Test-only endpoint: log in without the login API and read back $_SESSION['user'].
$probe = <<<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/common/auth.php';
api_init();
$action = $_GET['action'] ?? '';
if ($action === 'login_user') {
    $st = db()->prepare('SELECT id, email, name, avatar FROM users WHERE id = :id');
    $st->execute(['id' => (int) $_GET['id']]);
    json_response(true, 'ok', login_session('user', $st->fetch()));
}
if ($action === 'login_admin') {
    login_session('admin', ['id' => 1, 'login_id' => 'admin001']);
    json_response(true, 'ok');
}
if ($action === 'session') {
    start_session();
    json_response(true, 'ok', $_SESSION['user'] ?? null);
}
PHP;

/** Multipart POST (name + optional avatar file) with the same cookie jar as http(). */
function post_form(string $client, string $path, array $fields, ?string $file = null, ?string $filename = null): array
{
    $jar = sys_get_temp_dir() . '/crm_jar_' . getmypid() . '_' . $client;
    if ($file !== null) {
        $fields['avatar'] = new CURLFile($file, 'application/octet-stream', $filename ?? basename($file));
    }
    $ch = curl_init('http://127.0.0.1:' . TEST_PORT . $path);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $fields,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
    ]);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$status, json_decode((string) $raw, true) ?? $raw];
}

function session_id_of(string $client): ?string
{
    $jar = @file_get_contents(sys_get_temp_dir() . '/crm_jar_' . getmypid() . '_' . $client);
    return $jar !== false && preg_match('/CRM_SESSID\s+(\S+)/', $jar, $m) ? $m[1] : null;
}

function field_error(array $response, string $field): ?string
{
    return is_array($response[1]) ? ($response[1]['errors'][$field] ?? null) : null;
}

// Test images
$tmp = sys_get_temp_dir() . '/crm_profile_img_' . getmypid();
@mkdir($tmp);
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg($tmp)));
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
$gif = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
file_put_contents("$tmp/a.png", $png);
file_put_contents("$tmp/b.gif", $gif);
file_put_contents("$tmp/evil.jpg", '<?php echo "pwned";');
file_put_contents("$tmp/big.png", $png . str_repeat("\0", 2 * 1024 * 1024));

reset_db();
$root = start_server([], ['tests_probe/profile_probe.php' => $probe]);
$avatarDir = $root . '/web/avatar';
$u1 = add_user('user1@example.com', 'Passw0rd1', 1, 'User One');
$u2 = add_user('user2@example.com', 'Passw0rd2', 1, 'User Two');
$P = '/app/controller/profile.php';
$probeUrl = '/tests_probe/profile_probe.php?action=';
$avatarOf = fn (int $id) => (string) test_pdo()->query('SELECT avatar FROM users WHERE id = ' . $id)->fetchColumn();

echo "Permissions\n";
check_response(http('anon', 'GET', $P), 401, 'Vui lòng đăng nhập.', 'GET without login -> 401');
check_response(post_form('anon', $P, ['name' => 'X']), 401, null, 'POST without login -> 401');
check_response(http('anon', 'PUT', $P . '?action=password', []), 401, null, 'PUT password without login -> 401');
http('ad', 'GET', $probeUrl . 'login_admin');
check_response(http('ad', 'GET', $P), 403, null, 'admin session -> 403');

http('u1', 'GET', $probeUrl . 'login_user&id=' . $u1);
http('u2', 'GET', $probeUrl . 'login_user&id=' . $u2);

echo "View\n";
[$code, $json] = http('u1', 'GET', $P);
check($code === 200 && $json['data']['email'] === 'user1@example.com' && $json['data']['name'] === 'User One'
    && $json['data']['avatar_url'] === null && !isset($json['data']['password']), 'user 1 sees own profile, no password hash', $json);

echo "IDOR: id is never taken from the request\n";
check_response(http('u1', 'GET', $P . '?id=' . $u2), 400, null, 'GET ?id=<user 2> rejected');
check_response(post_form('u1', $P . '?id=' . $u2, ['name' => 'Hacked']), 400, null, 'POST ?id=<user 2> rejected');
check_response(post_form('u1', $P, ['name' => 'Hacked', 'id' => (string) $u2]), 400, null, 'POST body id=<user 2> rejected');
check_response(http('u1', 'PUT', $P . '?action=password&id=' . $u2, ['current_password' => 'Passw0rd2', 'new_password' => 'Hacked123', 'new_password_confirm' => 'Hacked123']), 400, null, 'PUT password ?id=<user 2> rejected');
[$code, $json] = http('u2', 'GET', $P);
check($json['data']['name'] === 'User Two', 'user 2 name unchanged', $json);
check(password_verify('Passw0rd2', (string) test_pdo()->query('SELECT password FROM users WHERE id = ' . $u2)->fetchColumn()), 'user 2 password unchanged');

echo "Update name\n";
check(field_error(post_form('u1', $P, ['name' => '   ']), 'name') === 'Hãy nhập tên hiển thị.', 'blank name');
check(field_error(post_form('u1', $P, []), 'name') === 'Hãy nhập tên hiển thị.', 'missing name');
check(field_error(post_form('u1', $P, ['name' => str_repeat('a', 51)]), 'name') === 'Không nhập quá 50 ký tự.', '51 chars');
$r = post_form('u1', $P, ['name' => str_repeat('Ễ', 50)]);
check_response($r, 200, 'Đã cập nhật hồ sơ.', '50 Vietnamese chars ok');
$r = post_form('u1', $P, ['name' => '  Nguyễn Văn A  ']);
check($r[0] === 200 && $r[1]['data']['name'] === 'Nguyễn Văn A', 'name trimmed and saved', $r);
[, $s] = http('u1', 'GET', $probeUrl . 'session');
check($s['data']['name'] === 'Nguyễn Văn A', '$_SESSION[user][name] updated for the header', $s);

echo "Avatar\n";
$r = post_form('u1', $P, ['name' => 'Nguyễn Văn A'], "$tmp/evil.jpg");
check(field_error($r, 'avatar') === 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.', 'PHP code renamed .jpg rejected', $r);
$r = post_form('u1', $P, ['name' => 'Nguyễn Văn A'], "$tmp/a.png", 'shell.php');
check(field_error($r, 'avatar') === 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.', 'real PNG named .php rejected', $r);
$r = post_form('u1', $P, ['name' => 'Nguyễn Văn A'], "$tmp/a.png", 'a.jpg');
check(field_error($r, 'avatar') === 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.', 'PNG content with .jpg extension rejected', $r);
$r = post_form('u1', $P, ['name' => 'Nguyễn Văn A'], "$tmp/big.png");
check(field_error($r, 'avatar') === 'Avatar không vượt quá 2MB.', 'file > 2MB rejected', $r);
$r = post_form('u1', $P, ['name' => ''], "$tmp/a.png");
check(field_error($r, 'name') !== null && glob("$avatarDir/*.png") === [], 'invalid name: avatar not saved', $r);
check($avatarOf($u1) === '', 'DB avatar still empty after rejected uploads');

$r = post_form('u1', $P, ['name' => 'Nguyễn Văn A'], "$tmp/a.png");
$first = $avatarOf($u1);
check($r[0] === 200 && $first !== '' && is_file("$avatarDir/$first") && $r[1]['data']['avatar_url'] === "/web/avatar/$first", 'PNG saved to web/avatar, DB holds file name', $r);
[$code, $body] = http('u1', 'GET', "/web/avatar/$first");
check($code === 200, 'avatar file is served');
[, $s] = http('u1', 'GET', $probeUrl . 'session');
check($s['data']['avatar'] === $first, '$_SESSION[user][avatar] updated for the header', $s);

$r = post_form('u1', $P, ['name' => 'Tên mới']);
check($r[0] === 200 && $avatarOf($u1) === $first && is_file("$avatarDir/$first"), 'no file chosen: old avatar kept', $r);

$r = post_form('u1', $P, ['name' => 'Tên mới'], "$tmp/b.gif");
$second = $avatarOf($u1);
check($r[0] === 200 && $second !== $first && is_file("$avatarDir/$second"), 'new GIF saved', $r);
check(!is_file("$avatarDir/$first"), 'old avatar file deleted');

$r = post_form('u2', $P, ['name' => 'User Two'], "$tmp/a.png");
$u2Avatar = $avatarOf($u2);
check($r[0] === 200 && $avatarOf($u1) === $second && is_file("$avatarDir/$second"), 'user 2 upload does not touch user 1 avatar', $r);

echo "Change password\n";
$pw = fn (array $b) => http('u1', 'PUT', $P . '?action=password', $b);
$r = http('u1', 'PUT', $P . '?action=password', '{}', ['Content-Type: application/json']);
check(field_error($r, 'current_password') === 'Hãy nhập mật khẩu hiện tại.'
    && field_error($r, 'new_password') === 'Hãy nhập mật khẩu mới.'
    && field_error($r, 'new_password_confirm') === 'Hãy nhập lại mật khẩu mới.', 'all empty', $r);
check(field_error($pw(['current_password' => 'wrong', 'new_password' => 'NewPass123', 'new_password_confirm' => 'NewPass123']), 'current_password') === 'Mật khẩu hiện tại không đúng.', 'wrong current password');
check(field_error($pw(['current_password' => 'Passw0rd1', 'new_password' => 'abc123', 'new_password_confirm' => 'abc123']), 'new_password') === 'Mật khẩu từ 8 đến 32 ký tự.', 'too short');
check(field_error($pw(['current_password' => 'Passw0rd1', 'new_password' => str_repeat('a1', 17), 'new_password_confirm' => str_repeat('a1', 17)]), 'new_password') === 'Mật khẩu từ 8 đến 32 ký tự.', 'too long');
check(field_error($pw(['current_password' => 'Passw0rd1', 'new_password' => 'abcdefgh', 'new_password_confirm' => 'abcdefgh']), 'new_password') === 'Mật khẩu phải có cả chữ và số.', 'letters only');
check(field_error($pw(['current_password' => 'Passw0rd1', 'new_password' => '12345678', 'new_password_confirm' => '12345678']), 'new_password') === 'Mật khẩu phải có cả chữ và số.', 'digits only');
check(field_error($pw(['current_password' => 'Passw0rd1', 'new_password' => 'Passw0rd1', 'new_password_confirm' => 'Passw0rd1']), 'new_password') === 'Mật khẩu mới phải khác mật khẩu hiện tại.', 'same as current');
check(field_error($pw(['current_password' => 'Passw0rd1', 'new_password' => 'NewPass123', 'new_password_confirm' => 'NewPass124']), 'new_password_confirm') === 'Mật khẩu nhập lại không khớp.', 'confirm mismatch');
check(field_error($pw(['current_password' => ['x'], 'new_password' => 5, 'new_password_confirm' => null]), 'current_password') === 'Hãy nhập mật khẩu hiện tại.', 'non-string values treated as empty');
check_response(http('u1', 'PUT', $P . '?action=password', 'not json', ['Content-Type: text/plain']), 415, null, 'non-JSON body -> 415');

$oldSid = session_id_of('u1');
check_response($pw(['current_password' => 'Passw0rd1', 'new_password' => 'Mật khẩu 123', 'new_password_confirm' => 'Mật khẩu 123']), 200, 'Đã đổi mật khẩu.', 'valid change -> 200');
$newSid = session_id_of('u1');
check($oldSid !== null && $newSid !== null && $oldSid !== $newSid, 'session id regenerated');
$hash = (string) test_pdo()->query('SELECT password FROM users WHERE id = ' . $u1)->fetchColumn();
check(password_verify('Mật khẩu 123', $hash) && !password_verify('Passw0rd1', $hash), 'new password works, old one does not');
check_response(http('u1', 'GET', $P), 200, null, 'still logged in with the new session id');
check_response(http('stale', 'GET', $P, null, ['Cookie: CRM_SESSID=' . $oldSid]), 401, null, 'old session id no longer valid');

echo "Locked during session\n";
test_pdo()->exec('UPDATE users SET status = 2 WHERE id = ' . $u2);
check_response(post_form('u2', $P, ['name' => 'Locked']), 401, null, 'locked user cannot update profile');
check((string) test_pdo()->query('SELECT name FROM users WHERE id = ' . $u2)->fetchColumn() === 'User Two', 'locked user name unchanged');

echo "Other methods\n";
check_response(http('u1', 'DELETE', $P), 405, null, 'DELETE -> 405');
check_response(http('u1', 'GET', $P . '?action=foo'), 400, null, 'unknown action -> 400');
finish();
