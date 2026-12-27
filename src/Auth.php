<?php

declare(strict_types=1);

namespace HessSailcoaching;

use PDO;

final class Auth
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function login(string $email, string $password, string $ip): string
    {
        $ipHash = hash('sha256', $ip);
        if ($this->isLocked($ipHash)) {
            return 'locked';
        }

        $statement = $this->db->prepare('SELECT * FROM admin_users WHERE email = ? LIMIT 1');
        $statement->execute([mb_strtolower(trim($email))]);
        $user = $statement->fetch();
        $valid = $user && password_verify($password, $user['password_hash']);
        $this->recordAttempt($ipHash, $valid ? 1 : 0);

        if (!$valid) {
            return 'invalid';
        }

        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $user['id'];
        $_SESSION['admin_name'] = $user['name'];
        $_SESSION['admin_email'] = $user['email'];
        return 'success';
    }

    public function check(): bool
    {
        return !empty($_SESSION['admin_id']);
    }

    public function user(): array
    {
        return [
            'id' => (int) ($_SESSION['admin_id'] ?? 0),
            'name' => (string) ($_SESSION['admin_name'] ?? ''),
            'email' => (string) ($_SESSION['admin_email'] ?? ''),
        ];
    }

    public function logout(): void
    {
        unset($_SESSION['admin_id'], $_SESSION['admin_name'], $_SESSION['admin_email']);
        session_regenerate_id(true);
    }

    public function createUser(string $email, string $name, string $password): int
    {
        $email = mb_strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Ungültige E-Mail-Adresse.');
        }
        if (strlen($password) < 12) {
            throw new \InvalidArgumentException('Das Passwort muss mindestens 12 Zeichen lang sein.');
        }

        $statement = $this->db->prepare('SELECT id FROM admin_users WHERE email = ?');
        $statement->execute([$email]);
        if ($statement->fetchColumn() !== false) {
            throw new \InvalidArgumentException('Für diese E-Mail-Adresse existiert bereits ein Admin-Benutzer. Vorhandene Zugänge werden nicht überschrieben.');
        }

        $statement = $this->db->prepare('INSERT INTO admin_users (email, name, password_hash, created_at) VALUES (?, ?, ?, ?)');
        try {
            $statement->execute([$email, trim($name), password_hash($password, PASSWORD_DEFAULT), date('Y-m-d H:i:s')]);
        } catch (\PDOException $exception) {
            // Die UNIQUE-Bedingung bleibt auch bei gleichzeitigen Anfragen die letzte Sicherung.
            if (in_array((string) $exception->getCode(), ['19', '23000'], true)) {
                throw new \InvalidArgumentException('Für diese E-Mail-Adresse existiert bereits ein Admin-Benutzer. Vorhandene Zugänge werden nicht überschrieben.', 0, $exception);
            }
            throw $exception;
        }

        return (int) $this->db->lastInsertId();
    }

    private function isLocked(string $ipHash): bool
    {
        $statement = $this->db->prepare(
            'SELECT COUNT(*) FROM auth_attempts WHERE ip_hash = ? AND successful = 0 AND attempted_at >= ?'
        );
        $statement->execute([$ipHash, date('Y-m-d H:i:s', time() - 900)]);

        return (int) $statement->fetchColumn() >= 5;
    }

    private function recordAttempt(string $ipHash, int $successful): void
    {
        $statement = $this->db->prepare('INSERT INTO auth_attempts (ip_hash, successful, attempted_at) VALUES (?, ?, ?)');
        $statement->execute([$ipHash, $successful, date('Y-m-d H:i:s')]);
    }
}
