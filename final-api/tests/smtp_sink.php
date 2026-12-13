<?php
declare(strict_types=1);

// Minimal SMTP server for tests: accepts every message and saves it as
// <dir>/<n>.eml. Usage: php tests/smtp_sink.php <port> <dir> [fail]
// With "fail", every RCPT is rejected (to test send errors).
[$_, $port, $dir] = $argv;
$fail = ($argv[3] ?? '') === 'fail';
@mkdir($dir, 0777, true);
$server = stream_socket_server('tcp://127.0.0.1:' . $port, $errno, $errstr);
if ($server === false) {
    fwrite(STDERR, "$errstr\n");
    exit(1);
}
$n = 0;
while ($conn = stream_socket_accept($server, -1)) {
    $say = fn (string $line) => fwrite($conn, $line . "\r\n");
    $say('220 sink ESMTP');
    $data = null;
    while (($line = fgets($conn)) !== false) {
        if ($data !== null) {
            if (rtrim($line, "\r\n") === '.') {
                file_put_contents($dir . '/' . (++$n) . '.eml', $data);
                $data = null;
                $say('250 OK queued');
            } else {
                $data .= str_starts_with($line, '..') ? substr($line, 1) : $line;
            }
            continue;
        }
        $cmd = strtoupper(substr(trim($line), 0, 4));
        if ($cmd === 'EHLO') {
            $say("250-sink\r\n250 8BITMIME");
        } elseif ($cmd === 'RCPT') {
            $say($fail ? '550 Mailbox unavailable' : '250 OK');
        } elseif ($cmd === 'DATA') {
            $say('354 End data with <CR><LF>.<CR><LF>');
            $data = '';
        } elseif ($cmd === 'QUIT') {
            $say('221 Bye');
            break;
        } else {
            $say('250 OK');
        }
    }
    fclose($conn);
}
