<?php
declare(strict_types=1);

// Kiểm thử API [Admin] Quản lý user (No2) qua HTTP thật: php -S + MySQL + session thật.
//
// Chạy (từ thư mục final-api, cần một DB RIÊNG có tên kết thúc bằng _test vì bảng sẽ bị xóa tạo lại):
//   TEST_DB_NAME=final_course_test TEST_DB_USER=root TEST_DB_PASS= php tests/test_admin_user.php
//
// Script chép final-api sang thư mục tạm, trỏ config.php vào DB test, thay mail.php bằng bản ghi thư
// ra tệp (để đọc mật khẩu trong email và giả lập gửi lỗi). Không đụng tới config.php hay DB thật.

if (PHP_SAPI !== 'cli') {
    exit(1);
}

$db = [
    'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
    'name' => getenv('TEST_DB_NAME') ?: 'final_course_test',
    'username' => getenv('TEST_DB_USER') ?: 'root',
    'password' => getenv('TEST_DB_PASS') ?: '',
];
if (!str_ends_with($db['name'], '_test')) {
    fwrite(STDERR, "TEST_DB_NAME phải kết thúc bằng _test (bảng sẽ bị xóa).\n");
    exit(1);
}

$source = dirname(__DIR__);
$work = sys_get_temp_dir() . '/admin_user_test_' . bin2hex(random_bytes(4));
$port = (int) (getenv('TEST_PORT') ?: random_int(20000, 40000));
$base = "http://127.0.0.1:$port";

// ---------- Chuẩn bị bản chép final-api ----------
copy_dir($source, $work, ['tests', 'config.php', 'web']);
if (!is_file("$work/app/common/auth.php")) {
    $stub = getenv('AUTH_STUB');
    if (!$stub || !is_file($stub)) {
        fwrite(STDERR, "Chưa có app/common/auth.php. Hãy merge nhánh auth hoặc đặt AUTH_STUB.\n");
        exit(1);
    }
    copy($stub, "$work/app/common/auth.php");
}
file_put_contents("$work/config.php", '<?php return ' . var_export(['db' => $db], true) . ';');
mkdir("$work/web/avatar", 0777, true);
mkdir("$work/mail");
mkdir("$work/sessions");
file_put_contents("$work/app/common/mail.php", <<<'PHP'
<?php
declare(strict_types=1);
// Bản thay thế mail.php khi kiểm thử: ghi thư ra tệp; có tệp mail/fail thì giả lập gửi lỗi.
function send_mail(string $to, string $subject, string $body): bool
{
    $dir = __DIR__ . '/../../mail';
    if (is_file($dir . '/fail')) {
        return false;
    }
    if (is_file($dir . '/throw')) {
        throw new RuntimeException('SMTP down, body was: ' . $body);
    }
    file_put_contents($dir . '/outbox.jsonl', json_encode(compact('to', 'subject', 'body'), JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
    return true;
}
PHP);
// Endpoint phụ chỉ có trong bản chép: dùng để kiểm tra user bị khóa thì bị đăng xuất ở request kế tiếp.
file_put_contents("$work/app/controller/zz_test_user_ping.php", <<<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
api_init();
$user = require_user();
json_response(true, 'pong', ['id' => (int) $user['id']]);
PHP);

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['name']),
    $db['username'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));

$errorLog = "$work/php_error.log";
$server = proc_open(
    [PHP_BINARY, '-d', "session.save_path=$work/sessions", '-d', "error_log=$errorLog", '-d', 'log_errors=1',
        '-S', "127.0.0.1:$port", '-t', $work],
    [0 => ['pipe', 'r'], 1 => ['file', "$work/server.out", 'a'], 2 => ['file', "$work/server.out", 'a']],
    $pipes,
    $work
);
register_shutdown_function(function () use ($server, $work) {
    proc_terminate($server);
    if (!getenv('KEEP_WORK')) {
        exec('rm -rf ' . escapeshellarg($work));
    }
});
for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $port) === false; $i++) {
    usleep(100000);
}

