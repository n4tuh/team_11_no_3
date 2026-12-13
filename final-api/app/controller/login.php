<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../model/login.php';

// No1 Login: one login form for users (email) and admins (login_id).
//   POST   /app/controller/login.php   {"login_id": "...", "password": "..."}  log in
//   GET    /app/controller/login.php   who is logged in (for the Vue header / router)
//   DELETE /app/controller/login.php   log out
class LoginController
{
    public const WRONG_MESSAGE = 'Tài khoản hoặc mật khẩu không đúng.';

    private LoginModel $model;

    public function __construct(LoginModel $model)
    {
        $this->model = $model;
    }

    public function login(array $input): void
    {
        [$loginId, $password] = validate_login($input);

        // Step 1-2: always look in users first (users log in with their email).
        $user = $this->model->findUserByEmail($loginId);
        if ($user !== null) {
            if (!password_verify($password, $user['password'])) {
                throw new ApiException(401, self::WRONG_MESSAGE);
            }
            $status = (int) $user['status'];
            if ($status === 0) {
                throw new ApiException(403, 'Tài khoản chưa được kích hoạt. Vui lòng kiểm tra email.');
            }
            if ($status !== 1) {
                throw new ApiException(403, 'Tài khoản đã bị khóa. Vui lòng liên hệ quản trị viên.');
            }
            $this->model->updateLastLogin((int) $user['id']);
            $session = login_session('user', [
                'id' => (int) $user['id'],
                'email' => $user['email'],
                'name' => $user['name'],
                'avatar' => (string) $user['avatar'],
            ]);
            json_response(true, 'Đăng nhập thành công.', $session);
        }

        // Step 3: admins (login_id, actived_flag = 1). Passwords are password_hash() values.
        $admin = $this->model->findActiveAdmin($loginId);
        // Verify against a dummy hash when there is no admin so both cases take the same time.
        $hash = $admin['password'] ?? '$2y$10$mkRN2S2omxqFVODf2G1PTeXtnz44RJUdF0Kj3y/0skd9u2jOTAea2';
        if (!password_verify($password, $hash) || $admin === null) {
            throw new ApiException(401, self::WRONG_MESSAGE);
        }
        $session = login_session('admin', ['id' => (int) $admin['id'], 'login_id' => $admin['login_id']]);
        json_response(true, 'Đăng nhập thành công.', $session);
    }

    public function current(): void
    {
        start_session();
        if (isset($_SESSION['admin'])) {
            json_response(true, 'Đang đăng nhập.', require_admin());
        }
        json_response(true, 'Đang đăng nhập.', require_user());
    }

    public function logout(): void
    {
        destroy_session();
        json_response(true, 'Đã đăng xuất.');
    }
}

/**
 * Validate the login form (spec No1, 1) Đặc tả giao diện). Returns [login_id, password].
 */
function validate_login(array $input): array
{
    $loginId = $input['login_id'] ?? '';
    $password = $input['password'] ?? '';
    $errors = [];

    if (!is_string($loginId) || trim($loginId) === '') {
        $errors['login_id'] = 'Hãy nhập login id';
    } elseif (mb_strlen(trim($loginId), 'UTF-8') < 4) {
        $errors['login_id'] = 'Hãy nhập login id tối thiểu 4 ký tự';
    }
    if (!is_string($password) || $password === '') {
        $errors['password'] = 'Hãy nhập password';
    } elseif (mb_strlen($password, 'UTF-8') < 6) {
        $errors['password'] = 'Hãy nhập mật khẩu tối thiểu 6 ký tự';
    }
    if ($errors !== []) {
        throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
    }

    $loginId = trim($loginId);
    // Longer than any email / login_id column: cannot exist.
    if (mb_strlen($loginId, 'UTF-8') > 100 || strlen($password) > 255) {
        throw new ApiException(401, LoginController::WRONG_MESSAGE);
    }
    return [$loginId, $password];
}

// Execute requests only when this controller is called directly.
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'POST', 'DELETE']);
    $controller = new LoginController(new LoginModel(db()));
    switch ($method) {
        case 'GET':
            $controller->current();
            break;
        case 'POST':
            $controller->login(read_json_body());
            break;
        case 'DELETE':
            $controller->logout();
            break;
    }
}
