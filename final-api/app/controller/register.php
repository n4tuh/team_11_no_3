<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/mail.php';
require_once __DIR__ . '/../common/avatar.php';
require_once __DIR__ . '/../model/registration.php';

// No3 [User] Đăng ký tài khoản: NHẬP THÔNG TIN → XÁC NHẬN → HOÀN TẤT.
//
// Gửi multipart/form-data (vì có tệp avatar), các trường:
//   email, password, password_confirm, name, avatar (tệp, không bắt buộc)
//
// POST /app/controller/register.php?step=confirm
//   Bước NHẬP THÔNG TIN → XÁC NHẬN: chỉ kiểm tra dữ liệu, không lưu gì.
// POST /app/controller/register.php
//   Bước XÁC NHẬN → HOÀN TẤT: kiểm tra lại, INSERT, gửi email kích hoạt.
//   Giao diện giữ tệp avatar đã chọn ở trình duyệt và gửi lại ở bước này.

const REGISTER_ACTIVATION_HOURS = 24;
// Tài khoản chưa kích hoạt quá 1 ngày được coi là bỏ (batch sẽ xóa), cho phép đăng ký lại.
const REGISTER_STALE_SECONDS = 86400;

class RegisterController
{
    private RegistrationModel $model;

    public function __construct(RegistrationModel $model)
    {
        $this->model = $model;
    }

    /**
     * Bước 1 → 2: kiểm tra phía server, hợp lệ thì trả lại giá trị để hiển thị ở màn hình XÁC NHẬN.
     */
    public function confirm(array $input, ?array $avatar): void
    {
        $data = $this->validate($input, $avatar);
        json_response(true, 'Thông tin hợp lệ. Vui lòng xác nhận.', [
            'email' => $data['email'],
            'name' => $data['name'],
            'avatar' => avatar_is_selected($avatar) ? (string) $avatar['name'] : '',
        ]);
    }

    /**
     * Bước 2 → 3: lưu user (status = 0) và gửi email kích hoạt.
     */
    public function register(array $input, ?array $avatar): void
    {
        $data = $this->validate($input, $avatar);
        $now = time();
        $token = bin2hex(random_bytes(32));
        $avatarName = avatar_is_selected($avatar) ? avatar_save($avatar) : '';
        $oldAvatar = null;

        $db = $this->model->db();
        try {
            $db->beginTransaction();
            // Kiểm tra lại "không trùng" ngay trước khi lưu, khóa dòng để 2 request cùng lúc không chen nhau.
            $existing = $this->model->findByEmail($data['email'], true);
            if ($existing !== null) {
                if (!$this->isStale($existing, $now)) {
                    throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', ['email' => 'Email đã được đăng ký.']);
                }
                $this->model->deleteUnactivated((int) $existing['id']);
                $oldAvatar = (string) $existing['avatar'];
            }
            $userId = $this->model->create([
                'email' => $data['email'],
                'password' => password_hash($data['password'], PASSWORD_DEFAULT),
                'name' => $data['name'],
                'avatar' => $avatarName,
                'activation_token' => $token,
                'token_expired' => date('Y-m-d H:i:s', $now + REGISTER_ACTIVATION_HOURS * 3600),
                'created' => date('Y-m-d H:i:s', $now),
            ]);
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            avatar_delete($avatarName);
            // Trùng khóa duy nhất users.email do request khác vừa đăng ký cùng email.
            if ($exception instanceof PDOException && $exception->getCode() === '23000') {
                throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', ['email' => 'Email đã được đăng ký.']);
            }
            throw $exception;
        }
        avatar_delete($oldAvatar);

        if (!send_mail($data['email'], '[Quản lý khách hàng (CRM)] Kích hoạt tài khoản', $this->activationMail($data['name'], $token))) {
            // Gửi thất bại: xóa bản ghi vừa thêm để user đăng ký lại được ngay.
            $this->model->deleteUnactivated($userId);
            avatar_delete($avatarName);
            error_log('Register: cannot send activation email to user id ' . $userId);
            throw new ApiException(500, 'Không gửi được email kích hoạt, vui lòng thử lại sau.');
        }

        json_response(
            true,
            'Đăng ký thành công. Email kích hoạt đã được gửi tới ' . $data['email']
                . '. Vui lòng bấm vào liên kết trong email trong vòng 24 giờ.',
            ['email' => $data['email']],
            201
        );
    }

