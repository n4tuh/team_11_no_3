<?php
declare(strict_types=1);

// Copy this file to config.php and edit the copy for your machine.
// config.php is listed in .gitignore. Never put real passwords in this file.
return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'final_course',
        'username' => 'root',
        'password' => '',
    ],
    // Email (app/common/mail.php). See README, section "Gửi email".
    'mail' => [
        // 'smtp': send real email. 'file': dev only, save each email as a .eml file
        // in final-api/storage/mail/ instead of sending (no SMTP account needed).
        'driver' => 'smtp',
        'host' => 'smtp.gmail.com',
        'port' => 587,
        'encryption' => 'tls',          // 'tls' (port 587), 'ssl' (port 465) or '' (no encryption)
        'username' => 'your-account@gmail.com',
        'password' => '',               // Gmail: a 16-character App Password, not your login password
        'from_email' => 'your-account@gmail.com',
        'from_name' => 'Quản lý khách hàng (CRM)',
    ],
    'app' => [
        // Address of the Vue app, used to build links inside emails
        // (e.g. activation link: frontend_url . '/activate?token=...').
        'frontend_url' => 'http://localhost:5173',
    ],
];