// ---------- Dữ liệu mẫu ----------
function seed(PDO $pdo): array
{
    $pdo->exec('DELETE FROM customers; DELETE FROM users; DELETE FROM admins;');
    $pdo->exec("INSERT INTO admins (id, login_id, password, actived_flag, created) VALUES (1, 'admin001', 'x', 1, NOW())");
    $hash = password_hash('oldpass123', PASSWORD_DEFAULT);
    $insert = $pdo->prepare(
        'INSERT INTO users (email, password, name, avatar, status, reset_requested, reset_requested_at, created)'
        . ' VALUES (:email, :password, :name, :avatar, :status, :reset, :reset_at, :created)'
    );
    $ids = [];
    // 25 user: created tăng dần theo i, nên danh sách đúng phải ra user25 trước.
    for ($i = 1; $i <= 25; $i++) {
        $status = $i % 3; // 0, 1, 2 xen kẽ
        $insert->execute([
            'email' => sprintf('user%02d@example.com', $i),
            'password' => $hash,
            'name' => $i === 7 ? 'Đặng Minh Lan' : ($i === 8 ? 'Giảm 50%_off' : "Người dùng $i"),
            'avatar' => $i === 4 ? 'avatar_4.png' : ($i === 10 ? '../config.php' : ''),
            'status' => $status,
            'reset' => in_array($i, [7, 13], true) ? 1 : 0,
            'reset_at' => in_array($i, [7, 13], true) ? date('Y-m-d H:i:s') : null,
            'created' => date('Y-m-d H:i:s', strtotime("2026-11-01 08:00:00 +$i hours")),
        ]);
        $ids[$i] = (int) $pdo->lastInsertId();
    }
    // user05 có khách hàng → không xóa được.
    $pdo->prepare("INSERT INTO customers (user_id, code, name, created) VALUES (:uid, 'KH00001', 'Khách A', NOW())")
        ->execute(['uid' => $ids[5]]);
    return $ids;
}

function make_session(string $work, array $data): string
{
    $id = bin2hex(random_bytes(16));
    $code = 'session_save_path(' . var_export("$work/sessions", true) . '); session_id(' . var_export($id, true)
        . '); session_name("CRM_SESSID"); session_start(); $_SESSION = ' . var_export($data, true) . '; session_write_close();';
    exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code), $out, $rc);
    if ($rc !== 0) {
        throw new RuntimeException('Không tạo được session');
    }
    return $id;
}

function http(string $method, string $url, ?string $session = null, mixed $json = null, array $headers = []): array
{
    $ch = curl_init($url);
    $h = $headers;
    if ($session !== null) {
        $h[] = 'Cookie: ' . 'CRM_SESSID=' . $session;
    }
    if ($json !== null) {
        $h[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($json) ? $json : json_encode($json));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $h,
        CURLOPT_PROXY => '',
        CURLOPT_NOPROXY => '*',
    ]);
    $raw = (string) curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    return ['status' => $status, 'body' => json_decode($raw, true), 'raw' => $raw];
}

$passed = 0;
$failed = 0;
function check(bool $ok, string $name, mixed $detail = null): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  ok   $name\n";
    } else {
        $failed++;
        echo "  FAIL $name" . ($detail !== null ? ' → ' . json_encode($detail, JSON_UNESCAPED_UNICODE) : '') . "\n";
    }
}
function user_row(PDO $pdo, int $id): ?array
{
    $st = $pdo->prepare('SELECT * FROM users WHERE id = :id');
    $st->execute(['id' => $id]);
    $row = $st->fetch();
    return $row === false ? null : $row;
}

$api = "$base/app/controller/admin_user.php";
$ids = seed($pdo);
$admin = make_session($work, ['admin' => ['id' => 1, 'login_id' => 'admin001', 'role' => 'admin']]);
$userSession = make_session($work, ['user' => ['id' => $ids[1], 'email' => 'user01@example.com', 'name' => 'Người dùng 1', 'avatar' => '', 'role' => 'user']]);

