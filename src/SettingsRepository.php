<?php

declare(strict_types=1);

namespace HessSailcoaching;

use PDO;

final class SettingsRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function all(): array
    {
        $settings = [];
        foreach ($this->db->query('SELECT setting_key, setting_value FROM settings')->fetchAll() as $row) {
            $settings[$row['setting_key']] = $row['setting_value'];
        }

        return $settings;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $statement = $this->db->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $statement->execute([$key]);
        $value = $statement->fetchColumn();

        return $value === false ? $default : (string) $value;
    }

    public function saveMany(array $settings): void
    {
        $this->db->beginTransaction();
        try {
            foreach ($settings as $key => $value) {
                $statement = $this->db->prepare('SELECT COUNT(*) FROM settings WHERE setting_key = ?');
                $statement->execute([$key]);
                if ((int) $statement->fetchColumn() > 0) {
                    $update = $this->db->prepare('UPDATE settings SET setting_value = ? WHERE setting_key = ?');
                    $update->execute([(string) $value, $key]);
                } else {
                    $insert = $this->db->prepare('INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)');
                    $insert->execute([$key, (string) $value]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function socialLinks(): array
    {
        $json = $this->get('social_links', '[]');
        $links = json_decode((string) $json, true);
        if (!is_array($links)) {
            return [];
        }

        return array_values(array_filter($links, static function ($link): bool {
            return is_array($link) && !empty($link['platform']) && !empty($link['url']);
        }));
    }
}
