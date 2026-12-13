<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../model/activation.php';

// No4 [User] Kích hoạt email. Không cần đăng nhập.
//
// Link trong email mở trang Kích hoạt của giao diện Vue: {frontend_url}/activate?token=...
// Trang đó gọi API này:
//   POST /app/controller/activate.php   body JSON: {"token": "..."}
// Dùng POST (không dùng GET) để trình quét link của hộp thư không tự kích hoạt thay user.
//
// Kết quả (khóa "result" nằm trong data khi thành công, trong errors khi lỗi; giao diện dùng nó để chọn link):
//   200 success  "Kích hoạt tài khoản thành công. Bạn có thể đăng nhập."      + link Đăng nhập
//   400 invalid  "Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng."
//   410 expired  "Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại."        + link Đăng ký

class ActivateController
{
    private ActivationModel $model;

    public function __construct(ActivationModel $model)
    {
        $this->model = $model;
    }

    public function activate(mixed $token): void
    {
        $invalid = new ApiException(400, 'Liên kết kích hoạt không hợp lệ hoặc đã được sử dụng.', ['result' => 'invalid']);
        // Token luôn là 64 ký tự hex (bin2hex(random_bytes(32))); khác dạng thì khỏi truy vấn.
        if (!is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
            throw $invalid;
        }

        $user = $this->model->findByToken($token);
        if ($user === null) {
            throw $invalid;
        }

        if ((int) $user['expired'] === 1) {
            // Không gửi lại link: batch sẽ xóa tài khoản, user đăng ký lại bằng cùng email.
            throw new ApiException(410, 'Liên kết kích hoạt đã hết hạn. Vui lòng đăng ký lại.', ['result' => 'expired']);
        }

        if (!$this->model->activate((int) $user['id'], $token)) {
            throw $invalid;
        }
        json_response(true, 'Kích hoạt tài khoản thành công. Bạn có thể đăng nhập.', ['result' => 'success']);
    }
}

// Chạy từ final-api: php -S 127.0.0.1:8000
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    require_method(['POST']);
    $input = read_json_body();
    (new ActivateController(new ActivationModel(db())))->activate($input['token'] ?? null);
}
