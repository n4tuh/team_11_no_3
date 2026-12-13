<?php
declare(strict_types=1);

// Truy vấn bảng users cho chức năng Đăng ký (No3). Không đọc $_POST, không trả JSON.
class RegistrationModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function db(): PDO
    {
        return $this->db;
    }

    /**
     * Tìm user theo email. $forUpdate = true thì khóa dòng (dùng trong transaction).
     */
    public function findByEmail(string $email, bool $forUpdate = false): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, email, avatar, status, created FROM users WHERE email = :email'
            . ($forUpdate ? ' FOR UPDATE' : '')
        );
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Thêm user mới ở trạng thái chưa kích hoạt và trả về id.
     */
    public function create(array $data): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO users (email, password, name, avatar, status, activation_token, token_expired, created, updated) '
            . 'VALUES (:email, :password, :name, :avatar, 0, :token, :expired, :created, :updated)'
        );
        $statement->execute([
            'email' => $data['email'],
            'password' => $data['password'],
            'name' => $data['name'],
            'avatar' => $data['avatar'],
            'token' => $data['activation_token'],
            'expired' => $data['token_expired'],
            'created' => $data['created'],
            'updated' => $data['created'],
        ]);
        return (int) $this->db->lastInsertId();
    }

    /**
     * Xóa một user chưa kích hoạt (không bao giờ xóa tài khoản đã kích hoạt / bị khóa).
     */
    public function deleteUnactivated(int $id): bool
    {
        $statement = $this->db->prepare('DELETE FROM users WHERE id = :id AND status = 0');
        $statement->execute(['id' => $id]);
        return $statement->rowCount() > 0;
    }
}
