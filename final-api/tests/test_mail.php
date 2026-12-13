<?php
declare(strict_types=1);

// Tests for app/common/mail.php (#5). Run from final-api: php tests/test_mail.php
// Uses a local fake SMTP server (tests/smtp_sink.php); no real email is sent. No DB needed.
require __DIR__ . '/lib.php';

const SINK_PORT = 2525;
const SECRET = 'Ab3dE5gH9k';

/**
 * Run send_mail() in a child process that has its own config.php.
 * Returns [output, error log, saved .eml (file driver)].
 */
function run_send(array $mailConfig, string $to): array
{
    $root = sys_get_temp_dir() . '/crm_mail_app_' . getmypid();
    exec('rm -rf ' . escapeshellarg($root));
    exec('cp -r ' . escapeshellarg(dirname(__DIR__)) . ' ' . escapeshellarg($root));
    file_put_contents($root . '/config.php', '<?php return ' . var_export(['mail' => $mailConfig], true) . ';');
    file_put_contents($root . '/run.php', '<?php
        ini_set("error_log", __DIR__ . "/err.log");
        require __DIR__ . "/app/common/mail.php";
        $ok = send_mail($argv[1], "[Quản lý khách hàng (CRM)] Kích hoạt tài khoản", "Xin chào Nguyễn Văn An,\nMật khẩu mới: ' . SECRET . '\n");
        echo $ok ? "true" : "false";');
    $out = trim((string) shell_exec('php ' . escapeshellarg($root . '/run.php') . ' ' . escapeshellarg($to)));
    $log = (string) @file_get_contents($root . '/err.log');
    $files = glob($root . '/storage/mail/*.eml') ?: [];
    $eml = $files ? (string) file_get_contents($files[0]) : '';
    exec('rm -rf ' . escapeshellarg($root));
    return [$out, $log, $eml];
}

function start_sink(string $dir, bool $fail = false): int
{
    $pid = (int) shell_exec(sprintf(
        'php %s %d %s %s > /dev/null 2>&1 & echo $!',
        escapeshellarg(__DIR__ . '/smtp_sink.php'),
        SINK_PORT,
        escapeshellarg($dir),
        $fail ? 'fail' : ''
    ));
    usleep(300000);
    return $pid;
}

function mail_subject(string $eml): string
{
    return preg_match('/^Subject: (.+(?:\r?\n[ \t].+)*)/m', $eml, $m) ? mb_decode_mimeheader(trim($m[1])) : '';
}

function mail_body(string $eml): string
{
    $parts = preg_split('/\r?\n\r?\n/', $eml, 2);
    return base64_decode(preg_replace('/\s+/', '', $parts[1] ?? ''));
}

$box = sys_get_temp_dir() . '/crm_mailbox_' . getmypid();
$smtp = [
    'driver' => 'smtp', 'host' => '127.0.0.1', 'port' => SINK_PORT, 'encryption' => '',
    'username' => '', 'password' => '', 'from_email' => 'noreply@example.com', 'from_name' => 'Quản lý khách hàng (CRM)',
];

echo "SMTP driver\n";
$pid = start_sink($box);
[$out, $log] = run_send($smtp, 'user1@example.com');
posix_kill($pid, SIGTERM);
$eml = (string) @file_get_contents($box . '/1.eml');
check($out === 'true', 'send_mail() returns true', [$out, $log]);
check(str_contains($eml, 'To: user1@example.com'), 'recipient header');
check(stripos($eml, 'charset=utf-8') !== false, 'UTF-8 charset');
check(mail_subject($eml) === '[Quản lý khách hàng (CRM)] Kích hoạt tài khoản', 'Vietnamese subject decodes correctly', mail_subject($eml));
check(str_contains(mail_body($eml), 'Xin chào Nguyễn Văn An'), 'Vietnamese body decodes correctly');

echo "SMTP errors\n";
$pid = start_sink($box . '_fail', true);
[$out, $log] = run_send($smtp, 'user1@example.com');
posix_kill($pid, SIGTERM);
check($out === 'false', 'rejected recipient -> false (no exception, nothing printed)', $out);
check(str_contains($log, 'send_mail failed'), 'reason written to error_log', $log);
check(!str_contains($log, SECRET), 'email body (new password) not written to the log');

[$out, $log] = run_send(['port' => 2599] + $smtp, 'user1@example.com');
check($out === 'false' && str_contains($log, 'send_mail failed'), 'SMTP server down -> false + error_log', [$out, $log]);

[$out] = run_send($smtp, 'not-an-email');
check($out === 'false', 'invalid recipient -> false');

echo "File driver (dev only)\n";
[$out, $log, $eml] = run_send(['driver' => 'file'] + $smtp, 'user2@example.com');
check($out === 'true' && str_contains($eml, 'To: user2@example.com'), 'saved as storage/mail/*.eml', [$out, $log]);
check(str_contains(mail_body($eml), 'Nguyễn Văn An'), 'saved email body is readable UTF-8');

exec('rm -rf ' . escapeshellarg($box) . ' ' . escapeshellarg($box . '_fail'));
finish();
