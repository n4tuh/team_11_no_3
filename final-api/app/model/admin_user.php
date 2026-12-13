<?php
declare(strict_types=1);

// Truy vấn bảng users cho màn hình [Admin] Quản lý user (No2).
// Model chỉ làm việc với DB: không đọc $_GET/$_POST, không trả JSON, không gửi email.
class AdminUserModel
{
    public const STATUS_INACTIVE = 0;
    public const STATUS_ACTIVE = 1;
    public const STATUS_LOCKED = 2;

    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Danh sách users theo bộ lọc, sắp created giảm dần.
     * $filters: status (int|null), keyword (string), reset_requested (bool).
     */
    public function search(array $filters, int $page, int $perPage): array
    {
        $conditions = [];
        $params = [];

        if ($filters['status'] !== null) {
            $conditions[] = 'status = :status';
            $params['status'] = $filters['status'];
        }
        if ($filters['keyword'] !== '') {
            // Thoát ký tự đại diện của LIKE để % và _ trong từ khóa được hiểu là ký tự thường.
            $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['keyword']) . '%';
            $conditions[] = "(email LIKE :kw_email ESCAPE '!' OR name LIKE :kw_name ESCAPE '!')";
            $params['kw_email'] = $pattern;
            $params['kw_name'] = $pattern;
        }
        if ($filters['reset_requested']) {
            $conditions[] = 'reset_requested = 1';
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

        $count = $this->db->prepare('SELECT COUNT(*) FROM users' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);

        $statement = $this->db->prepare(
            'SELECT id, email, name, avatar, status, reset_requested, reset_requested_at, last_login, created'
            . ' FROM users' . $where
            . ' ORDER BY created DESC, id DESC LIMIT :limit OFFSET :offset'
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map([$this, 'normalize'], $statement->fetchAll()),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ];
    }

    public function find(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, email, name, avatar, status, reset_requested, reset_requested_at, last_login, created'
            . ' FROM users WHERE id = :id'
        );
        $statement->execute(['id' => $id]);
        $row = $statement->fetch();
        return $row === false ? null : $this->normalize($row);
    }

    /**
     * Đổi status từ $from sang $to. Điều kiện WHERE kèm status hiện tại để 2 admin
     * bấm cùng lúc không xử lý trùng. Trả true nếu có đúng 1 dòng được cập nhật.
     */
    public function changeStatus(int $id, int $from, int $to): bool
    {
        $statement = $this->db->prepare(
            'UPDATE users SET status = :to, updated = NOW() WHERE id = :id AND status = :from'
        );
        $statement->execute(['to' => $to, 'id' => $id, 'from' => $from]);
        return $statement->rowCount() === 1;
    }

    public function hasCustomers(int $id): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM customers WHERE user_id = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        return $statement->fetchColumn() !== false;
    }

    /**
     * Xóa user chưa có dữ liệu khách hàng. Điều kiện "không có customers" nằm ngay
     * trong câu DELETE để không có khe hở giữa bước kiểm tra và bước xóa.
     * Trả tên tệp avatar của user đã xóa ('' nếu không có), hoặc null nếu không xóa được.
     */
    public function deleteWithoutCustomers(int $id): ?string
    {
        $this->db->beginTransaction();
        try {
            $select = $this->db->prepare('SELECT avatar FROM users WHERE id = :id FOR UPDATE');
            $select->execute(['id' => $id]);
            $avatar = $select->fetchColumn();
            if ($avatar === false) {
                $this->db->rollBack();
                return null;
            }

            $delete = $this->db->prepare(
                'DELETE FROM users WHERE id = :id'
                . ' AND NOT EXISTS (SELECT 1 FROM customers WHERE customers.user_id = :uid)'
            );
            $delete->execute(['id' => $id, 'uid' => $id]);
            if ($delete->rowCount() !== 1) {
                $this->db->rollBack();
                return null;
            }

            $this->db->commit();
            return (string) ($avatar ?? '');
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    /**
     * Đặt mật khẩu mới (đã băm) và tắt cờ yêu cầu, chỉ khi cờ đang bật.
     * Phải gọi bên trong transaction do controller mở để có thể rollBack khi gửi email lỗi.
     */
    public function resetPassword(int $id, string $passwordHash): bool
    {
        $statement = $this->db->prepare(
            'UPDATE users SET password = :password, reset_requested = 0, updated = NOW()'
            . ' WHERE id = :id AND reset_requested = 1'
        );
        $statement->execute(['password' => $passwordHash, 'id' => $id]);
        return $statement->rowCount() === 1;
    }

    public function db(): PDO
    {
        return $this->db;
    }

    private function normalize(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['status'] = (int) $row['status'];
        $row['reset_requested'] = (int) $row['reset_requested'];
        $row['avatar'] = (string) ($row['avatar'] ?? '');
        return $row;
    }
}
