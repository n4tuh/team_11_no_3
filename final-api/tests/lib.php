<?php
declare(strict_types=1);

// Small test helpers: copy final-api to a temp folder with a test config,
// recreate the test DB, start `php -S`, send HTTP requests with a cookie jar per client.
//
// DB settings come from environment variables (defaults in brackets):
//   TEST_DB_HOST [127.0.0.1] TEST_DB_PORT [3306] TEST_DB_NAME [final_course_test]
//   TEST_DB_USER [root] TEST_DB_PASS []
// WARNING: every table in TEST_DB_NAME is dropped. Never point it at your real DB.

const TEST_PORT = 8765;

$GLOBALS['test_failures'] = 0;
$GLOBALS['test_count'] = 0;

function test_db_config(): array
{
    return [
        'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
        'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
        'name' => getenv('TEST_DB_NAME') ?: 'final_course_test',
        'username' => getenv('TEST_DB_USER') ?: 'root',
        'password' => getenv('TEST_DB_PASS') ?: '',
    ];
}

function test_pdo(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = test_db_config();
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%d;charset=utf8mb4', $c['host'], $c['port']),
            $c['username'],
            $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . $c['name'] . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `' . $c['name'] . '`');
    }
    return $pdo;
}

function reset_db(): void
{
    $pdo = test_pdo();
    foreach (array_filter(array_map('trim', explode(';', file_get_contents(__DIR__ . '/schema.sql')))) as $sql) {
        if (!preg_match('/^(--[^\n]*\n\s*)*$/', $sql . "\n")) {
            $pdo->exec($sql);
        }
    }
}

/**
 * Copy final-api into a temp folder, write its config.php and start php -S.
 * $extraConfig is merged into the config (e.g. the 'mail' section).
 * $extraFiles: relative path => PHP source, for test-only endpoints.
 */
function start_server(array $extraConfig = [], array $extraFiles = []): string
{
    $root = sys_get_temp_dir() . '/crm_api_test_' . getmypid();
    exec('rm -rf ' . escapeshellarg($root));
    exec('cp -r ' . escapeshellarg(dirname(__DIR__)) . ' ' . escapeshellarg($root));
    $config = array_replace_recursive(['db' => test_db_config()], $extraConfig);
    file_put_contents($root . '/config.php', '<?php return ' . var_export($config, true) . ';');
    foreach ($extraFiles as $path => $source) {
        @mkdir(dirname($root . '/' . $path), 0777, true);
        file_put_contents($root . '/' . $path, $source);
    }

    // OPcache off: some tests rewrite config.php while the server runs, and a cached
    // copy (revalidated only every 2 s) would make them pass or fail by timing.
    $log = $root . '/server.log';
    $cmd = sprintf('php -d opcache.enable=0 -S 127.0.0.1:%d -t %s > %s 2>&1 & echo $!', TEST_PORT, escapeshellarg($root), escapeshellarg($log));
    $pid = (int) shell_exec($cmd);
    register_shutdown_function(function () use ($pid, $root): void {
        posix_kill($pid, SIGTERM);
        exec('rm -rf ' . escapeshellarg($root));
    });
    for ($i = 0; $i < 50; $i++) {
        if (@fsockopen('127.0.0.1', TEST_PORT)) {
            break;
        }
        usleep(100000);
    }
    return $root;
}

/**
 * Send a request. $client names a cookie jar (one per simulated browser).
 * $body: array => JSON, string => raw. Returns [status, decoded JSON or raw text].
 */
function http(string $client, string $method, string $path, mixed $body = null, array $headers = []): array
{
    $jar = sys_get_temp_dir() . '/crm_jar_' . getmypid() . '_' . $client;
    $ch = curl_init('http://127.0.0.1:' . TEST_PORT . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $jar,
        CURLOPT_COOKIEFILE => $jar,
    ]);
    if (is_array($body)) {
        $body = json_encode($body, JSON_UNESCAPED_UNICODE);
        $headers[] = 'Content-Type: application/json';
    }
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $raw = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $json = json_decode((string) $raw, true);
    return [$status, $json ?? $raw];
}

function forget_client(string $client): void
{
    @unlink(sys_get_temp_dir() . '/crm_jar_' . getmypid() . '_' . $client);
}

function check(bool $ok, string $label, mixed $detail = null): void
{
    $GLOBALS['test_count']++;
    if ($ok) {
        echo "  ok   $label\n";
        return;
    }
    $GLOBALS['test_failures']++;
    echo "  FAIL $label\n";
    if ($detail !== null) {
        echo '       ' . json_encode($detail, JSON_UNESCAPED_UNICODE) . "\n";
    }
}

function check_response(array $response, int $status, ?string $message, string $label): void
{
    [$code, $json] = $response;
    $ok = $code === $status && ($message === null || (is_array($json) && ($json['message'] ?? null) === $message));
    check($ok, $label, $ok ? null : ['status' => $code, 'body' => $json]);
}

function finish(): never
{
    $failures = $GLOBALS['test_failures'];
    echo "\n" . ($GLOBALS['test_count'] - $failures) . '/' . $GLOBALS['test_count'] . " passed\n";
    exit($failures === 0 ? 0 : 1);
}

function add_user(string $email, string $password, int $status = 1, string $name = 'Test User'): int
{
    $statement = test_pdo()->prepare('INSERT INTO users (email, password, name, status) VALUES (?, ?, ?, ?)');
    $statement->execute([$email, password_hash($password, PASSWORD_DEFAULT), $name, $status]);
    return (int) test_pdo()->lastInsertId();
}

function add_admin(string $loginId, string $password, int $activedFlag = 1): int
{
    $statement = test_pdo()->prepare('INSERT INTO admins (login_id, password, actived_flag) VALUES (?, ?, ?)');
    $statement->execute([$loginId, password_hash($password, PASSWORD_DEFAULT), $activedFlag]);
    return (int) test_pdo()->lastInsertId();
}
