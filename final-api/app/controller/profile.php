<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/avatar.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/profile.php';

// No5 [User] Hồ sơ.
//   GET  profile.php                 Xem hồ sơ của chính mình
//   POST profile.php                 Cập nhật tên + avatar (multipart/form-data: name, avatar)
//   PUT  profile.php?action=password Đổi mật khẩu (JSON: current_password, new_password, new_password_confirm)
// Không nhận id trên URL / form: id luôn lấy từ session qua require_user().

function profile_avatar_url(string $avatar): ?string
{
    return $avatar === '' ? null : '/web/avatar/' . rawurlencode($avatar);
}

function profile_validate_name(mixed $value, array &$errors): string
{
    $name = is_string($value) ? trim($value) : '';
    if (is_string($value) && !mb_check_encoding($value, 'UTF-8')) {
        $errors['name'] = 'Hãy nhập tên hiển thị.';
    } elseif ($name === '') {
        $errors['name'] = 'Hãy nhập tên hiển thị.';
    } elseif (mb_strlen($name, 'UTF-8') > 50) {
        $errors['name'] = 'Không nhập quá 50 ký tự.';
    }
    return $name;
}

/** Kiểm tra mật khẩu mới theo đặc tả: 8–32 ký tự, có cả chữ và số. Trả về câu lỗi hoặc null. */
function profile_password_rule_error(string $password): ?string
{
    $length = mb_strlen($password, 'UTF-8');
    if ($length < 8 || $length > 32) {
        return 'Mật khẩu từ 8 đến 32 ký tự.';
    }
    if (!preg_match('/\p{L}/u', $password) || !preg_match('/\d/', $password)) {
        return 'Mật khẩu phải có cả chữ và số.';
    }
    return null;
}

class ProfileController
{
    private ProfileModel $model;
    private int $userId;

    public function __construct(ProfileModel $model, int $userId)
    {
        $this->model = $model;
        $this->userId = $userId;
    }

    private function current(): array
    {
        $profile = $this->model->find($this->userId);
        if ($profile === null) {
            throw new ApiException(401, 'Bạn chưa đăng nhập.');
        }
        $profile['avatar_url'] = profile_avatar_url($profile['avatar']);
        return $profile;
    }

    public function show(): void
    {
        json_response(true, 'Đã tải hồ sơ.', $this->current());
    }

    public function update(array $post, array $files): void
    {
        $errors = [];
        $name = profile_validate_name($post['name'] ?? null, $errors);
        $file = $files['avatar'] ?? null;
        $avatarError = avatar_validate($file);
        if ($avatarError !== null) {
            $errors['avatar'] = $avatarError;
        }
        if ($errors !== []) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
        }

        $old = $this->current();
        // Bỏ trống avatar = giữ ảnh cũ.
        $newAvatar = avatar_is_selected($file) ? avatar_save($file) : null;
        try {
            $ok = $this->model->updateProfile($this->userId, $name, $newAvatar);
        } catch (Throwable $exception) {
            if ($newAvatar !== null) {
                avatar_delete($newAvatar);
            }
            throw $exception;
        }
        if (!$ok) {
            if ($newAvatar !== null) {
                avatar_delete($newAvatar);
            }
            throw new ApiException(401, 'Bạn chưa đăng nhập.');
        }
        if ($newAvatar !== null && $old['avatar'] !== $newAvatar) {
            avatar_delete($old['avatar']);
        }

        $profile = $this->current();
        // Header đọc từ session: cập nhật lại để tên / avatar mới hiện ngay.
        $_SESSION['user']['name'] = $profile['name'];
        $_SESSION['user']['avatar'] = $profile['avatar'];
        json_response(true, 'Đã cập nhật hồ sơ.', $profile);
    }

    public function changePassword(array $input): void
    {
        $current = $input['current_password'] ?? '';
        $new = $input['new_password'] ?? '';
        $confirm = $input['new_password_confirm'] ?? '';
        foreach (['current', 'new', 'confirm'] as $var) {
            if (!is_string($$var)) {
                $$var = '';
            }
        }

        $errors = [];
        $hash = $this->model->passwordHash($this->userId);
        if ($hash === null) {
            throw new ApiException(401, 'Bạn chưa đăng nhập.');
        }

        if ($current === '') {
            $errors['current_password'] = 'Hãy nhập mật khẩu hiện tại.';
        } elseif (!password_verify($current, $hash)) {
            $errors['current_password'] = 'Mật khẩu hiện tại không đúng.';
        }

        if ($new === '') {
            $errors['new_password'] = 'Hãy nhập mật khẩu mới.';
        } elseif (($rule = profile_password_rule_error($new)) !== null) {
            $errors['new_password'] = $rule;
        } elseif (password_verify($new, $hash)) {
            $errors['new_password'] = 'Mật khẩu mới phải khác mật khẩu hiện tại.';
        }

        if ($confirm === '') {
            $errors['new_password_confirm'] = 'Hãy nhập lại mật khẩu mới.';
        } elseif ($confirm !== $new) {
            $errors['new_password_confirm'] = 'Mật khẩu nhập lại không khớp.';
        }

        if ($errors !== []) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
        }

        $this->model->updatePassword($this->userId, password_hash($new, PASSWORD_DEFAULT));
        session_regenerate_id(true);
        json_response(true, 'Đã đổi mật khẩu.');
    }
}

// Chỉ xử lý request khi file này được gọi trực tiếp.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'POST', 'PUT']);
    if (isset($_GET['id']) || isset($_POST['id'])) {
        throw new ApiException(400, 'Hồ sơ không nhận tham số id.');
    }
    $action = $_GET['action'] ?? '';

    // Tệp vượt post_max_size: PHP bỏ trống $_POST và $_FILES, báo đúng lỗi dung lượng thay vì "Hãy nhập tên".
    if ($method === 'POST' && $_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', ['avatar' => AVATAR_ERROR_SIZE]);
    }

    $user = require_user();
    $controller = new ProfileController(new ProfileModel(db()), (int) $user['id']);
    if ($method === 'GET' && $action === '') {
        $controller->show();
    } elseif ($method === 'POST' && $action === '') {
        $controller->update($_POST, $_FILES);
    } elseif ($method === 'PUT' && $action === 'password') {
        $controller->changePassword(read_json_body());
    } else {
        throw new ApiException(400, 'Thao tác không hợp lệ.');
    }
}
