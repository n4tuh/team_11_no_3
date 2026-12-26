<?php
declare(strict_types=1);

// Customer list queries. The controller supplies user_id from the authenticated session.
class CustomerModel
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

    public function lockActiveUser(int $userId): bool
    {
        $statement = $this->db->prepare('SELECT id FROM users WHERE id = :id AND status = 1 FOR UPDATE');
        $statement->execute(['id' => $userId]);
        return $statement->fetchColumn() !== false;
    }

    public function findDuplicate(int $userId, string $field, string $value): ?array
    {
        $columns = ['code' => 'code', 'email' => 'email', 'phone' => 'phone'];
        if (!isset($columns[$field])) {
            throw new InvalidArgumentException('Unsupported customer duplicate field.');
        }

        $statement = $this->db->prepare(
            'SELECT code, name FROM customers WHERE user_id = :user_id AND ' . $columns[$field] . ' = :value LIMIT 1'
        );
        $statement->execute(['user_id' => $userId, 'value' => $value]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function nextCode(int $userId): string
    {
        $statement = $this->db->prepare(
            "SELECT MAX(CAST(SUBSTRING(code, 3) AS UNSIGNED)) FROM customers"
            . " WHERE user_id = :user_id AND code REGEXP '^KH[0-9]{5}$'"
        );
        $statement->execute(['user_id' => $userId]);
        $next = (int) $statement->fetchColumn() + 1;
        if ($next > 99999) {
            throw new ApiException(409, 'Không thể tự sinh mã khách hàng tiếp theo. Vui lòng nhập mã khác.');
        }
        return 'KH' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }

    public function create(int $userId, array $data): array
    {
        $statement = $this->db->prepare(
            'INSERT INTO customers'
            . ' (user_id, code, name, customer_type, email, phone, facebook_url, note, converted_at)'
            . ' VALUES (:user_id, :code, :name, :customer_type, :email, :phone, :facebook_url, :note, :converted_at)'
        );
        $statement->execute([
            'user_id' => $userId,
            'code' => $data['code'],
            'name' => $data['name'],
            'customer_type' => $data['customer_type'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'facebook_url' => $data['facebook_url'],
            'note' => $data['note'],
            'converted_at' => $data['customer_type'] === 2 ? date('Y-m-d H:i:s') : null,
        ]);

        return $this->findById($userId, (int) $this->db->lastInsertId());
    }

    public function findById(int $userId, int $customerId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, user_id, code, name, customer_type, email, phone, facebook_url, note,'
            . ' next_contact_at, converted_at, created FROM customers WHERE user_id = :user_id AND id = :id'
        );
        $statement->execute(['user_id' => $userId, 'id' => $customerId]);
        $customer = $statement->fetch();
        if ($customer === false) {
            throw new RuntimeException('The newly created customer could not be loaded.');
        }
        $customer['id'] = (int) $customer['id'];
        $customer['user_id'] = (int) $customer['user_id'];
        $customer['customer_type'] = (int) $customer['customer_type'];
        return $customer;
    }

    public function delete(int $userId, int $customerId): bool
    {
        $this->db->beginTransaction();
        try {
            $customer = $this->db->prepare(
                'SELECT id FROM customers WHERE user_id = :user_id AND id = :id FOR UPDATE'
            );
            $customer->execute(['user_id' => $userId, 'id' => $customerId]);
            if ($customer->fetchColumn() === false) {
                $this->db->rollBack();
                return false;
            }

            $orders = $this->db->prepare(
                'SELECT 1 FROM orders WHERE user_id = :user_id AND customer_id = :customer_id LIMIT 1'
            );
            $orders->execute(['user_id' => $userId, 'customer_id' => $customerId]);
            if ($orders->fetchColumn() !== false) {
                throw new ApiException(409, 'Khách hàng đã có đơn hàng, không thể xóa.');
            }

            $activities = $this->db->prepare(
                'DELETE FROM customer_activities WHERE user_id = :user_id AND customer_id = :customer_id'
            );
            $activities->execute(['user_id' => $userId, 'customer_id' => $customerId]);

            $delete = $this->db->prepare('DELETE FROM customers WHERE user_id = :user_id AND id = :id');
            $delete->execute(['user_id' => $userId, 'id' => $customerId]);
            $deleted = $delete->rowCount() === 1;
            $this->db->commit();
            return $deleted;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function search(int $userId, array $filters, int $page, int $perPage): array
    {
        [$where, $params] = $this->where($userId, $filters);

        $count = $this->db->prepare('SELECT COUNT(*) FROM customers c' . $where);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);

        $statement = $this->db->prepare($this->listSql($where) . ' LIMIT :limit OFFSET :offset');
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        $items = $statement->fetchAll();
        foreach ($items as &$item) {
            $item['id'] = (int) $item['id'];
            $item['customer_type'] = (int) $item['customer_type'];
            $item['order_count'] = (int) $item['order_count'];
        }
        unset($item);

        return [
            'items' => $items,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => $totalPages,
            ],
        ];
    }

    public function export(int $userId, array $filters): array
    {
        [$where, $params] = $this->where($userId, $filters);
        $statement = $this->db->prepare($this->listSql($where));
        $statement->execute($params);
        return $this->normalizeItems($statement->fetchAll());
    }

    private function where(int $userId, array $filters): array
    {
        $conditions = ['c.user_id = :user_id'];
        $params = ['user_id' => $userId];

        if ($filters['keyword'] !== '') {
            $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['keyword']) . '%';
            $conditions[] = "(c.code LIKE :kw_code ESCAPE '!'"
                . " OR c.name LIKE :kw_name ESCAPE '!'"
                . " OR c.email LIKE :kw_email ESCAPE '!'"
                . " OR c.phone LIKE :kw_phone ESCAPE '!')";
            $params['kw_code'] = $pattern;
            $params['kw_name'] = $pattern;
            $params['kw_email'] = $pattern;
            $params['kw_phone'] = $pattern;
        }
        if ($filters['customer_type'] !== []) {
            $placeholders = [];
            foreach ($filters['customer_type'] as $index => $type) {
                $name = 'customer_type_' . $index;
                $placeholders[] = ':' . $name;
                $params[$name] = $type;
            }
            $conditions[] = 'c.customer_type IN (' . implode(', ', $placeholders) . ')';
        }
        if ($filters['created_from'] !== null) {
            $conditions[] = 'c.created >= :created_from';
            $params['created_from'] = $filters['created_from'] . ' 00:00:00';
        }
        if ($filters['created_to'] !== null) {
            $conditions[] = 'c.created <= :created_to';
            $params['created_to'] = $filters['created_to'] . ' 23:59:59';
        }
        if ($filters['needs_contact']) {
            $conditions[] = 'c.next_contact_at <= :needs_contact_before';
            $params['needs_contact_before'] = date('Y-m-d 23:59:59');
        }

        return [' WHERE ' . implode(' AND ', $conditions), $params];
    }

    private function listSql(string $where): string
    {
        return 'SELECT c.id, c.code, c.name, c.customer_type, c.email, c.phone, c.facebook_url,'
            . ' c.note, c.next_contact_at, c.created, COUNT(o.id) AS order_count,'
            . ' COALESCE(SUM(o.total_amount), 0) AS revenue'
            . ' FROM customers c'
            . ' LEFT JOIN orders o ON o.customer_id = c.id AND o.user_id = c.user_id AND o.payment_status <> 4'
            . $where
            . ' GROUP BY c.id'
            . ' ORDER BY c.id DESC';
    }

    private function normalizeItems(array $items): array
    {
        foreach ($items as &$item) {
            $item['id'] = (int) $item['id'];
            $item['customer_type'] = (int) $item['customer_type'];
            $item['order_count'] = (int) $item['order_count'];
        }
        unset($item);
        return $items;
    }
}