echo "Phân quyền\n";
$r = http('GET', $api);
check($r['status'] === 401, 'Chưa đăng nhập → 401', $r['status']);
$r = http('GET', $api, $userSession);
check($r['status'] === 403, 'Session user gọi API admin → 403', $r['status']);
foreach (['PUT', 'DELETE'] as $m) {
    $r = http($m, "$api?id={$ids[25]}", $userSession, $m === 'PUT' ? ['action' => 'lock'] : null);
    check($r['status'] === 403, "Session user $m → 403", $r['status']);
}
check(user_row($pdo, $ids[25]) !== null && (int) user_row($pdo, $ids[25])['status'] === 1, 'Session user không đổi được dữ liệu');
$r = http('DELETE', "$api?id={$ids[25]}");
check($r['status'] === 401 && user_row($pdo, $ids[25]) !== null, 'Chưa đăng nhập DELETE → 401, không xóa');
$r = http('GET', $api, $admin);
check($r['status'] === 200 && $r['body']['success'] === true, 'Admin → 200', $r['status']);
$r = http('GET', $api, $admin, null, ['Origin: http://evil.example']);
check($r['status'] === 403, 'Origin lạ → 403', $r['status']);
$r = http('POST', $api, $admin, ['action' => 'lock']);
check($r['status'] === 405, 'POST → 405', $r['status']);

echo "Danh sách / tìm kiếm\n";
$r = http('GET', $api, $admin);
$items = $r['body']['data']['items'];
check(count($items) === 10 && $r['body']['data']['pagination']['per_page'] === 10, 'Mặc định 10 dòng / trang');
check($r['body']['data']['pagination']['total'] === 25 && $r['body']['data']['pagination']['total_pages'] === 3, 'Tổng 25, 3 trang');
check($items[0]['email'] === 'user25@example.com' && $items[9]['email'] === 'user16@example.com', 'Sắp created giảm dần');
check(!array_key_exists('password', $items[0]) && !array_key_exists('activation_token', $items[0]), 'Không trả password / token');
$r = http('GET', "$api?per_page=20&page=2", $admin);
check(count($r['body']['data']['items']) === 5 && $r['body']['data']['items'][0]['email'] === 'user05@example.com', 'per_page=20 trang 2 còn 5 dòng');
foreach (['15', '0', '100', 'abc', '10.0'] as $bad) {
    $r = http('GET', "$api?per_page=$bad", $admin);
    check($r['status'] === 422, "per_page=$bad → 422", $r['status']);
}
$r = http('GET', "$api?page=99", $admin);
check($r['status'] === 200 && $r['body']['data']['pagination']['page'] === 3, 'Trang vượt quá → về trang cuối');
$r = http('GET', "$api?status=2&per_page=20", $admin);
$emails = array_column($r['body']['data']['items'], 'email');
check($r['body']['data']['pagination']['total'] === 8 && !array_filter($r['body']['data']['items'], fn($u) => $u['status'] !== 2), 'Lọc status=2 (8 user bị khóa)');
$r = http('GET', "$api?status=0", $admin);
check($r['body']['data']['pagination']['total'] === 8, 'Lọc status=0');
$r = http('GET', "$api?status=3", $admin);
check($r['status'] === 422, 'status=3 → 422', $r['status']);
$r = http('GET', "$api?q=" . rawurlencode('user1'), $admin);
check($r['body']['data']['pagination']['total'] === 10, 'Từ khóa theo email (user1x + user10..19)', $r['body']['data']['pagination']['total']);
$r = http('GET', "$api?q=" . rawurlencode('Minh Lan'), $admin);
check($r['body']['data']['pagination']['total'] === 1 && $r['body']['data']['items'][0]['email'] === 'user07@example.com', 'Từ khóa theo tên (tiếng Việt)');
$r = http('GET', "$api?q=" . rawurlencode('%'), $admin);
check($r['body']['data']['pagination']['total'] === 1, 'Ký tự % trong từ khóa là ký tự thường', $r['body']['data']['pagination']['total']);
$r = http('GET', "$api?q=" . rawurlencode("' OR 1=1 -- "), $admin);
check($r['status'] === 200 && $r['body']['data']['pagination']['total'] === 0, 'Từ khóa chứa SQL không có tác dụng');
$r = http('GET', "$api?reset_requested=1", $admin);
check($r['body']['data']['pagination']['total'] === 2, 'Lọc Yêu cầu reset');
$r = http('GET', "$api?reset_requested=1&status=1&q=lan", $admin);
check($r['body']['data']['pagination']['total'] === 1, 'Kết hợp 3 bộ lọc');

