<?php
declare(strict_types=1);

// Tests for No4 Kích hoạt email (#9): app/controller/activate.php.
// Run from final-api: php tests/test_activate.php   (needs MySQL, see README "Kiểm thử tự động")
require __DIR__ . '/lib.php';

const ACTIVATE = '/app/controller/activate.php';
const MSG_OK = 'Kích hoạt tài khoản thành công. Bạn có thể đăng nhập.';
const MSG_INVALID = 'Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng.';
const MSG_EXPIRED = 'Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại.';

// Test-only endpoint: log in as a user id, then call require_user() (reads users.status again).
$probe = <<<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/common/auth.php';
api_init();
login_session('user', ['id' => (int) $_GET['id'], 'email' => 'x', 'name' => 'x', 'avatar' => '']);
require_user();
json_response(true, 'ok');
PHP;

/**
 * Add a not-yet-activated user the same way register.php does. $expiresIn: e.g. '+24 HOUR', '-1 SECOND'.
 */
function add_pending_user(string $email, string $expiresIn = '+24 HOUR'): array
{
    $token = bin2hex(random_bytes(32));
    [$sign, $amount] = [$expiresIn[0], substr($expiresIn, 1)];
    $statement = test_pdo()->prepare(
        "INSERT INTO users (email, password, name, status, activation_token, token_expired, created) "
        . "VALUES (?, ?, 'Pending', 0, ?, NOW() $sign INTERVAL $amount, NOW())"
    );
    $statement->execute([$email, password_hash('abc12345', PASSWORD_DEFAULT), $token]);
    return ['id' => (int) test_pdo()->lastInsertId(), 'token' => $token];
}

function user_by_id(int $id): ?array
{
    $statement = test_pdo()->prepare('SELECT status, activation_token, token_expired FROM users WHERE id = ?');
    $statement->execute([$id]);
    $row = $statement->fetch();
    return $row === false ? null : $row;
}

function result_of(array $response): ?string
{
    return is_array($response[1]) ? ($response[1]['data']['result'] ?? $response[1]['errors']['result'] ?? null) : null;
}

reset_db();
start_server([], ['tests_probe/user_probe.php' => $probe]);

echo "Success (case 1)\n";
$a = add_pending_user('a@example.com');
check_response(http('a', 'GET', '/tests_probe/user_probe.php?id=' . $a['id']), 401, null, 'before activation: user session is rejected (status = 0)');
$r = http('a', 'POST', ACTIVATE, ['token' => $a['token']]);
check_response($r, 200, MSG_OK, 'first click activates');
check(result_of($r) === 'success', 'data.result = success (UI shows the Login link)', $r);
$row = user_by_id($a['id']);
check((int) $row['status'] === 1 && $row['activation_token'] === '' && $row['token_expired'] === null, 'status = 1, token = "", token_expired = NULL', $row);
check_response(http('a', 'GET', '/tests_probe/user_probe.php?id=' . $a['id']), 200, null, 'after activation: user session is accepted');

echo "Invalid (case 2)\n";
$r = http('a', 'POST', ACTIVATE, ['token' => $a['token']]);
check_response($r, 400, MSG_INVALID, 'second click -> invalid / already used');
check(result_of($r) === 'invalid', 'data.result = invalid', $r);
check_response(http('a', 'POST', ACTIVATE, '{}', ['Content-Type: application/json']), 400, MSG_INVALID, 'no token');
check_response(http('a', 'POST', ACTIVATE, ['token' => '']), 400, MSG_INVALID, 'empty token');
check_response(http('a', 'POST', ACTIVATE, ['token' => str_repeat('0', 64)]), 400, MSG_INVALID, 'wrong token');
check_response(http('a', 'POST', ACTIVATE, ['token' => "' OR '1'='1"]), 400, MSG_INVALID, 'SQL injection attempt');
check_response(http('a', 'POST', ACTIVATE, ['token' => ['x']]), 400, MSG_INVALID, 'token as array');
$b = add_pending_user('b@example.com');
check_response(http('a', 'POST', ACTIVATE, ['token' => strtoupper($b['token'])]), 400, MSG_INVALID, 'token is case-sensitive');
test_pdo()->prepare('DELETE FROM users WHERE id = ?')->execute([$b['id']]);
check_response(http('a', 'POST', ACTIVATE, ['token' => $b['token']]), 400, MSG_INVALID, 'account deleted by batch -> invalid');
$c = add_pending_user('c@example.com');
test_pdo()->prepare('UPDATE users SET status = 2 WHERE id = ?')->execute([$c['id']]);
check_response(http('a', 'POST', ACTIVATE, ['token' => $c['token']]), 400, MSG_INVALID, 'locked account (status = 2) is not activated');
check((int) user_by_id($c['id'])['status'] === 2, 'locked account stays locked');

echo "Expired (case 3)\n";
$d = add_pending_user('d@example.com', '-1 SECOND');
$r = http('a', 'POST', ACTIVATE, ['token' => $d['token']]);
check_response($r, 410, MSG_EXPIRED, 'token_expired in the past -> expired');
check(result_of($r) === 'expired', 'data.result = expired (UI shows the Register link)', $r);
check((int) user_by_id($d['id'])['status'] === 0, 'expired account is not activated');
$e = add_pending_user('e@example.com');
test_pdo()->prepare('UPDATE users SET token_expired = NOW() - INTERVAL 25 HOUR WHERE id = ?')->execute([$e['id']]);
check_response(http('a', 'POST', ACTIVATE, ['token' => $e['token']]), 410, MSG_EXPIRED, 'token_expired moved back more than 24h -> expired');
$f = add_pending_user('f@example.com', '+1 MINUTE');
check_response(http('a', 'POST', ACTIVATE, ['token' => $f['token']]), 200, MSG_OK, 'still 1 minute left -> success');

echo "Request rules\n";
$g = add_pending_user('g@example.com');
check_response(http('a', 'GET', ACTIVATE . '?token=' . $g['token']), 405, null, 'GET does not activate (mail link scanners)');
check((int) user_by_id($g['id'])['status'] === 0, 'still not activated after GET');
check_response(http('a', 'POST', ACTIVATE, 'token=' . $g['token'], ['Content-Type: application/x-www-form-urlencoded']), 415, null, 'form body rejected, JSON only');

echo "Two clicks at the same time\n";
$h = add_pending_user('h@example.com');
$multi = curl_multi_init();
$handles = [];
for ($i = 0; $i < 5; $i++) {
    $ch = curl_init('http://127.0.0.1:' . TEST_PORT . ACTIVATE);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['token' => $h['token']]),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
    ]);
    curl_multi_add_handle($multi, $ch);
    $handles[] = $ch;
}
do {
    curl_multi_exec($multi, $running);
    curl_multi_select($multi);
} while ($running > 0);
$codes = array_map(fn ($ch) => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $handles);
sort($codes);
check(count(array_filter($codes, fn ($c) => $c === 200)) === 1 && count(array_filter($codes, fn ($c) => $c === 400)) === 4, 'only one succeeds', $codes);

forget_client('a');
finish();
