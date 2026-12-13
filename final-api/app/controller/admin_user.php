<?php
declare(strict_types=1);

// API màn hình [Admin] Quản lý user (No2). Chỉ admin gọi được.
//
//   GET    admin_user.php?status=&q=&reset_requested=1&page=1&per_page=10   danh sách
//   PUT    admin_user.php?id=5   body {"action": "lock" | "unlock" | "reset_password"}
//   DELETE admin_user.php?id=5
//
// Mọi request đều qua require_admin(): chưa đăng nhập 401, session user 403.

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/../common/mail.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/admin_user.php';

const ADMIN_USER_PER_PAGE_OPTIONS = [10, 20];
const ADMIN_USER_AVATAR_DIR = __DIR__ . '/../../web/avatar';

class AdminUserController
{
    private AdminUserModel $model;
    /** @var callable(string, string, string): bool */
    private $mailer;
    private string $avatarDir;

    public function __construct(AdminUserModel $model, callable $mailer, string $avatarDir)
    {
        $this->model = $model;
        $this->mailer = $mailer;
        $this->avatarDir = $avatarDir;
    }

    public function index(array $query): void
    {
        $filters = admin_user_filters($query);
        $page = positive_integer($query['page'] ?? 1, 'page');
        if ($page > 1000000) {
            throw new ApiException(422, 'Trang không hợp lệ.', ['page' => 'Trang không hợp lệ.']);
        }
        $perPage = $query['per_page'] ?? ADMIN_USER_PER_PAGE_OPTIONS[0];
        if (!is_string($perPage) && !is_int($perPage)
            || !in_array((int) $perPage, ADMIN_USER_PER_PAGE_OPTIONS, true)
            || (string) (int) $perPage !== (string) $perPage) {
            throw new ApiException(422, 'Số dòng mỗi trang chỉ được là 10 hoặc 20.', [
                'per_page' => 'Số dòng mỗi trang chỉ được là 10 hoặc 20.',
            ]);
        }
        json_response(true, 'Đã tải danh sách user.', $this->model->search($filters, $page, (int) $perPage));
    }

    public function update(int $id, array $input): void
    {
        $action = $input['action'] ?? null;
        switch ($action) {
            case 'lock':
                $this->changeStatus($id, AdminUserModel::STATUS_ACTIVE, AdminUserModel::STATUS_LOCKED, 'Đã khóa tài khoản {email}.');
                break;
            case 'unlock':
                $this->changeStatus($id, AdminUserModel::STATUS_LOCKED, AdminUserModel::STATUS_ACTIVE, 'Đã mở khóa tài khoản {email}.');
                break;
            case 'reset_password':
                $this->resetPassword($id);
                break;
            default:
                throw new ApiException(422, 'Thao tác không hợp lệ.', [
                    'action' => 'Chỉ nhận lock, unlock hoặc reset_password.',
                ]);
        }
    }

    public function destroy(int $id): void
    {
        $user = $this->requireUser($id);
        if ($this->model->hasCustomers($id)) {
            throw new ApiException(409, 'User đã có dữ liệu khách hàng, không thể xóa. Hãy khóa tài khoản.');
        }

        $avatar = $this->model->deleteWithoutCustomers($id);
        if ($avatar === null) {
            // Bị xóa hoặc vừa có khách hàng giữa lúc kiểm tra và lúc xóa.
            if ($this->model->find($id) === null) {
                throw new ApiException(404, 'Không tìm thấy user.');
            }
            throw new ApiException(409, 'User đã có dữ liệu khách hàng, không thể xóa. Hãy khóa tài khoản.');
        }

        $this->deleteAvatarFile($avatar);
        json_response(true, 'Đã xóa tài khoản ' . $user['email'] . '.');
    }

    private function changeStatus(int $id, int $from, int $to, string $message): void
    {
        $user = $this->requireUser($id);
        if (!$this->model->changeStatus($id, $from, $to)) {
            // Trạng thái đã khác lúc admin mở danh sách (admin khác vừa xử lý, hoặc user chưa kích hoạt).
            throw new ApiException(409, 'Trạng thái tài khoản đã thay đổi. Hãy tải lại danh sách.');
        }
        json_response(true, str_replace('{email}', $user['email'], $message), $this->model->find($id));
    }

