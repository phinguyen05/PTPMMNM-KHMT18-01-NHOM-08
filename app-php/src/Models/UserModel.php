<?php

declare(strict_types=1);

final class UserModel
{
    private \PDO $pdo;

    public function __construct(?StorageManager $storage = null, ?\PDO $pdo = null)
    {
        if ($pdo !== null) {
            $this->pdo = $pdo;
            return;
        }

        require_once __DIR__ . '/../Config.php';
        require_once __DIR__ . '/../Database.php';
        if (getenv('DB_NAME') === false) {
            \App\Config::load(__DIR__ . '/../../../.env');
        }
        $this->pdo = \App\Database::getConnection();
    }

    public function all(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, full_name, email, password_hash, role, status, created_at
             FROM users
             ORDER BY id ASC'
        );
        return array_map([$this, 'mapRow'], $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    public function allPublic(): array
    {
        $stmt = $this->pdo->query(
            'SELECT id, full_name, email, role, status, created_at
             FROM users
             ORDER BY id ASC'
        );
        return array_map(
            fn(array $row): array => $this->sanitize($this->mapRow($row)),
            $stmt->fetchAll(\PDO::FETCH_ASSOC)
        );
    }

    public function findById(string|int $id): ?array
    {
        $idStr = (string) $id;
        if (!ctype_digit($idStr)) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, email, password_hash, role, status, created_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $idStr]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ? $this->mapRow($row) : null;
    }

    public function findByEmail(string $email): ?array
    {
        $needle = mb_strtolower(trim($email));
        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, email, password_hash, role, status, created_at
             FROM users
             WHERE LOWER(email) = :email
             LIMIT 1'
        );
        $stmt->execute([':email' => $needle]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return $row ? $this->mapRow($row) : null;
    }

    public function countAdmins(): int
    {
        return (int) $this->pdo
            ->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")
            ->fetchColumn();
    }

    public function create(array $record): array
    {
        $fullName = trim((string) ($record['displayName'] ?? $record['full_name'] ?? ''));
        $email = mb_strtolower(trim((string) ($record['email'] ?? '')));
        $passwordHash = (string) ($record['passwordHash'] ?? $record['password_hash'] ?? '');
        $role = (string) ($record['role'] ?? 'user');
        if (!in_array($role, ['user', 'admin'], true)) {
            $role = 'user';
        }
        $status = (string) ($record['status'] ?? 'active');
        if (!in_array($status, ['active', 'locked'], true)) {
            $status = 'active';
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO users (full_name, email, password_hash, role, status)
             VALUES (:full_name, :email, :password_hash, :role, :status)'
        );
        $stmt->execute([
            ':full_name' => $fullName,
            ':email' => $email,
            ':password_hash' => $passwordHash,
            ':role' => $role,
            ':status' => $status,
        ]);

        return $this->findById((int) $this->pdo->lastInsertId()) ?? [];
    }

    public function updateRole(string $id, string $role): bool
    {
        if (!ctype_digit($id) || !in_array($role, ['user', 'admin'], true)) {
            return false;
        }
        $existing = $this->findById($id);
        if ($existing === null) {
            return false;
        }

        $stmt = $this->pdo->prepare('UPDATE users SET role = :role WHERE id = :id');
        $stmt->execute([
            ':role' => $role,
            ':id' => (int) $id,
        ]);
        return true;
    }

    public function sanitize(array $user): array
    {
        unset($user['passwordHash'], $user['password_hash']);
        return $user;
    }

    private function mapRow(array $row): array
    {
        return [
            'id' => (string) $row['id'],
            'displayName' => (string) $row['full_name'],
            'full_name' => (string) $row['full_name'],
            'email' => (string) $row['email'],
            'passwordHash' => (string) ($row['password_hash'] ?? ''),
            'role' => (string) $row['role'],
            'status' => (string) $row['status'],
            'provider' => 'local',
            'favoriteFamily' => '',
            'createdAt' => (string) $row['created_at'],
        ];
    }
}