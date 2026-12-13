<?php
declare(strict_types=1);

// Queries for login (No1). The model only queries the database.
class LoginModel
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    public function findUserByEmail(string $email): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, email, password, name, avatar, status FROM users WHERE email = :email'
        );
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function findActiveAdmin(string $loginId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT id, login_id, password FROM admins WHERE login_id = :login_id AND actived_flag = 1'
        );
        $statement->execute(['login_id' => $loginId]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function updateLastLogin(int $userId): void
    {
        $statement = $this->db->prepare('UPDATE users SET last_login = NOW() WHERE id = :id');
        $statement->execute(['id' => $userId]);
    }
}