    private function resetPassword(int $id): void
    {
        $user = $this->requireUser($id);
        if ($user['reset_requested'] !== 1) {
            throw new ApiException(409, 'Yêu cầu cấp lại mật khẩu đã được xử lý. Hãy tải lại danh sách.');
        }

        // Mật khẩu gốc chỉ nằm trong biến tạm này để gửi email: không lưu DB, không ghi log, không trả về.
        $password = generate_password(10);
        $db = $this->model->db();
        $db->beginTransaction();
        try {
            if (!$this->model->resetPassword($id, password_hash($password, PASSWORD_DEFAULT))) {
                $db->rollBack();
                throw new ApiException(409, 'Yêu cầu cấp lại mật khẩu đã được xử lý. Hãy tải lại danh sách.');
            }

            $sent = false;
            try {
                $sent = (bool) ($this->mailer)($user['email'], ...reset_password_email($user['name'], $password));
            } catch (Throwable $exception) {
                // Không ghi message của exception: thư viện gửi mail có thể chép cả nội dung thư vào đó.
                error_log('Reset password: mail exception ' . get_class($exception) . ' for user id ' . $id);
            }
            if (!$sent) {
                $db->rollBack();
                error_log('Reset password: could not send email to user id ' . $id);
                throw new ApiException(500, 'Không gửi được email, vui lòng thử lại.');
            }

            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $exception;
        } finally {
            unset($password);
        }

        json_response(true, 'Đã gửi mật khẩu mới tới ' . $user['email'] . '.', $this->model->find($id));
    }

    private function requireUser(int $id): array
    {
        $user = $this->model->find($id);
        if ($user === null) {
            throw new ApiException(404, 'Không tìm thấy user.');
        }
        return $user;
    }

    private function deleteAvatarFile(string $avatar): void
    {
        // Chỉ nhận tên tệp thuần (không có / \ ..) để không xóa nhầm tệp ngoài web/avatar.
        if ($avatar === '' || !preg_match('/\A[A-Za-z0-9][A-Za-z0-9._-]{0,249}\z/', $avatar)) {
            return;
        }
        $path = $this->avatarDir . '/' . $avatar;
        if (is_file($path) && !unlink($path)) {
            error_log('Delete user: could not remove avatar file ' . $avatar);
        }
    }
}

/**
 * Đọc bộ lọc tìm kiếm: status (0/1/2 hoặc bỏ trống), q (email / tên), reset_requested (1 = chỉ user đang yêu cầu).
 */
function admin_user_filters(array $query): array
{
    $status = $query['status'] ?? '';
    if ($status === '') {
        $status = null;
    } elseif (is_string($status) && in_array($status, ['0', '1', '2'], true)) {
        $status = (int) $status;
    } else {
        throw new ApiException(422, 'Trạng thái không hợp lệ.', ['status' => 'Trạng thái không hợp lệ.']);
    }

    $reset = $query['reset_requested'] ?? '';
    if (!is_string($reset) || !in_array($reset, ['', '0', '1'], true)) {
        throw new ApiException(422, 'Yêu cầu reset không hợp lệ.', ['reset_requested' => 'Chỉ nhận 0 hoặc 1.']);
    }

    return [
        'status' => $status,
        'keyword' => search_keyword($query),
        'reset_requested' => $reset === '1',
    ];
}

/**
 * Sinh mật khẩu ngẫu nhiên gồm chữ hoa, chữ thường, số (mỗi loại ít nhất 1 ký tự) bằng random_int().
 */
function generate_password(int $length = 10): string
{
    $groups = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnopqrstuvwxyz', '23456789'];
    $all = implode('', $groups);
    $chars = [];
    foreach ($groups as $group) {
        $chars[] = $group[random_int(0, strlen($group) - 1)];
    }
    while (count($chars) < $length) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    // Xáo trộn Fisher–Yates bằng random_int() (shuffle() không dùng nguồn ngẫu nhiên an toàn).
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

/**
 * Tiêu đề và nội dung email mật khẩu mới theo đặc tả No2 mục 2.4.
 * @return array{0: string, 1: string}
 */
function reset_password_email(string $name, string $password): array
{
    $subject = '[Quản lý khách hàng (CRM)] Mật khẩu mới của bạn';
    $body = "Xin chào {$name},\n"
        . "Theo yêu cầu của bạn, quản trị viên đã cấp lại mật khẩu.\n"
        . "Mật khẩu mới: {$password}\n"
        . "Hãy đăng nhập và đổi mật khẩu ngay tại màn hình Hồ sơ.\n"
        . "Nếu bạn không yêu cầu, hãy liên hệ quản trị viên.\n";
    return [$subject, $body];
}

// Chỉ chạy khi gọi thẳng tệp này: /app/controller/admin_user.php
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'PUT', 'DELETE']);
    require_admin();

    $id = isset($_GET['id']) ? positive_integer($_GET['id'], 'id') : null;
    if ($method !== 'GET' && $id === null) {
        throw new ApiException(422, 'Thiếu ID user.', ['id' => 'Hãy truyền ID user.']);
    }

    $controller = new AdminUserController(new AdminUserModel(db()), 'send_mail', ADMIN_USER_AVATAR_DIR);
    switch ($method) {
        case 'GET':
            $controller->index($_GET);
            break;
        case 'PUT':
            $controller->update($id, read_json_body());
            break;
        case 'DELETE':
            $controller->destroy($id);
            break;
    }
}
