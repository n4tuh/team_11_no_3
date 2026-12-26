<?php
declare(strict_types=1);

require_once __DIR__ . '/../common/api.php';
require_once __DIR__ . '/../common/db.php';
require_once __DIR__ . '/../common/auth.php';
require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../model/customer.php';

const CUSTOMER_PER_PAGE_OPTIONS = [10, 20];

class CustomerController
{
    private CustomerModel $model;
    private int $userId;

    public function __construct(CustomerModel $model, int $userId)
    {
        $this->model = $model;
        $this->userId = $userId;
    }

    public function index(array $query): void
    {
        $filters = customer_filter_params($query);
        $page = positive_integer($query['page'] ?? 1, 'page');
        if ($page > 1000000) {
            throw new ApiException(422, 'Trang không hợp lệ.', ['page' => 'Trang không hợp lệ.']);
        }

        $perPage = $query['per_page'] ?? CUSTOMER_PER_PAGE_OPTIONS[0];
        if ((!is_string($perPage) && !is_int($perPage))
            || !in_array((int) $perPage, CUSTOMER_PER_PAGE_OPTIONS, true)
            || (string) (int) $perPage !== (string) $perPage) {
            throw new ApiException(422, 'Số dòng mỗi trang chỉ được là 10 hoặc 20.', [
                'per_page' => 'Số dòng mỗi trang chỉ được là 10 hoặc 20.',
            ]);
        }

        json_response(
            true,
            'Đã tải danh sách khách hàng.',
            $this->model->search($this->userId, $filters, $page, (int) $perPage)
        );
    }

    public function destroy(int $customerId): void
    {
        if (!$this->model->delete($this->userId, $customerId)) {
            throw new ApiException(404, 'Không tìm thấy khách hàng.');
        }
        json_response(true, 'Đã xóa khách hàng.');
    }

    public function store(array $input): void
    {
        $data = $this->validateRegistration($input);
        $db = $this->model->db();

        try {
            $db->beginTransaction();
            if (!$this->model->lockActiveUser($this->userId)) {
                throw new ApiException(401, 'Phiên đăng nhập đã hết hiệu lực. Vui lòng đăng nhập lại.');
            }

            $errors = $this->duplicateErrors($data);
            if ($errors !== []) {
                throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
            }

            if ($data['code'] === '') {
                $data['code'] = $this->model->nextCode($this->userId);
            }
            $customer = $this->model->create($this->userId, $data);
            $db->commit();
        } catch (Throwable $exception) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($exception instanceof PDOException && $exception->getCode() === '23000') {
                $errors = $this->duplicateErrors($data);
                if ($errors !== []) {
                    throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
                }
                throw new ApiException(409, 'Thông tin khách hàng vừa được thay đổi. Vui lòng thử lại.');
            }
            throw $exception;
        }

        json_response(true, 'Đã đăng ký khách hàng.', $customer, 201);
    }

    private function duplicateErrors(array $data): array
    {
        $errors = [];
        foreach (['code', 'email', 'phone'] as $field) {
            if ($data[$field] === null || $data[$field] === '') {
                continue;
            }
            $duplicate = $this->model->findDuplicate($this->userId, $field, $data[$field]);
            if ($duplicate === null) {
                continue;
            }

            $errors[$field] = match ($field) {
                'code' => 'Mã khách hàng đã tồn tại.',
                'email' => 'Email đã có ở khách hàng ' . $duplicate['code'] . ' – ' . $duplicate['name'] . '.',
                'phone' => 'Số điện thoại đã có ở khách hàng ' . $duplicate['code'] . ' – ' . $duplicate['name'] . '.',
            };
        }
        return $errors;
    }

    private function validateRegistration(array $input): array
    {
        $errors = [];
        $code = $this->textInput($input, 'code', $errors);
        $name = $this->textInput($input, 'name', $errors);
        $type = $input['customer_type'] ?? null;
        $email = strtolower($this->textInput($input, 'email', $errors));
        $phoneInput = $this->textInput($input, 'phone', $errors);
        $facebook = $this->textInput($input, 'facebook_url', $errors);
        $note = $this->textInput($input, 'note', $errors);

        if ($code !== '' && mb_strlen($code, 'UTF-8') > 20) {
            $errors['code'] = 'Không nhập quá 20 ký tự.';
        } elseif ($code !== '' && preg_match('/\A[A-Z0-9-]+\z/', $code) !== 1) {
            $errors['code'] = 'Mã chỉ gồm chữ in hoa, số và dấu gạch ngang.';
        }

        if ($name === '') {
            $errors['name'] = 'Hãy nhập tên khách hàng.';
        } elseif (mb_strlen($name, 'UTF-8') > 100) {
            $errors['name'] = 'Không nhập quá 100 ký tự.';
        }

        if ($type !== 1 && $type !== 2 && $type !== '1' && $type !== '2') {
            $errors['customer_type'] = 'Hãy chọn phân loại.';
        } else {
            $type = (int) $type;
        }

        if ($email !== '' && mb_strlen($email, 'UTF-8') > 100) {
            $errors['email'] = 'Không nhập quá 100 ký tự.';
        } elseif ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Email không đúng định dạng.';
        }

        $phone = str_replace([' ', '.', '-'], '', $phoneInput);
        if ($phone !== '' && preg_match('/\A0[0-9]{9,10}\z/', $phone) !== 1) {
            $errors['phone'] = 'Số điện thoại phải gồm 10–11 chữ số và bắt đầu bằng 0.';
        }

        if ($facebook !== '' && mb_strlen($facebook, 'UTF-8') > 255) {
            $errors['facebook_url'] = 'Không nhập quá 255 ký tự.';
        } elseif ($facebook !== '' && preg_match(
            '~\A(?:https://facebook\.com/|https://www\.facebook\.com/|https://fb\.com/)~i',
            $facebook
        ) !== 1) {
            $errors['facebook_url'] = 'Link Facebook không hợp lệ.';
        }

        if (mb_strlen($note, 'UTF-8') > 1000) {
            $errors['note'] = 'Không nhập quá 1000 ký tự.';
        }

        if ($errors === [] && $email === '' && $phone === '' && $facebook === '') {
            $errors['contact'] = 'Hãy nhập ít nhất một thông tin liên hệ (email, số điện thoại hoặc Facebook).';
        }
        if ($errors !== []) {
            throw new ApiException(422, 'Vui lòng kiểm tra lại thông tin.', $errors);
        }

        return [
            'code' => $code,
            'name' => $name,
            'customer_type' => $type,
            'email' => $email === '' ? null : $email,
            'phone' => $phone === '' ? null : $phone,
            'facebook_url' => $facebook === '' ? null : $facebook,
            'note' => $note === '' ? null : $note,
        ];
    }

    private function textInput(array $input, string $field, array &$errors): string
    {
        $value = $input[$field] ?? '';
        if ($value === null) {
            return '';
        }
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
            $errors[$field] = 'Giá trị không hợp lệ.';
            return '';
        }
        return trim($value);
    }
}

