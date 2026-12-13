<?php
declare(strict_types=1);

// Tests for No3 Đăng ký (#8): app/controller/register.php + app/common/avatar.php.
// Run from final-api: php tests/test_register.php   (needs MySQL, see README "Kiểm thử tự động")
// Emails are saved as .eml files (mail driver 'file'); no real email is sent.
require __DIR__ . '/lib.php';

const REGISTER = '/app/controller/register.php';
const MSG_CHECK = 'Vui lòng kiểm tra lại thông tin.';

// Test-only endpoint: log in as a user without the login API.
$probe = <<<'PHP'
<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/common/auth.php';
api_init();
login_session('user', ['id' => 1, 'email' => 'x@example.com', 'name' => 'x', 'avatar' => '']);
json_response(true, 'ok');
PHP;

/**
 * POST multipart/form-data. $files: field => [content, filename].
 */
function post_form(string $client, string $path, array $fields, array $files = []): array
{
    $tmp = [];
    foreach ($files as $field => [$content, $filename]) {
        $file = tempnam(sys_get_temp_dir(), 'crm_up_');
        file_put_contents($file, $content);
        $tmp[] = $file;
        $fields[$field] = new CURLFile($file, 'application/octet-stream', $filename);
    }
    $jar = sys_get_temp_dir() . '/crm_jar_' . getmypid() . '_' . $client;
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
    array_map('unlink', $tmp);
    return [$status, json_decode((string) $raw, true) ?? $raw];
}

function field_error(array $response, string $field): ?string
{
    return is_array($response[1]) ? ($response[1]['errors'][$field] ?? null) : null;
}

function check_field(array $response, string $field, string $message, string $label): void
{
    check($response[0] === 422 && field_error($response, $field) === $message, $label, $response);
}

function user_row(string $email): ?array
{
    $statement = test_pdo()->prepare('SELECT * FROM users WHERE email = ?');
    $statement->execute([$email]);
    $row = $statement->fetch();
    return $row === false ? null : $row;
}

function avatar_files(string $root): array
{
    return array_values(array_diff(scandir($root . '/web/avatar'), ['.', '..', '.gitkeep']));
}

function last_mail(string $root): string
{
    $files = glob($root . '/storage/mail/*.eml') ?: [];
    sort($files);
    if ($files === []) {
        return '';
    }
    $eml = (string) file_get_contents(end($files));
    [$head, $body] = preg_split('/\r?\n\r?\n/', $eml, 2) + ['', ''];
    preg_match('/^Subject: (.+(?:\r?\n[ \t].+)*)/m', $head, $m);
    preg_match('/^To: (.+)$/m', $head, $to);
    return 'To: ' . trim($to[1] ?? '') . "\nSubject: " . mb_decode_mimeheader(trim($m[1] ?? ''))
        . "\n\n" . base64_decode(preg_replace('/\s+/', '', $body));
}

// Small real images (finfo reads the content, not the file name).
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
$gif = base64_decode('R0lGODlhAQABAIAAAP///wAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==');
$jpg = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00" . str_repeat("\x00", 64) . "\xFF\xD9";
$bigPng = $png . str_repeat("\x00", 2 * 1024 * 1024 + 10);

reset_db();
$mailOk = ['mail' => ['driver' => 'file', 'from_email' => 'noreply@example.com'], 'app' => ['frontend_url' => 'http://localhost:5173']];
$root = start_server($mailOk, ['tests_probe/login_probe.php' => $probe]);
$valid = ['email' => 'an@example.com', 'password' => 'abc12345', 'password_confirm' => 'abc12345', 'name' => 'Nguyễn Văn An'];
$confirm = REGISTER . '?step=confirm';