echo "Khóa / mở khóa\n";
// user25: status 1 (25 % 3 = 1); user24: status 0; user23: status 2.
$active = make_session($work, ['user' => ['id' => $ids[25], 'email' => 'user25@example.com', 'name' => 'x', 'avatar' => '', 'role' => 'user']]);
$r = http('GET', "$base/app/controller/zz_test_user_ping.php", $active);
check($r['status'] === 200, 'User 25 đang đăng nhập dùng được API', $r['status']);
$r = http('PUT', "$api?id={$ids[25]}", $admin, ['action' => 'lock']);
check($r['status'] === 200 && (int) user_row($pdo, $ids[25])['status'] === 2 && $r['body']['data']['status'] === 2, 'Khóa user hoạt động → status 2', $r['body']);
check($r['body']['message'] === 'Đã khóa tài khoản user25@example.com.', 'Thông báo khóa', $r['body']['message']);
$r = http('GET', "$base/app/controller/zz_test_user_ping.php", $active);
check($r['status'] === 401, 'User bị khóa bị đăng xuất ở request kế tiếp', $r['status']);
$r = http('GET', "$base/app/controller/zz_test_user_ping.php", $active);
check($r['status'] === 401, 'Session cũ không dùng lại được', $r['status']);
$r = http('PUT', "$api?id={$ids[25]}", $admin, ['action' => 'lock']);
check($r['status'] === 409, 'Khóa lần 2 (đã khóa) → 409', $r['status']);
$r = http('PUT', "$api?id={$ids[25]}", $admin, ['action' => 'unlock']);
check($r['status'] === 200 && (int) user_row($pdo, $ids[25])['status'] === 1, 'Mở khóa → status 1');
$r = http('PUT', "$api?id={$ids[25]}", $admin, ['action' => 'unlock']);
check($r['status'] === 409, 'Mở khóa user đang hoạt động → 409', $r['status']);
$r = http('PUT', "$api?id={$ids[24]}", $admin, ['action' => 'lock']);
check($r['status'] === 409 && (int) user_row($pdo, $ids[24])['status'] === 0, 'Không khóa user chưa kích hoạt', $r['status']);
$r = http('PUT', "$api?id={$ids[24]}", $admin, ['action' => 'unlock']);
check($r['status'] === 409 && (int) user_row($pdo, $ids[24])['status'] === 0, 'Không "mở khóa" user chưa kích hoạt thành hoạt động');
$r = http('PUT', "$api?id=999999", $admin, ['action' => 'lock']);
check($r['status'] === 404, 'ID không tồn tại → 404', $r['status']);
$r = http('PUT', "$api?id=abc", $admin, ['action' => 'lock']);
check($r['status'] === 422, 'ID không phải số → 422', $r['status']);
$r = http('PUT', $api, $admin, ['action' => 'lock']);
check($r['status'] === 422, 'Thiếu ID → 422', $r['status']);
$r = http('PUT', "$api?id={$ids[25]}", $admin, ['action' => 'activate']);
check($r['status'] === 422, 'action lạ → 422', $r['status']);
$r = http('PUT', "$api?id={$ids[25]}", $admin, ['action' => 'lock', 'status' => 1, 'id' => $ids[1]]);
check($r['status'] === 200 && (int) user_row($pdo, $ids[1])['status'] === 1 && (int) user_row($pdo, $ids[25])['status'] === 2, 'id/status trong body bị bỏ qua (chỉ dùng id trên URL)');
http('PUT', "$api?id={$ids[25]}", $admin, ['action' => 'unlock']);
$r = http('PUT', "$api?id={$ids[25]}", $admin, 'action=lock');
check($r['status'] === 400 || $r['status'] === 415, 'Body không phải JSON object → lỗi', $r['status']);

