<?php

declare(strict_types=1);

namespace HessSailcoaching;

use PDO;

final class RegistrationRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function create(array $data): int
    {
        $now = date('Y-m-d H:i:s');
        $statement = $this->db->prepare(
            'INSERT INTO registrations
             (page_id, event_title, language, boat_class, charter_boat, preferred_date, name, address,
              email, birth_date, consent_text, consent_at, notification_status, confirmation_status,
              mail_error, created_at, updated_at)
             VALUES
             (:page_id, :event_title, :language, :boat_class, :charter_boat, :preferred_date, :name, :address,
              :email, :birth_date, :consent_text, :consent_at, :notification_status, :confirmation_status,
              :mail_error, :created_at, :updated_at)'
        );
        $statement->execute([
            'page_id' => $data['page_id'],
            'event_title' => $data['event_title'],
            'language' => $data['language'],
            'boat_class' => $data['boat_class'],
            'charter_boat' => !empty($data['charter_boat']) ? 1 : 0,
            'preferred_date' => $data['preferred_date'],
            'name' => $data['name'],
            'address' => $data['address'],
            'email' => $data['email'],
            'birth_date' => $data['birth_date'],
            'consent_text' => $data['consent_text'],
            'consent_at' => $now,
            'notification_status' => 'pending',
            'confirmation_status' => 'pending',
            'mail_error' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function delete(int $id): void
    {
        $statement = $this->db->prepare('DELETE FROM registrations WHERE id = ?');
        $statement->execute([$id]);
    }

    public function find(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM registrations WHERE id = ?');
        $statement->execute([$id]);
        $registration = $statement->fetch();

        return $registration ?: null;
    }

    public function all(array $filters = [], ?int $limit = 500): array
    {
        [$where, $params] = $this->filterSql($filters);
        $sql = 'SELECT * FROM registrations' . $where . ' ORDER BY created_at DESC, id DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit);
        }
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll();
    }

    public function updateMailStatus(int $id, string $notificationStatus, string $confirmationStatus, ?string $error): void
    {
        $statement = $this->db->prepare(
            'UPDATE registrations SET notification_status = ?, confirmation_status = ?, mail_error = ?, updated_at = ? WHERE id = ?'
        );
        $statement->execute([$notificationStatus, $confirmationStatus, $error, date('Y-m-d H:i:s'), $id]);
    }

    public function counts(): array
    {
        $row = $this->db->query(
            "SELECT COUNT(*) AS total,
                    SUM(CASE WHEN notification_status = 'pending' THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN notification_status = 'failed' OR confirmation_status = 'failed' THEN 1 ELSE 0 END) AS failed
             FROM registrations"
        )->fetch();

        return $row ?: ['total' => 0, 'pending' => 0, 'failed' => 0];
    }

    private function filterSql(array $filters): array
    {
        $conditions = [];
        $params = [];
        if (!empty($filters['page_id'])) {
            $conditions[] = 'page_id = ?';
            $params[] = (int) $filters['page_id'];
        }
        if (!empty($filters['status'])) {
            if ($filters['status'] === 'failed') {
                $conditions[] = '(notification_status = ? OR confirmation_status = ?)';
                $params[] = 'failed';
                $params[] = 'failed';
            } else {
                $conditions[] = '(notification_status = ? OR confirmation_status = ?)';
                $params[] = $filters['status'];
                $params[] = $filters['status'];
            }
        }
        if (!empty($filters['search'])) {
            $conditions[] = '(name LIKE ? OR email LIKE ? OR event_title LIKE ?)';
            $search = '%' . $filters['search'] . '%';
            $params[] = $search;
            $params[] = $search;
            $params[] = $search;
        }

        return [$conditions ? ' WHERE ' . implode(' AND ', $conditions) : '', $params];
    }
}
