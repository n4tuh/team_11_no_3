<?php
declare(strict_types=1);

// BATCH: xóa user chưa kích hoạt quá 1 ngày (status = 0 AND created < NOW() - INTERVAL 1 DAY).
// Chỉ chạy bằng PHP CLI, đặt lịch mỗi giờ (xem README, mục Batch).
//   php final-api/batch/delete_inactive_users.php
// Nhật ký: final-api/batch/log/delete_inactive_users.log

if (php_sapi_name() !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/../app/common/db.php';

date_default_timezone_set('Asia/Ho_Chi_Minh');

const BATCH_LOG_FILE = __DIR__ . '/log/delete_inactive_users.log';
const BATCH_AVATAR_DIR = __DIR__ . '/../web/avatar';
const BATCH_CONDITION = 'status = 0 AND created < NOW() - INTERVAL 1 DAY';

function batch_log(string $text): void
{
    $dir = dirname(BATCH_LOG_FILE);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $line = date('Y-m-d H:i:s') . '  ' . $text . PHP_EOL;
    if (@file_put_contents(BATCH_LOG_FILE, $line, FILE_APPEND | LOCK_EX) === false) {
        error_log('delete_inactive_users: cannot write log file ' . BATCH_LOG_FILE);
    }
    echo $line;
}

/** Xóa tệp avatar; chỉ nhận tên tệp nằm trong web/avatar. */
function batch_delete_avatar(?string $name): void
{
    if ($name === null || $name === '' || basename($name) !== $name || $name[0] === '.') {
        return;
    }
    $path = BATCH_AVATAR_DIR . '/' . $name;
    if (is_file($path)) {
        @unlink($path);
    }
}

$pdo = null;
try {
    $pdo = db();
    $pdo->beginTransaction();

    // FOR UPDATE: khóa đúng các dòng sẽ xóa cho đến khi commit.
    $users = $pdo->query('SELECT id, email, avatar FROM users WHERE ' . BATCH_CONDITION . ' FOR UPDATE')->fetchAll();

    // Điều kiện status = 0 nằm cả trong DELETE: user vừa kích hoạt lúc batch chạy không bị xóa nhầm.
    $deleted = $pdo->exec('DELETE FROM users WHERE ' . BATCH_CONDITION);
    $pdo->commit();

    // Chỉ xóa tệp sau khi commit thành công.
    foreach ($users as $user) {
        batch_delete_avatar($user['avatar']);
    }
    batch_log('deleted ' . (int) $deleted . ' users');
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('delete_inactive_users: ' . $exception);
    batch_log('ERROR ' . str_replace(["\r", "\n"], ' ', $exception->getMessage()));
    exit(1);
}
