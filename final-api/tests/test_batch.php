<?php
declare(strict_types=1);

// Tests for BATCH delete_inactive_users.php (#11). Run from final-api:
//   TEST_DB_USER=root TEST_DB_PASS= php tests/test_batch.php
// Uses a separate DB (default final_course_test): its users table is dropped and recreated.

$db = [
    'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
    'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
    'name' => getenv('TEST_DB_NAME') ?: 'final_course_test',
    'username' => getenv('TEST_DB_USER') ?: 'root',
    'password' => getenv('TEST_DB_PASS') ?: '',
];
$failures = 0;
$count = 0;
function check(bool $ok, string $label, mixed $detail = null): void
{
    global $failures, $count;
    $count++;
    echo ($ok ? '  ok   ' : '  FAIL ') . $label . "\n";
    if (!$ok) {
        $failures++;
        if ($detail !== null) {
            echo '       ' . json_encode($detail, JSON_UNESCAPED_UNICODE) . "\n";
        }
    }
}

// Copy final-api to a temp folder with a test config.php.
$root = sys_get_temp_dir() . '/crm_batch_test_' . getmypid();
exec('rm -rf ' . escapeshellarg($root) . ' && cp -r ' . escapeshellarg(dirname(__DIR__)) . ' ' . escapeshellarg($root));
register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg($root)));
$writeConfig = fn (array $c) => file_put_contents($root . '/config.php', '<?php return ' . var_export(['db' => $c], true) . ';');
$writeConfig($db);
@unlink($root . '/batch/log/delete_inactive_users.log');
$log = $root . '/batch/log/delete_inactive_users.log';
$avatarDir = $root . '/web/avatar';
@mkdir($avatarDir, 0777, true);

$pdo = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $db['host'], $db['port']), $db['username'], $db['password'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $db['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE `' . $db['name'] . '`');
$pdo->exec('DROP TABLE IF EXISTS users');
$pdo->exec("CREATE TABLE users (
  id INT(10) UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(100) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL, name VARCHAR(50) NOT NULL,
  avatar VARCHAR(250) NOT NULL DEFAULT '', status INT(1) NOT NULL DEFAULT 0,
  activation_token VARCHAR(64) NOT NULL DEFAULT '', token_expired DATETIME NULL, last_login DATETIME NULL,
  reset_requested INT(1) NOT NULL DEFAULT 0, reset_requested_at DATETIME NULL,
  updated DATETIME NULL, created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function add(PDO $pdo, string $email, int $status, int $hoursAgo, string $avatar = ''): void
{
    $st = $pdo->prepare('INSERT INTO users (email, password, name, avatar, status, created) VALUES (?, ?, ?, ?, ?, NOW() - INTERVAL ? HOUR)');
    $st->execute([$email, 'x', 'n', $avatar, $status, $hoursAgo]);
}
$emails = fn () => $pdo->query('SELECT email FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
$run = function () use ($root): array {
    exec('php ' . escapeshellarg($root . '/batch/delete_inactive_users.php') . ' 2>/dev/null', $out, $code);
    return [$code, implode("\n", $out)];
};

add($pdo, 'old_inactive@example.com', 0, 25, 'old.png');
add($pdo, 'old_inactive_noavatar@example.com', 0, 48);
add($pdo, 'new_inactive@example.com', 0, 23, 'new.png');
add($pdo, 'old_active@example.com', 1, 48, 'active.png');
add($pdo, 'old_locked@example.com', 2, 48);
foreach (['old.png', 'new.png', 'active.png', 'keep.png'] as $f) {
    file_put_contents("$avatarDir/$f", 'x');
}

echo "Not runnable from a browser\n";
$port = 8766;
$pid = (int) shell_exec(sprintf('php -S 127.0.0.1:%d -t %s >/dev/null 2>&1 & echo $!', $port, escapeshellarg($root)));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) {
    usleep(100000);
}
$ch = curl_init("http://127.0.0.1:$port/batch/delete_inactive_users.php");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
$body = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
posix_kill($pid, SIGTERM);
check($status === 403 && $body === '', 'HTTP request -> 403, no output', [$status, $body]);
check(count($emails()) === 5 && !is_file($log), 'HTTP request deleted nothing and wrote no log');

echo "First run\n";
[$code, $out] = $run();
check($code === 0, 'exit code 0', [$code, $out]);
check($emails() === ['new_inactive@example.com', 'old_active@example.com', 'old_locked@example.com'], 'only status = 0 older than 1 day deleted', $emails());
check(!is_file("$avatarDir/old.png"), 'avatar of deleted user removed');
check(is_file("$avatarDir/new.png") && is_file("$avatarDir/active.png") && is_file("$avatarDir/keep.png"), 'other avatar files kept');
$lines = is_file($log) ? file($log, FILE_IGNORE_NEW_LINES) : [];
check(count($lines) === 1 && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}  deleted 2 users$/', $lines[0]) === 1, 'log line "Y-m-d H:i:s  deleted 2 users"', $lines);

echo "Spec scenario: one user 25 hours old\n";
add($pdo, 'spec@example.com', 0, 25);
[$code] = $run();
$lines = file($log, FILE_IGNORE_NEW_LINES);
check($code === 0 && !in_array('spec@example.com', $emails(), true) && str_ends_with(end($lines), '  deleted 1 users'), 'deleted 1 users', $lines);

echo "Nothing to delete\n";
[$code] = $run();
$lines = file($log, FILE_IGNORE_NEW_LINES);
check($code === 0 && count($lines) === 3 && str_ends_with(end($lines), '  deleted 0 users'), 'deleted 0 users, log appended', $lines);

echo "DB error\n";
add($pdo, 'err@example.com', 0, 30);
$writeConfig(['password' => 'definitely-wrong-password'] + $db);
[$code] = $run();
$lines = file($log, FILE_IGNORE_NEW_LINES);
check($code === 1, 'exit code 1 on DB error', $code);
check(preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}  ERROR /', end($lines)) === 1, 'log line "ERROR ..."', end($lines));
check(in_array('err@example.com', $emails(), true), 'nothing deleted on error');

echo "\n" . ($count - $failures) . "/$count passed\n";
exit($failures === 0 ? 0 : 1);