echo "Xóa\n";
$r = http('DELETE', "$api?id={$ids[5]}", $admin);
check($r['status'] === 409 && $r['body']['message'] === 'User đã có dữ liệu khách hàng, không thể xóa. Hãy khóa tài khoản.', 'User có khách hàng → không xóa, đúng thông báo', $r['body']['message'] ?? $r['raw']);
check(user_row($pdo, $ids[5]) !== null, 'User 5 vẫn còn');
require_once $source . '/app/model/admin_user.php';
$model = new AdminUserModel($pdo);
check($model->deleteWithoutCustomers($ids[5]) === null && user_row($pdo, $ids[5]) !== null, 'Chính câu DELETE cũng chặn user có khách hàng (không có khe hở giữa kiểm tra và xóa)');
file_put_contents("$work/web/avatar/avatar_4.png", 'png');
file_put_contents("$work/web/avatar/other.png", 'png');
$r = http('DELETE', "$api?id={$ids[4]}", $admin);
check($r['status'] === 200 && user_row($pdo, $ids[4]) === null, 'Xóa user không có khách hàng', $r['body']);
check(!is_file("$work/web/avatar/avatar_4.png") && is_file("$work/web/avatar/other.png"), 'Xóa đúng tệp avatar của user đó');
$r = http('DELETE', "$api?id={$ids[4]}", $admin);
check($r['status'] === 404, 'Xóa lại → 404', $r['status']);
$r = http('DELETE', "$api?id={$ids[10]}", $admin);
check($r['status'] === 200 && is_file("$work/config.php"), 'avatar "../config.php" không làm xóa tệp ngoài web/avatar');

echo "Reset mật khẩu\n";
@unlink("$work/mail/outbox.jsonl");
$r = http('PUT', "$api?id={$ids[1]}", $admin, ['action' => 'reset_password']);
check($r['status'] === 409, 'User không yêu cầu reset → 409', $r['status']);
$before = user_row($pdo, $ids[7]);

touch("$work/mail/fail");
$r = http('PUT', "$api?id={$ids[7]}", $admin, ['action' => 'reset_password']);
$after = user_row($pdo, $ids[7]);
check($r['status'] === 500 && $r['body']['message'] === 'Không gửi được email, vui lòng thử lại.', 'Gửi mail lỗi → báo đúng thông báo', $r['body']['message'] ?? $r['raw']);
check($after['password'] === $before['password'] && (int) $after['reset_requested'] === 1, 'Gửi lỗi → rollBack: giữ mật khẩu cũ và cờ yêu cầu');
unlink("$work/mail/fail");

touch("$work/mail/throw");
$r = http('PUT', "$api?id={$ids[7]}", $admin, ['action' => 'reset_password']);
$after = user_row($pdo, $ids[7]);
check($r['status'] === 500 && $after['password'] === $before['password'] && (int) $after['reset_requested'] === 1, 'Mailer ném exception → cũng rollBack');
unlink("$work/mail/throw");

