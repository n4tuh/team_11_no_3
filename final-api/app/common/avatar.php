<?php
declare(strict_types=1);

// Kiểm tra, lưu và xóa ảnh avatar trong final-api/web/avatar (dùng cho Đăng ký và Hồ sơ).
// DB chỉ lưu tên tệp (users.avatar); rỗng = ảnh mặc định.
//
// Cách dùng:
//   $error = avatar_validate($_FILES['avatar'] ?? null);   // null = hợp lệ hoặc không chọn tệp
//   $name  = avatar_is_selected($_FILES['avatar'] ?? null) ? avatar_save($_FILES['avatar']) : '';
//   avatar_delete($oldName);                               // xóa an toàn, tệp không có thì bỏ qua

const AVATAR_MAX_BYTES = 2 * 1024 * 1024;

// Đuôi tệp cho phép => kiểu MIME thật tương ứng (đọc bằng finfo từ nội dung tệp).
const AVATAR_TYPES = [
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
];

const AVATAR_ERROR_TYPE = 'Avatar phải là ảnh jpg, jpeg, png hoặc gif.';
const AVATAR_ERROR_SIZE = 'Avatar không vượt quá 2MB.';

function avatar_dir(): string
{
    return dirname(__DIR__, 2) . '/web/avatar';
}

/**
 * Người dùng có chọn tệp avatar hay không (Avatar không bắt buộc).
 */
function avatar_is_selected(?array $file): bool
{
    return is_array($file) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
}

/**
 * Trả về câu lỗi theo đặc tả, hoặc null nếu hợp lệ / không chọn tệp.
 * Kiểm tra cả phần mở rộng lẫn MIME thật để tệp .php đổi tên thành .jpg bị từ chối.
 */
function avatar_validate(?array $file): ?string
{
    if (!avatar_is_selected($file)) {
        return null;
    }
    // Nhiều tệp cùng tên trường (avatar[]) thì không nhận.
    if (!is_int($file['error']) || !is_string($file['name'] ?? null) || !is_string($file['tmp_name'] ?? null)) {
        return AVATAR_ERROR_TYPE;
    }
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        return AVATAR_ERROR_SIZE;
    }
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return AVATAR_ERROR_TYPE;
    }

    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!isset(AVATAR_TYPES[$extension])) {
        return AVATAR_ERROR_TYPE;
    }
    $size = filesize($file['tmp_name']);
    if ($size === false || $size > AVATAR_MAX_BYTES) {
        return AVATAR_ERROR_SIZE;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if ($mime !== AVATAR_TYPES[$extension]) {
        return AVATAR_ERROR_TYPE;
    }
    return null;
}

/**
 * Lưu tệp đã qua avatar_validate() với tên mới uniqid() và trả về tên tệp để lưu DB.
 */
function avatar_save(array $file): string
{
    $dir = avatar_dir();
    if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
        throw new RuntimeException('Cannot create avatar directory: ' . $dir);
    }
    $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    do {
        $name = uniqid() . '.' . $extension;
    } while (is_file($dir . '/' . $name));

    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        throw new RuntimeException('Cannot move uploaded avatar.');
    }
    return $name;
}

/**
 * Xóa tệp avatar cũ. Chỉ nhận tên tệp (không có đường dẫn) nằm trong web/avatar.
 */
function avatar_delete(?string $name): void
{
    if ($name === null || $name === '' || basename($name) !== $name || $name[0] === '.') {
        return;
    }
    $path = avatar_dir() . '/' . $name;
    if (is_file($path)) {
        @unlink($path);
    }
}
