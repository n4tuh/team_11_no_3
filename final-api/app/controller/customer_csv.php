<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../model/customer.php';
require_once __DIR__ . '/customer.php';

function csv_safe_cell(mixed $value): string
{
    $value = (string) ($value ?? '');
    if (preg_match('/\A[\x00-\x20]*[=+\-@]/', $value) === 1) {
        return "'" . $value;
    }
    return $value;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    require_method(['GET']);
    $user = require_user();
    $items = (new CustomerModel(db()))->export((int) $user['id'], customer_filter_params($_GET));

    $filename = 'customers_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store');
    echo "\xEF\xBB\xBF";

    $output = fopen('php://output', 'wb');
    fputcsv($output, ['code', 'name', 'type', 'email', 'phone', 'facebook', 'note', 'order_count', 'revenue', 'next_contact_at', 'created'], ',', '"', '');
    foreach ($items as $item) {
        $row = [
            $item['code'],
            $item['name'],
            (int) $item['customer_type'] === 2 ? 'customer' : 'lead',
            $item['email'],
            $item['phone'],
            $item['facebook_url'],
            $item['note'],
            $item['order_count'],
            $item['revenue'],
            $item['next_contact_at'],
            $item['created'],
        ];
        fputcsv($output, array_map('csv_safe_cell', $row), ',', '"', '');
    }
    fclose($output);
    exit;
}