$r = http('PUT', "$api?id={$ids[7]}", $admin, ['action' => 'reset_password']);
$after = user_row($pdo, $ids[7]);
$mail = json_decode(trim((string) @file_get_contents("$work/mail/outbox.jsonl")), true);
preg_match('/Mật khẩu mới: (\S+)/u', $mail['body'] ?? '', $m);
$newPassword = $m[1] ?? '';
check($r['status'] === 200 && $r['body']['message'] === 'Đã gửi mật khẩu mới tới user07@example.com.', 'Reset thành công, đúng thông báo', $r['body']['message'] ?? $r['raw']);
check((int) $after['reset_requested'] === 0 && $r['body']['data']['reset_requested'] === 0, 'Cờ yêu cầu tắt (nút Reset biến mất)');
check(($mail['to'] ?? '') === 'user07@example.com' && ($mail['subject'] ?? '') === '[Quản lý khách hàng (CRM)] Mật khẩu mới của bạn', 'Email gửi đúng người nhận, đúng tiêu đề');
check(str_starts_with($mail['body'] ?? '', 'Xin chào Đặng Minh Lan,'), 'Email có lời chào theo tên');
check(strlen($newPassword) === 10 && preg_match('/[A-Z]/', $newPassword) && preg_match('/[a-z]/', $newPassword) && preg_match('/[0-9]/', $newPassword), 'Mật khẩu 10 ký tự gồm hoa, thường, số', $newPassword);
check(password_verify($newPassword, $after['password']) && !password_verify('oldpass123', $after['password']), 'Đăng nhập được bằng mật khẩu trong email (password_verify)');
check($after['password'] !== $newPassword && str_starts_with($after['password'], '$'), 'DB lưu hash, không lưu mật khẩu gốc');
check(!str_contains($r['raw'], $newPassword), 'Phản hồi API không chứa mật khẩu mới');
$log = (string) @file_get_contents($errorLog) . (string) @file_get_contents("$work/server.out");
check($newPassword !== '' && !str_contains($log, $newPassword), 'Log không chứa mật khẩu mới');
check(!str_contains($log, 'body was'), 'Log không chép nội dung thư khi mailer ném exception');
$r = http('PUT', "$api?id={$ids[7]}", $admin, ['action' => 'reset_password']);
check($r['status'] === 409, 'Bấm reset lần 2 → 409 (đã xử lý)', $r['status']);
$r = http('GET', "$api?reset_requested=1", $admin);
check($r['body']['data']['pagination']['total'] === 1, 'Danh sách Yêu cầu reset còn 1');

// Hai admin bấm reset cùng lúc cho user13: chỉ một request được xử lý, chỉ một email được gửi.
@unlink("$work/mail/outbox.jsonl");
$admin2 = make_session($work, ['admin' => ['id' => 1, 'login_id' => 'admin001', 'role' => 'admin']]);
$mh = curl_multi_init();
$handles = [];
foreach ([$admin, $admin2] as $s) {
    $ch = curl_init("$api?id={$ids[13]}");
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => 'PUT', CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
        CURLOPT_POSTFIELDS => '{"action":"reset_password"}',
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Cookie: ' . 'CRM_SESSID=' . $s]]);
    curl_multi_add_handle($mh, $ch);
    $handles[] = $ch;
}
do {
    curl_multi_exec($mh, $running);
    curl_multi_select($mh);
} while ($running > 0);
$codes = array_map(fn($ch) => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $handles);
sort($codes);
$mails = array_filter(explode("\n", (string) @file_get_contents("$work/mail/outbox.jsonl")));
check(in_array(200, $codes, true) && count($mails) === 1, 'Reset đồng thời: chỉ 1 email được gửi', ['codes' => $codes, 'mails' => count($mails)]);

echo "\nKết quả: $passed ok, $failed lỗi\n";
exit($failed === 0 ? 0 : 1);

function copy_dir(string $from, string $to, array $skip): void
{
    mkdir($to, 0777, true);
    foreach (scandir($from) as $name) {
        if ($name === '.' || $name === '..' || in_array($name, $skip, true)) {
            continue;
        }
        is_dir("$from/$name") ? copy_dir("$from/$name", "$to/$name", []) : copy("$from/$name", "$to/$name");
    }
}