function customer_filter_params(array $query): array
{
    $keyword = search_keyword($query);
    $types = $query['customer_type'] ?? [];
    if ($types === '' || $types === null) {
        $types = [];
    } elseif (!is_array($types)) {
        $types = [$types];
    }
    $validatedTypes = [];
    foreach ($types as $type) {
        if ((!is_string($type) && !is_int($type)) || !in_array((string) $type, ['1', '2'], true)) {
            throw new ApiException(422, 'Phân loại khách hàng không hợp lệ.', [
                'customer_type' => 'Chỉ nhận 1 (Lead) hoặc 2 (Khách hàng).',
            ]);
        }
        $validatedTypes[] = (int) $type;
    }

    $createdFrom = customer_date_filter($query['created_from'] ?? '', 'created_from');
    $createdTo = customer_date_filter($query['created_to'] ?? '', 'created_to');
    if ($createdFrom !== null && $createdTo !== null && $createdFrom > $createdTo) {
        throw new ApiException(422, 'Vui lòng kiểm tra lại điều kiện tìm kiếm.', [
            'created_from' => 'Ngày tạo từ phải trước hoặc bằng Ngày tạo đến.',
        ]);
    }

    $needsContact = $query['needs_contact'] ?? '';
    if (!is_string($needsContact) && !is_int($needsContact)) {
        throw new ApiException(422, 'Điều kiện cần chăm sóc không hợp lệ.', [
            'needs_contact' => 'Chỉ nhận 0 hoặc 1.',
        ]);
    }
    if (!in_array((string) $needsContact, ['', '0', '1'], true)) {
        throw new ApiException(422, 'Điều kiện cần chăm sóc không hợp lệ.', [
            'needs_contact' => 'Chỉ nhận 0 hoặc 1.',
        ]);
    }

    return [
        'keyword' => $keyword,
        'customer_type' => array_values(array_unique($validatedTypes)),
        'created_from' => $createdFrom,
        'created_to' => $createdTo,
        'needs_contact' => (string) $needsContact === '1',
    ];
}

function customer_date_filter(mixed $value, string $field): ?string
{
    if ($value === '') {
        return null;
    }
    if (!is_string($value)) {
        throw new ApiException(422, 'Ngày tìm kiếm không hợp lệ.', [$field => 'Dùng định dạng YYYY-MM-DD.']);
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if ($date === false
        || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        || $date->format('Y-m-d') !== $value
        || $value < '1000-01-01') {
        throw new ApiException(422, 'Ngày tìm kiếm không hợp lệ.', [$field => 'Dùng ngày hợp lệ theo định dạng YYYY-MM-DD.']);
    }
    return $value;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === realpath(__FILE__)) {
    api_init();
    $method = require_method(['GET', 'POST', 'DELETE']);
    $user = require_user();
    $controller = new CustomerController(new CustomerModel(db()), (int) $user['id']);
    if ($method === 'GET') {
        $controller->index($_GET);
    } elseif ($method === 'POST') {
        $controller->store(read_json_body());
    } else {
        if (!isset($_GET['id'])) {
            throw new ApiException(422, 'Thiếu ID khách hàng.', ['id' => 'Hãy truyền ID khách hàng.']);
        }
        $controller->destroy(positive_integer($_GET['id'], 'id'));
    }
}