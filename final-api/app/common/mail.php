<?php
declare(strict_types=1);

// Shared email sender (activation email No3, new password No2).
//
//   require_once __DIR__ . '/../common/mail.php';
//   if (!send_mail($user['email'], '[Quản lý khách hàng (CRM)] Kích hoạt tài khoản', $body)) {
//       // failed: details are already in the PHP error log
//   }
//
// Settings: the 'mail' section of final-api/config.php (see config.example.php).
// Needs PHPMailer: run `composer install` in final-api once.

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Read one section of final-api/config.php (e.g. 'mail', 'app').
 * Returns [] when the section is missing.
 */
function app_config(string $section): array
{
    static $config = null;
    if ($config === null) {
        $file = __DIR__ . '/../../config.php';
        $config = is_file($file) ? (require $file) : [];
    }
    return is_array($config[$section] ?? null) ? $config[$section] : [];
}

/**
 * Send a plain-text UTF-8 email. Returns true on success.
 * On failure returns false and writes the reason to error_log() only
 * (never to the response). The body is never written to the log.
 */
function send_mail(string $to, string $subject, string $body): bool
{
    $settings = app_config('mail');
    if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
        error_log('send_mail: invalid recipient address.');
        return false;
    }

    $autoload = __DIR__ . '/../../vendor/autoload.php';
    if (!is_file($autoload)) {
        error_log('send_mail: PHPMailer is missing. Run `composer install` in final-api.');
        return false;
    }
    require_once $autoload;

    $mail = new PHPMailer(true);
    try {
        $mail->CharSet = PHPMailer::CHARSET_UTF8;
        $mail->Encoding = PHPMailer::ENCODING_BASE64;
        $mail->setFrom(
            (string) ($settings['from_email'] ?? $settings['username'] ?? ''),
            (string) ($settings['from_name'] ?? 'Quản lý khách hàng (CRM)')
        );
        $mail->addAddress($to);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->isHTML(false);

        if (($settings['driver'] ?? 'smtp') === 'file') {
            return save_mail_to_file($mail);
        }

        $mail->isSMTP();
        $mail->Host = (string) ($settings['host'] ?? '');
        $mail->Port = (int) ($settings['port'] ?? 587);
        $mail->Timeout = 15;
        $encryption = (string) ($settings['encryption'] ?? 'tls');
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $username = (string) ($settings['username'] ?? '');
        if ($username !== '') {
            $mail->SMTPAuth = true;
            $mail->Username = $username;
            $mail->Password = (string) ($settings['password'] ?? '');
        }
        return $mail->send();
    } catch (MailException $exception) {
        error_log('send_mail failed: ' . $mail->ErrorInfo);
        return false;
    }
}

/**
 * Dev driver: write the full message to final-api/storage/mail/*.eml.
 */
function save_mail_to_file(PHPMailer $mail): bool
{
    $dir = __DIR__ . '/../../storage/mail';
    if (!is_dir($dir) && !mkdir($dir, 0777, true) && !is_dir($dir)) {
        error_log('send_mail: cannot create storage/mail.');
        return false;
    }
    $mail->preSend();
    $file = $dir . '/' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.eml';
    if (file_put_contents($file, $mail->getSentMIMEMessage()) === false) {
        error_log('send_mail: cannot write ' . $file);
        return false;
    }
    return true;
}