echo "Validate (step NHẬP THÔNG TIN -> XÁC NHẬN)\n";
check_field(post_form('a', $confirm, ['email' => ''] + $valid), 'email', 'Hãy nhập email.', 'email required');
check_field(post_form('a', $confirm, ['email' => str_repeat('a', 95) . '@x.com'] + $valid), 'email', 'Không nhập quá 100 ký tự.', 'email max 100');
check_field(post_form('a', $confirm, ['email' => 'abc'] + $valid), 'email', 'Email không đúng định dạng.', 'email format');
check_field(post_form('a', $confirm, ['email' => "x'or'1'='1@x.com\""] + $valid), 'email', 'Email không đúng định dạng.', 'email with quotes rejected');
check_field(post_form('a', $confirm, ['password' => ''] + $valid), 'password', 'Hãy nhập mật khẩu.', 'password required');
check_field(post_form('a', $confirm, ['password' => 'ab1'] + $valid), 'password', 'Mật khẩu từ 8 đến 32 ký tự.', 'password min 8');
check_field(post_form('a', $confirm, ['password' => 'a' . str_repeat('1', 32)] + $valid), 'password', 'Mật khẩu từ 8 đến 32 ký tự.', 'password max 32');
check_field(post_form('a', $confirm, ['password' => 'abcdefgh', 'password_confirm' => 'abcdefgh'] + $valid), 'password', 'Mật khẩu phải có cả chữ và số.', 'password letters only');
check_field(post_form('a', $confirm, ['password' => '12345678', 'password_confirm' => '12345678'] + $valid), 'password', 'Mật khẩu phải có cả chữ và số.', 'password digits only');
check_field(post_form('a', $confirm, ['password_confirm' => ''] + $valid), 'password_confirm', 'Hãy nhập lại mật khẩu.', 'confirm required');
check_field(post_form('a', $confirm, ['password_confirm' => 'abc12346'] + $valid), 'password_confirm', 'Mật khẩu nhập lại không khớp.', 'confirm must match');
check_field(post_form('a', $confirm, ['name' => '   '] + $valid), 'name', 'Hãy nhập tên hiển thị.', 'name required (spaces only)');
check_field(post_form('a', $confirm, ['name' => str_repeat('Ạ', 51)] + $valid), 'name', 'Không nhập quá 50 ký tự.', 'name max 50 (Vietnamese chars)');
check_response(post_form('a', $confirm, ['name' => str_repeat('Ạ', 50)] + $valid), 200, null, 'name with 50 Vietnamese chars is valid');
$r = post_form('a', $confirm, ['email' => '', 'password' => '', 'password_confirm' => '', 'name' => '']);
check(count($r[1]['errors'] ?? []) === 4 && $r[1]['message'] === MSG_CHECK, 'all errors returned at once', $r);
$r = post_form('a', $confirm, ['email[]' => 'a@b.com'] + array_diff_key($valid, ['email' => 1]));
check_field($r, 'email', 'Hãy nhập email.', 'array instead of string -> treated as empty');

