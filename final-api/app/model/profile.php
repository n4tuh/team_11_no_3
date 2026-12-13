<?php
declare(strict_types=1);

// Hồ sơ của user đang đăng nhập. Mọi hàm nhận $userId lấy từ session (controller truyền vào),
// không bao giờ nhận id từ URL / form.
class ProfileModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function find(int $userId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, email, name, avatar FROM users WHERE id = :id AND status = 1'
        );
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch();
        if ($row === false) {
            return null;
        }
        $row['id'] = (int) $row['id'];
        $row['avatar'] = (string) ($row['avatar'] ?? '');
        return $row;
    }

    /**
     * Cập nhật tên, và avatar nếu $avatar khác null. Trả về false nếu user không còn hoạt động.
     */
    public function updateProfile(int $userId, string $name, ?string $avatar): bool
    {
        $sql = 'UPDATE users SET name = :name, updated = NOW()';
        $params = ['name' => $name, 'id' => $userId];
        if ($avatar !== null) {
            $sql .= ', avatar = :avatar';
            $params['avatar'] = $avatar;
        }
        $statement = $this->db->prepare($sql . ' WHERE id = :id AND status = 1');
        $statement->execute($params);
        // rowCount() có thể là 0 khi lưu giá trị cũ, nên kiểm tra lại bằng find().
        return $statement->rowCount() > 0 || $this->find($userId) !== null;
    }

    public function passwordHash(int $userId): ?string
    {
        $statement = $this->db->prepare('SELECT password FROM users WHERE id = :id AND status = 1');
        $statement->execute(['id' => $userId]);
        $hash = $statement->fetchColumn();
        return $hash === false ? null : (string) $hash;
    }

    public function updatePassword(int $userId, string $hash): void
    {
        $statement = $this->db->prepare(
            'UPDATE users SET password = :password, updated = NOW() WHERE id = :id AND status = 1'
        );
        $statement->execute(['password' => $hash, 'id' => $userId]);
    }
}
