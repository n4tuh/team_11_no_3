<?php
declare(strict_types=1);

// Truy vấn bảng users cho chức năng Kích hoạt email (No4). Không đọc $_GET, không trả JSON.
class ActivationModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Tìm user chưa kích hoạt theo token (đã kích hoạt thì token rỗng nên không tìm thấy).
     * expired = 1 khi token_expired < NOW() (giờ của DB, giống lúc đăng ký và batch).
     */
    public function findByToken(string $token): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, (token_expired IS NULL OR token_expired < NOW()) AS expired '
            . 'FROM users WHERE activation_token = :token AND status = 0'
        );
        $statement->execute(['token' => $token]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Kích hoạt: status = 1, xóa token (chỉ dùng 1 lần), token_expired = NULL.
     * Điều kiện kèm token và status = 0 để 2 lần bấm cùng lúc chỉ 1 lần thành công.
     */
    public function activate(int $id, string $token): bool
    {
        $statement = $this->db->prepare(
            "UPDATE users SET status = 1, activation_token = '', token_expired = NULL, updated = NOW() "
            . 'WHERE id = :id AND activation_token = :token AND status = 0'
        );
        $statement->execute(['id' => $id, 'token' => $token]);
        return $statement->rowCount() === 1;
    }
}
