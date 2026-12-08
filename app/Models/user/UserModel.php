<?php

/**
 * Data access model for safe user profile queries (never returns password hashes).
 */
class UserModel
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        if ($pdo instanceof PDO) {
            $this->pdo = $pdo;
        } else {
            global $pdo;
            $this->pdo = $pdo instanceof PDO ? $pdo : Database::getInstance()->getConnection();
        }
    }

    public function findById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, username, email, full_name, phone, address, avatar, role, status, created_at, updated_at, last_login
             FROM users
             WHERE id = ?
             LIMIT 1"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function findByEmail(string $email): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, username, email, full_name, phone, address, avatar, role, status, created_at
             FROM users
             WHERE email = ?
             LIMIT 1"
        );
        $stmt->execute([trim($email)]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function getPublicProfile(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT id, username, full_name, avatar, created_at
             FROM users
             WHERE id = ? AND status = 'active'
             LIMIT 1"
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }
}