echo "Avatar\n";
check_field(post_form('a', $confirm, $valid, ['avatar' => ['<?php echo 1;', 'shell.jpg']]), 'avatar', 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.', '.php renamed to .jpg rejected (real MIME)');
check_field(post_form('a', $confirm, $valid, ['avatar' => [$png, 'image.jpg']]), 'avatar', 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.', 'png content with .jpg name rejected');
check_field(post_form('a', $confirm, $valid, ['avatar' => [$png, 'image.php']]), 'avatar', 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.', 'image with .php name rejected');
check_field(post_form('a', $confirm, $valid, ['avatar' => [$bigPng, 'big.png']]), 'avatar', 'Avatar không vượt quá 2MB.', 'avatar over 2MB rejected');
foreach (['a.png' => $png, 'a.GIF' => $gif, 'a.jpg' => $jpg, 'a.jpeg' => $jpg] as $name => $content) {
    check_response(post_form('a', $confirm, $valid, ['avatar' => [$content, $name]]), 200, null, "$name accepted");
}
$r = post_form('a', $confirm, $valid, ['avatar' => [$png, 'me.png']]);
check(($r[1]['data'] ?? null) === ['email' => 'an@example.com', 'name' => 'Nguyễn Văn An', 'avatar' => 'me.png'], 'confirm step echoes values', $r);
check(user_row('an@example.com') === null && avatar_files($root) === [], 'confirm step saves nothing (DB, files)');

echo "Register (XÁC NHẬN -> HOÀN TẤT)\n";
check_response(http('a', 'GET', REGISTER), 405, null, 'GET not allowed');
$r = post_form('a', REGISTER, $valid, ['avatar' => [$png, 'me.png']]);
check_response($r, 201, 'Đăng ký thành công. Email kích hoạt đã được gửi tới an@example.com. Vui lòng bấm vào liên kết trong email trong vòng 24 giờ.', 'register succeeds');
$row = user_row('an@example.com');
check($row !== null && (int) $row['status'] === 0, 'saved with status = 0', $row);
check(preg_match('/\A[0-9a-f]{64}\z/', (string) $row['activation_token']) === 1, 'activation_token = 64 hex chars');
$times = test_pdo()->query("SELECT TIMESTAMPDIFF(SECOND, created, token_expired) AS ttl, ABS(TIMESTAMPDIFF(SECOND, created, NOW())) AS age FROM users WHERE email = 'an@example.com'")->fetch();
check((int) $times['ttl'] === 86400, 'token_expired = created + 24h', [$row['created'], $row['token_expired']]);
check((int) $times['age'] < 60, 'created = NOW() of the DB', $row['created']);
check(password_verify('abc12345', $row['password']) && $row['password'] !== 'abc12345', 'password stored with password_hash()');
check($row['name'] === 'Nguyễn Văn An', 'name saved (UTF-8)');
check(preg_match('/\A[0-9a-f]{13}\.png\z/', $row['avatar']) === 1 && avatar_files($root) === [$row['avatar']], 'avatar saved as uniqid().png in web/avatar', $row['avatar']);
$mail = last_mail($root);
check(str_contains($mail, 'To: an@example.com'), 'activation email sent to the new address', $mail);
check(str_contains($mail, 'Subject: [Quản lý khách hàng (CRM)] Kích hoạt tài khoản'), 'email subject matches spec');
check(str_contains($mail, "Xin chào Nguyễn Văn An,\n\nBạn vừa đăng ký tài khoản bằng email này. Bấm vào liên kết sau để kích hoạt (hiệu lực 24 giờ; quá hạn tài khoản sẽ bị xóa):\nhttp://localhost:5173/activate?token=" . $row['activation_token'] . "\n\nNếu bạn không đăng ký, hãy bỏ qua email này."), 'email body matches spec with activation link', $mail);

echo "Duplicate email\n";
check_field(post_form('a', $confirm, $valid), 'email', 'Email đã được đăng ký.', 'duplicate (confirm step)');
check_field(post_form('a', REGISTER, $valid), 'email', 'Email đã được đăng ký.', 'duplicate (register step)');
check_field(post_form('a', REGISTER, ['email' => 'AN@example.com'] + $valid), 'email', 'Email đã được đăng ký.', 'duplicate ignores letter case');
test_pdo()->prepare('UPDATE users SET created = NOW() - INTERVAL 23 HOUR WHERE email = ?')->execute(['an@example.com']);
check_field(post_form('a', REGISTER, $valid), 'email', 'Email đã được đăng ký.', 'unactivated < 1 day -> still duplicate');

echo "Old unactivated account (> 1 day, batch not run yet)\n";
$oldAvatar = $row['avatar'];
test_pdo()->prepare('UPDATE users SET created = NOW() - INTERVAL 25 HOUR WHERE email = ?')->execute(['an@example.com']);
check_response(post_form('a', $confirm, $valid), 200, null, 'confirm step allows re-register');
$r = post_form('a', REGISTER, ['name' => 'An mới'] + $valid);
check_response($r, 201, null, 're-register succeeds');
$new = user_row('an@example.com');
$count = (int) test_pdo()->query("SELECT COUNT(*) FROM users WHERE email = 'an@example.com'")->fetchColumn();
check($count === 1 && $new['name'] === 'An mới' && (int) $new['id'] !== (int) $row['id'], 'old row replaced by the new one', $new);
check(!in_array($oldAvatar, avatar_files($root), true), 'old avatar file deleted');
foreach ([1 => 'active', 2 => 'locked'] as $status => $label) {
    test_pdo()->prepare('UPDATE users SET status = ?, created = NOW() - INTERVAL 3 DAY WHERE email = ?')->execute([$status, 'an@example.com']);
    check_field(post_form('a', REGISTER, $valid), 'email', 'Email đã được đăng ký.', "$label account older than 1 day -> still duplicate");
}

echo "Email sending fails\n";
file_put_contents($root . '/config.php', '<?php return ' . var_export(['db' => test_db_config(), 'mail' => [
    'driver' => 'smtp', 'host' => '127.0.0.1', 'port' => 2599, 'encryption' => '', 'from_email' => 'noreply@example.com',
]], true) . ';');
$filesBefore = avatar_files($root);
$failed = ['email' => 'binh@example.com', 'name' => 'Bình'] + $valid;
$r = post_form('a', REGISTER, $failed, ['avatar' => [$gif, 'b.gif']]);
check_response($r, 500, 'Không gửi được email kích hoạt, vui lòng thử lại sau.', 'generic error message, no details');
check(user_row('binh@example.com') === null, 'inserted row deleted');
check(avatar_files($root) === $filesBefore, 'uploaded avatar deleted');
file_put_contents($root . '/config.php', '<?php return ' . var_export(['db' => test_db_config()] + $mailOk, true) . ';');
check_response(post_form('a', REGISTER, $failed), 201, null, 'same email can register again right away');

echo "Logged-in user\n";
http('logged', 'GET', '/tests_probe/login_probe.php');
check_response(post_form('logged', $confirm, ['email' => 'c@example.com'] + $valid), 409, 'Bạn đã đăng nhập. Chuyển sang màn hình Hồ sơ.', 'logged-in user is sent to Profile (confirm)');
check_response(post_form('logged', REGISTER, ['email' => 'c@example.com'] + $valid), 409, null, 'logged-in user cannot register');
check(user_row('c@example.com') === null, 'nothing saved for logged-in user');

forget_client('a');
forget_client('logged');
finish();