    /**
     * Kiểm tra 5 trường theo đặc tả No3, trả về dữ liệu đã chuẩn hóa hoặc ném lỗi 422.
     */
    private function validate(array $input, ?array $avatar): array
    {
        $errors = [];
        $email = self::text($input, 'email', true);
        $password = self::text($input, 'password', false);
        $passwordConfirm = self::text($input, 'password_confirm', false);
        $name = self::text($input, 'name', true);

        if ($email === '') {
            $errors['email'] = 'Hãy nhập email.';
        } elseif (mb_strlen($email, 'UTF-8') > 100) {
            $errors['email'] = 'Không nhập quá 100 ký tự.';
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Email không đúng định dạng.';
        } else {
            $existing = $this->model->findByEmail($email);
            if ($existing !== null && !$this->isStale($existing, time())) {
                $errors['email'] = 'Email đã được đăng ký.';
            }
        }

        if ($password === '') {
            $errors['password'] = 'Hãy nhập mật khẩu.';
        } elseif (mb_strlen($password, 'UTF-8') < 8 || mb_strlen($password, 'UTF-8') > 32) {
            $errors['password'] = 'Mật khẩu từ 8 đến 32 ký tự.';
        } elseif (!preg_match('/\p{L}/u', $password) || !preg_match('/\d/', $password)) {
            $errors['password'] = 'Mật khẩu phải có cả chữ và số.';
        }

        if ($passwordConfirm === '') {
            $errors['password_confirm'] = 'Hãy nhập lại mật khẩu.';
        } elseif ($passwordConfirm !== $password) {
            $errors['password_confirm'] = 'Mật khẩu nhập lại không khớp.';
        }

        if ($name === '') {
            $errors['name'] = 'Hãy nhập tên hiển thị.';
        } elseif (mb_strlen($name, 'UTF-8') > 50) {
            $errors['name'] = 'Không nhập quá 50 ký tự.';
        }

        $avatarError = avatar_validate($avatar);
        if ($avatarError !== null) {
            $errors['avatar'] = $avatarError;
        }

        if ($errors !== []) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
        }
        return ['email' => $email, 'password' => $password, 'name' => $name];
    }

    /**
     * Email đã có nhưng chưa kích hoạt và đăng ký quá 1 ngày (batch chưa kịp xóa).
     */
    private function isStale(array $user, int $now): bool
    {
        return (int) $user['status'] === 0
            && strtotime((string) $user['created']) <= $now - REGISTER_STALE_SECONDS;
    }

    private function activationMail(string $name, string $token): string
    {
        return "Xin chào {$name},\n\n"
            . 'Bạn vừa đăng ký tài khoản bằng email này. Bấm vào liên kết sau để kích hoạt '
            . "(hiệu lực 24 giờ; quá hạn tài khoản sẽ bị xóa):\n"
            . activation_url($token) . "\n\n"
            . "Nếu bạn không đăng ký, hãy bỏ qua email này.\n";
    }

    /**
     * Lấy chuỗi từ form; giá trị không phải chuỗi (mảng...) hoặc sai UTF-8 coi như rỗng.
     */
    private static function text(array $input, string $field, bool $trim): string
    {
        $value = $input[$field] ?? '';
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            return '';
        }
        return $trim ? trim($value) : $value;
    }
}

/**
 * Link kích hoạt trong email: trang Kích hoạt của giao diện Vue, trang này gọi API activate.php.
 */
function activation_url(string $token): string
{
    $configFile = __DIR__ . '/../../config.php';
    $config = is_file($configFile) ? (require $configFile) : [];
    $base = rtrim((string) ($config['app']['frontend_url'] ?? 'http://localhost:5173'), '/');
    return $base . '/activate?token=' . urlencode($token);
}

// Chạy từ final-api: php -S 127.0.0.1:8000
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    require_method(['POST']);
    // Không cần đăng nhập; user đang đăng nhập thì giao diện chuyển sang Hồ sơ.
    if (current_session_user() !== null) {
        throw new ApiException(409, 'Bạn đã đăng nhập. Chuyển sang màn hình Hồ sơ.');
    }
    $controller = new RegisterController(new RegistrationModel(db()));
    if (($_GET['step'] ?? '') === 'confirm') {
        $controller->confirm($_POST, $_FILES['avatar'] ?? null);
    } else {
        $controller->register($_POST, $_FILES['avatar'] ?? null);
    }
}
