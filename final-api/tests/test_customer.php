<?php
declare(strict_types=1);

// Customer list API tests. Run from final-api with a dedicated *_test database:
// TEST_DB_NAME=final_course_test TEST_DB_USER=root TEST_DB_PASS= php tests/test_customer.php

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__ . '/lib.php';

$databaseName = getenv('TEST_DB_NAME') ?: 'final_course_test';
if (!str_ends_with($databaseName, '_test')) {
    fwrite(STDERR, "TEST_DB_NAME must end with _test because its tables are recreated.\n");
    exit(1);
}

reset_db();
$pdo = test_pdo();
$pdo->exec(
    'ALTER TABLE customers'
    . ' ADD customer_type TINYINT(1) NOT NULL DEFAULT 1,'
    . ' ADD email VARCHAR(100) NULL,'
    . ' ADD phone VARCHAR(11) NULL,'
    . ' ADD facebook_url VARCHAR(255) NULL,'
    . ' ADD note TEXT NULL,'
    . ' ADD next_contact_at DATETIME NULL,'
    . ' ADD converted_at DATETIME NULL,'
    . ' ADD updated DATETIME NULL'
);
$pdo->exec('DROP TABLE IF EXISTS orders');
$pdo->exec('DROP TABLE IF EXISTS customer_activities');
$pdo->exec(
    'CREATE TABLE orders ('
    . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
    . 'user_id INT UNSIGNED NOT NULL,'
    . 'customer_id INT UNSIGNED NOT NULL,'
    . 'total_amount DECIMAL(15, 0) NOT NULL,'
    . 'payment_status TINYINT(1) NOT NULL'
    . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$pdo->exec(
    'CREATE TABLE customer_activities ('
    . 'id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,'
    . 'user_id INT UNSIGNED NOT NULL,'
    . 'customer_id INT UNSIGNED NOT NULL,'
    . 'content VARCHAR(1000) NOT NULL'
    . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$ownerId = add_user('owner@example.com', 'Passw0rd1');
$otherId = add_user('other@example.com', 'Passw0rd2');
$customerInsert = $pdo->prepare(
    'INSERT INTO customers (user_id, code, name, customer_type, email, phone, next_contact_at, created)'
    . ' VALUES (:user_id, :code, :name, :customer_type, :email, :phone, :next_contact_at, :created)'
);
$ownerCustomers = [];
for ($index = 1; $index <= 12; $index++) {
    $customerInsert->execute([
        'user_id' => $ownerId,
        'code' => sprintf('KH%05d', $index),
        'name' => sprintf('Unique Contact %02d', $index),
        'customer_type' => $index % 2 === 0 ? 1 : 2,
        'email' => sprintf('owner%02d@example.test', $index),
        'phone' => sprintf('09%08d', $index),
        'next_contact_at' => $index % 2 === 0 ? '2026-12-20 10:00:00' : '2026-12-27 10:00:00',
        'created' => sprintf('2026-10-%02d 08:00:00', $index),
    ]);
    $ownerCustomers[] = (int) $pdo->lastInsertId();
}
for ($index = 1; $index <= 2; $index++) {
    $customerInsert->execute([
        'user_id' => $otherId,
        'code' => sprintf('KH%05d', $index),
        'name' => sprintf('Other Contact %02d', $index),
        'customer_type' => 2,
        'email' => sprintf('other%02d@example.test', $index),
        'phone' => sprintf('08%08d', $index),
        'next_contact_at' => null,
        'created' => sprintf('2026-10-%02d 09:00:00', $index),
    ]);
}
$otherCodeUpdate = $pdo->prepare(
    'UPDATE customers SET code = :code WHERE user_id = :user_id AND code = :old_code'
);
$otherCodeUpdate->execute(['code' => 'KH10000', 'user_id' => $otherId, 'old_code' => 'KH00002']);
$orderInsert = $pdo->prepare(
    'INSERT INTO orders (user_id, customer_id, total_amount, payment_status) VALUES (?, ?, ?, ?)'
);
$orderInsert->execute([$ownerId, $ownerCustomers[0], 12000, 3]);
$orderInsert->execute([$ownerId, $ownerCustomers[0], 9000, 4]);
$orderInsert->execute([$ownerId, $ownerCustomers[1], 5000, 4]);
$activityInsert = $pdo->prepare('INSERT INTO customer_activities (user_id, customer_id, content) VALUES (?, ?, ?)');
$activityInsert->execute([$ownerId, $ownerCustomers[11], 'Delete with customer']);
$pdo->prepare('UPDATE customers SET name = :name, note = :note WHERE id = :id AND user_id = :user_id')
    ->execute([
        'name' => '=HYPERLINK("https://example.test")',
        'note' => '+SUM(1,1)',
        'id' => $ownerCustomers[2],
        'user_id' => $ownerId,
    ]);

start_server();
$loginPath = '/app/controller/login.php';
$api = '/app/controller/customer.php';

echo "Authentication and tenant isolation\n";
check_response(http('anon', 'GET', $api), 401, 'Vui lòng đăng nhập.', 'anonymous request -> 401');
check_response(http('anon', 'POST', $api, [
    'name' => 'Anonymous Customer',
    'customer_type' => 1,
    'email' => 'anonymous@example.test',
]), 401, 'Vui lòng đăng nhập.', 'anonymous registration -> 401');
http('owner', 'POST', $loginPath, ['login_id' => 'owner@example.com', 'password' => 'Passw0rd1']);
http('other', 'POST', $loginPath, ['login_id' => 'other@example.com', 'password' => 'Passw0rd2']);
$response = http('owner', 'GET', "$api?per_page=20&user_id=$otherId");
$items = $response[1]['data']['items'] ?? [];
check(
    $response[0] === 200
        && $response[1]['data']['pagination']['total'] === 12
        && count($items) === 12
        && !array_filter($items, fn(array $item): bool => str_starts_with($item['name'], 'Other')),
    'query user_id cannot expose another user\'s customers',
    $response[1]
);

echo "Customer filters\n";
$response = http('owner', 'GET', "$api?customer_type%5B%5D=1");
check($response[0] === 200 && $response[1]['data']['pagination']['total'] === 6, 'customer_type filters leads');
$response = http('owner', 'GET', "$api?customer_type%5B%5D=2");
check($response[0] === 200 && $response[1]['data']['pagination']['total'] === 6, 'customer_type filters customers');
$response = http('owner', 'GET', "$api?created_from=2026-10-05");
check($response[0] === 200 && $response[1]['data']['pagination']['total'] === 8, 'created_from is inclusive');
$response = http('owner', 'GET', "$api?created_to=2026-10-05");
check($response[0] === 200 && $response[1]['data']['pagination']['total'] === 5, 'created_to is inclusive');
$response = http('owner', 'GET', "$api?customer_type%5B%5D=2&created_from=2026-10-03&created_to=2026-10-05");
check($response[0] === 200 && $response[1]['data']['pagination']['total'] === 2, 'classification and inclusive date filters combine');
$response = http('owner', 'GET', "$api?needs_contact=1");
check($response[0] === 200 && $response[1]['data']['pagination']['total'] === 6, 'needs_contact selects due and overdue records');
foreach ([
    'created_from=2026-02-30',
    'created_from=2026-10-08&created_to=2026-10-01',
    'customer_type%5B%5D=3',
    'needs_contact=maybe',
] as $query) {
    $response = http('owner', 'GET', "$api?$query");
    check($response[0] === 422, 'invalid filter rejected: ' . $query, $response[1]);
}

echo "Search, order and pagination\n";
$response = http('owner', 'GET', $api);
$data = $response[1]['data'] ?? [];
check(
    $response[0] === 200
        && count($data['items']) === 10
        && $data['pagination']['per_page'] === 10
        && $data['pagination']['total'] === 12
        && $data['items'][0]['id'] === $ownerCustomers[11],
    'default 10 rows, matching total, ID descending',
    $response[1]
);
$response = http('owner', 'GET', "$api?per_page=20&page=1");
check(
    $response[0] === 200
        && count($response[1]['data']['items']) === 12
        && $response[1]['data']['pagination']['total_pages'] === 1,
    'per_page=20 returns all matching rows',
    $response[1]
);
$response = http('owner', 'GET', "$api?per_page=10&page=2");
check(
    $response[0] === 200
        && count($response[1]['data']['items']) === 2
        && $response[1]['data']['pagination']['page'] === 2,
    'second page contains remaining rows',
    $response[1]
);

foreach ([
    'KH00001' => $ownerCustomers[0],
    'Unique Contact 07' => $ownerCustomers[6],
    'owner08@example.test' => $ownerCustomers[7],
    '0900000009' => $ownerCustomers[8],
] as $keyword => $expectedId) {
    $response = http('owner', 'GET', $api . '?q=' . rawurlencode($keyword));
    check(
        $response[0] === 200
            && $response[1]['data']['pagination']['total'] === 1
            && $response[1]['data']['items'][0]['id'] === $expectedId,
        'search keyword matches ' . $keyword,
        $response[1]
    );
}
$response = http('owner', 'GET', $api . '?q=' . rawurlencode("' OR 1=1 -- "));
check($response[0] === 200 && $response[1]['data']['pagination']['total'] === 0, 'SQL-like search input stays data');
$first = http('owner', 'GET', $api . '?q=KH00001');
check(
    $first[0] === 200
        && $first[1]['data']['items'][0]['order_count'] === 1
        && (int) $first[1]['data']['items'][0]['revenue'] === 12000,
    'list aggregates exclude cancelled orders',
    $first[1]
);

echo "Customer registration\n";
$newCustomer = [
    'name' => 'A New Customer',
    'customer_type' => 1,
    'email' => 'NEW.OWNER@example.test',
    'phone' => '09 9999-00001',
    'facebook_url' => 'https://facebook.com/new-customer',
    'note' => 'Created through the API.',
    'user_id' => $otherId,
];
$response = http('owner', 'POST', $api, $newCustomer);
$created = $response[1]['data'] ?? [];
check(
    $response[0] === 201
        && ($created['code'] ?? null) === 'KH00013'
        && ($created['user_id'] ?? null) === $ownerId
        && ($created['email'] ?? null) === 'new.owner@example.test'
        && ($created['phone'] ?? null) === '09999900001',
    'registration creates a scoped customer, generates code and normalizes contact fields',
    $response[1]
);
$response = http('owner', 'POST', $api, [
        'created_from=0999-12-31',
    'code' => 'KH10000',
    'name' => 'Same code, another owner',
    'customer_type' => 2,
    'email' => 'shared-code@example.test',
]);
check(
    $response[0] === 201 && ($response[1]['data']['code'] ?? null) === 'KH10000',
    'customer codes may be reused by another user',
    $response[1]
);
$response = http('owner', 'POST', $api, [
    'name' => 'Duplicate Email',
    'customer_type' => 1,
    'email' => 'owner01@example.test',
]);
check(
    $response[0] === 422 && isset($response[1]['errors']['email']),
    'duplicate email is rejected within the same user',
    $response[1]
);
$response = http('owner', 'POST', $api, [
    'code' => 'KH00001',
    'name' => 'Duplicate Code',
    'customer_type' => 1,
    'email' => 'duplicate-code@example.test',
]);
check(
    $response[0] === 422 && isset($response[1]['errors']['code']),
    'duplicate code is rejected within the same user',
    $response[1]
);
$response = http('owner', 'POST', $api, [
    'name' => 'Duplicate Phone',
    'customer_type' => 1,
    'phone' => '09-0000.0001',
]);
check(
    $response[0] === 422 && isset($response[1]['errors']['phone']),
    'duplicate normalized phone is rejected within the same user',
    $response[1]
);
$response = http('other', 'POST', $api, [
    'code' => 'KH10001',
    'name' => 'Same email belongs to another tenant',
    'customer_type' => 1,
    'email' => 'owner01@example.test',
]);
check(
    $response[0] === 201,
    'duplicate email is allowed for a different user',
    $response[1]
);
$response = http('owner', 'POST', $api, [
    'name' => 'No Contact',
    'customer_type' => 1,
]);
check(
    $response[0] === 422 && isset($response[1]['errors']['contact']),
    'at least one contact method is required',
    $response[1]
);
$response = http('owner', 'POST', $api, [
    'name' => 'Invalid Phone',
    'customer_type' => 1,
    'phone' => '12345',
]);
check(
    $response[0] === 422 && isset($response[1]['errors']['phone']),
    'invalid phone is rejected',
    $response[1]
);

echo "Deletion and CSV export\n";
$response = http('owner', 'DELETE', "$api?id={$ownerCustomers[1]}");
check(
    $response[0] === 409 && ($response[1]['message'] ?? '') === 'Khách hàng đã có đơn hàng, không thể xóa.',
    'customer with cancelled order cannot be deleted',
    $response[1]
);
$response = http('owner', 'DELETE', "$api?id={$ownerCustomers[11]}");
$activityCount = (int) $pdo->query(
    'SELECT COUNT(*) FROM customer_activities WHERE user_id = ' . $ownerId . ' AND customer_id = ' . $ownerCustomers[11]
)->fetchColumn();
check($response[0] === 200 && $activityCount === 0, 'deleting customer removes owned activities in transaction', $response[1]);
$foreignCustomerId = (int) $pdo->query(
    'SELECT id FROM customers WHERE user_id = ' . $otherId . " AND code = 'KH00001'"
)->fetchColumn();
$response = http('owner', 'DELETE', "$api?id=$foreignCustomerId");
check(
    $response[0] === 404
        && (int) $pdo->query('SELECT COUNT(*) FROM customers WHERE id = ' . $foreignCustomerId . ' AND user_id = ' . $otherId)->fetchColumn() === 1,
    'cannot delete another user customer by changing ID',
    $response[1]
);
$csv = http('owner', 'GET', '/app/controller/customer_csv.php?q=KH00003');
$csvContent = is_string($csv[1]) ? $csv[1] : '';
$csvLines = preg_split('/\r\n|\n|\r/', substr($csvContent, 3));
$csvCustomer = str_getcsv($csvLines[1] ?? '', ',', '"', '');
check(
    $csv[0] === 200
        && str_starts_with($csvContent, "\xEF\xBB\xBF")
        && ($csvCustomer[1] ?? '') === "'=HYPERLINK(\"https://example.test\")"
        && ($csvCustomer[6] ?? '') === "'+SUM(1,1)"
        && !str_contains($csvContent, 'Other Contact'),
    'CSV export is UTF-8 BOM, formula-safe and owner-scoped',
    $csv[1]
);
$csv = http('owner', 'GET', '/app/controller/customer_csv.php?customer_type%5B%5D=3');
check($csv[0] === 422 && ($csv[1]['success'] ?? true) === false, 'CSV export rejects invalid filters', $csv[1]);
check_response(http('anon', 'GET', '/app/controller/customer_csv.php'), 401, 'Vui lòng đăng nhập.', 'CSV export requires login');

echo "Invalid parameters and roles\n";
foreach (['per_page=15', 'per_page=10.0', 'per_page[]=10', 'page=0', 'page=abc', 'q[]=search'] as $query) {
    $response = http('owner', 'GET', "$api?$query");
    check($response[0] === 422 && ($response[1]['success'] ?? false) === false, "$query -> 422", $response[1]);
}
add_admin('admin01', 'AdminPass1');
http('admin', 'POST', $loginPath, ['login_id' => 'admin01', 'password' => 'AdminPass1']);
check_response(http('admin', 'GET', $api), 403, 'Bạn không có quyền truy cập chức năng này.', 'admin session -> 403');

finish();