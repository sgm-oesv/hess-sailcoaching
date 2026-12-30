<?php

declare(strict_types=1);

namespace HessSailcoaching;

use PDO;

final class PageRepository
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? Database::connection();
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM pages WHERE id = ?');
        $statement->execute([$id]);
        $page = $statement->fetch();
        if (!$page) {
            return null;
        }

        $page['translations'] = $this->translations($id);
        return $page;
    }

    public function findBySlug(string $language, string $slug, bool $publishedOnly = true): ?array
    {
        $sql = 'SELECT p.*, t.title, t.slug, t.header_image, t.pdf_file, t.content, t.meta_description, t.language
                FROM pages p
                INNER JOIN page_translations t ON t.page_id = p.id
                WHERE t.language = ? AND t.slug = ?';
        if ($publishedOnly) {
            $sql .= ' AND p.is_published = 1';
        }
        $sql .= ' LIMIT 1';
        $statement = $this->db->prepare($sql);
        $statement->execute([$language, $slug]);
        $page = $statement->fetch();

        return $page ?: null;
    }

    public function translations(int $pageId): array
    {
        $statement = $this->db->prepare('SELECT * FROM page_translations WHERE page_id = ?');
        $statement->execute([$pageId]);
        $translations = [];
        foreach ($statement->fetchAll() as $row) {
            $translations[$row['language']] = $row;
        }

        return $translations;
    }

    public function allAdmin(): array
    {
        $pages = $this->db->query('SELECT * FROM pages ORDER BY position ASC, id ASC')->fetchAll();
        $statement = $this->db->query('SELECT * FROM page_translations ORDER BY id ASC');
        $translations = [];
        foreach ($statement->fetchAll() as $row) {
            $translations[$row['page_id']][$row['language']] = $row;
        }
        foreach ($pages as &$page) {
            $page['translations'] = $translations[$page['id']] ?? [];
        }
        unset($page);

        return $pages;
    }

    public function allAdminTree(): array
    {
        $pages = $this->allAdmin();
        $children = [];
        foreach ($pages as $page) {
            $children[(int) ($page['parent_id'] ?? 0)][] = $page;
        }

        foreach ($children as &$siblings) {
            $siblingCount = count($siblings);
            foreach ($siblings as $index => &$page) {
                $page['sort_up'] = $index > 0;
                $page['sort_down'] = $index < $siblingCount - 1;
            }
            unset($page);
        }
        unset($siblings);

        $result = [];
        $visited = [];
        $visit = function (int $parentId, int $depth) use (&$visit, &$result, &$visited, $children): void {
            foreach ($children[$parentId] ?? [] as $page) {
                $id = (int) $page['id'];
                if (isset($visited[$id])) {
                    continue;
                }
                $visited[$id] = true;
                $page['depth'] = $depth;
                $result[] = $page;
                $visit($id, $depth + 1);
            }
        };

        $visit(0, 0);
        // Verwaiste oder beschädigte Hierarchien sollen nicht aus der Admin-Liste verschwinden.
        foreach ($pages as $page) {
            $id = (int) $page['id'];
            if (isset($visited[$id])) {
                continue;
            }
            $visited[$id] = true;
            $page['depth'] = 0;
            $result[] = $page;
            $visit($id, 1);
        }

        return $result;
    }

    public function menu(string $language): array
    {
        $statement = $this->db->prepare(
            'SELECT p.id, p.parent_id, p.page_type, p.position, p.event_start, p.event_end, p.location,
                    t.title, t.slug
             FROM pages p
             INNER JOIN page_translations t ON t.page_id = p.id AND t.language = ?
             WHERE p.is_published = 1 AND p.show_in_menu = 1
             ORDER BY p.position ASC, t.title ASC'
        );
        $statement->execute([$language]);

        return $statement->fetchAll();
    }

    public function children(int $pageId, string $language): array
    {
        $statement = $this->db->prepare(
            'SELECT p.*, t.title, t.slug, t.header_image, t.pdf_file, t.content
             FROM pages p
             INNER JOIN page_translations t ON t.page_id = p.id AND t.language = ?
             WHERE p.parent_id = ? AND p.is_published = 1
             ORDER BY p.position ASC, t.title ASC'
        );
        $statement->execute([$language, $pageId]);

        return $statement->fetchAll();
    }

    public function upcomingEvents(string $language, int $limit = 6): array
    {
        $today = date('Y-m-d');
        $sql = 'SELECT p.*, t.title, t.slug, t.header_image, t.pdf_file, t.content
                FROM pages p
                INNER JOIN page_translations t ON t.page_id = p.id AND t.language = ?
                WHERE p.page_type = ? AND p.is_published = 1
                  AND (p.event_end IS NULL OR p.event_end >= ?)
                ORDER BY p.event_start ASC, p.position ASC';
        $sql .= ' LIMIT ' . max(1, $limit);
        $statement = $this->db->prepare($sql);
        $statement->execute([$language, 'event', $today]);

        return $statement->fetchAll();
    }

    public function slugExists(string $language, string $slug, ?int $excludePageId = null): bool
    {
        $sql = 'SELECT COUNT(*) FROM page_translations WHERE language = ? AND slug = ?';
        $params = [$language, $slug];
        if ($excludePageId !== null) {
            $sql .= ' AND page_id <> ?';
            $params[] = $excludePageId;
        }
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return (int) $statement->fetchColumn() > 0;
    }

    public function save(array $page, array $translations, ?int $id = null): int
    {
        $this->db->beginTransaction();
        try {
            $now = date('Y-m-d H:i:s');
            $values = [
                'parent_id' => !empty($page['parent_id']) ? (int) $page['parent_id'] : null,
                'page_type' => $page['page_type'] === 'event' ? 'event' : 'page',
                'position' => (int) ($page['position'] ?? 0),
                'is_published' => !empty($page['is_published']) ? 1 : 0,
                'show_in_menu' => !empty($page['show_in_menu']) ? 1 : 0,
                'show_registration' => !empty($page['show_registration']) ? 1 : 0,
                'event_start' => !empty($page['event_start']) ? $page['event_start'] : null,
                'event_end' => !empty($page['event_end']) ? $page['event_end'] : null,
                'location' => trim((string) ($page['location'] ?? '')) !== '' ? trim((string) $page['location']) : null,
            ];

            if ($id === null) {
                $statement = $this->db->prepare(
                    'INSERT INTO pages
                     (parent_id, page_type, position, is_published, show_in_menu, show_registration,
                      event_start, event_end, location, created_at, updated_at)
                     VALUES
                     (:parent_id, :page_type, :position, :is_published, :show_in_menu, :show_registration,
                      :event_start, :event_end, :location, :created_at, :updated_at)'
                );
                $statement->execute($values + ['created_at' => $now, 'updated_at' => $now]);
                $id = (int) $this->db->lastInsertId();
            } else {
                $statement = $this->db->prepare(
                    'UPDATE pages SET parent_id = :parent_id, page_type = :page_type, position = :position,
                     is_published = :is_published, show_in_menu = :show_in_menu,
                     show_registration = :show_registration, event_start = :event_start,
                     event_end = :event_end, location = :location, updated_at = :updated_at
                     WHERE id = :id'
                );
                $statement->execute($values + ['updated_at' => $now, 'id' => $id]);
            }

            foreach (['de', 'en'] as $language) {
                $translation = $translations[$language] ?? [];
                $existing = $this->db->prepare('SELECT * FROM page_translations WHERE page_id = ? AND language = ?');
                $existing->execute([$id, $language]);
                $existingTranslation = $existing->fetch();
                $translationId = $existingTranslation ? (int) $existingTranslation['id'] : null;
                $pdfFile = is_array($existingTranslation) ? ($existingTranslation['pdf_file'] ?? null) : null;
                if (array_key_exists('pdf_file', $translation)) {
                    $pdfFile = trim((string) $translation['pdf_file']);
                    $pdfFile = $pdfFile !== '' ? $pdfFile : null;
                }
                $data = [
                    'title' => trim((string) ($translation['title'] ?? '')),
                    'slug' => trim((string) ($translation['slug'] ?? '')),
                    'header_image' => trim((string) ($translation['header_image'] ?? '')) !== '' ? trim((string) $translation['header_image']) : null,
                    'pdf_file' => $pdfFile,
                    'content' => (string) ($translation['content'] ?? ''),
                    'meta_description' => trim((string) ($translation['meta_description'] ?? '')) !== '' ? trim((string) $translation['meta_description']) : null,
                ];
                if ($translationId) {
                    $statement = $this->db->prepare(
                        'UPDATE page_translations SET title = :title, slug = :slug, header_image = :header_image,
                         pdf_file = :pdf_file, content = :content, meta_description = :meta_description WHERE id = :id'
                    );
                    $statement->execute($data + ['id' => (int) $translationId]);
                } else {
                    $statement = $this->db->prepare(
                        'INSERT INTO page_translations
                         (page_id, language, title, slug, header_image, pdf_file, content, meta_description)
                         VALUES (:page_id, :language, :title, :slug, :header_image, :pdf_file, :content, :meta_description)'
                    );
                    $statement->execute($data + ['page_id' => $id, 'language' => $language]);
                }
            }

            $this->db->commit();
            return $id;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function move(int $id, string $direction): ?bool
    {
        if (!in_array($direction, ['up', 'down'], true)) {
            throw new \InvalidArgumentException('Ungültige Sortierrichtung.');
        }

        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare('SELECT * FROM pages WHERE id = ?');
            $statement->execute([$id]);
            $page = $statement->fetch();
            if (!$page) {
                $this->db->commit();
                return null;
            }

            $parentId = $page['parent_id'] !== null ? (int) $page['parent_id'] : null;
            $parentWhere = $parentId === null ? 'parent_id IS NULL' : 'parent_id = ?';
            $parameters = $parentId === null ? [] : [$parentId];
            $statement = $this->db->prepare(
                "SELECT id, position, updated_at FROM pages WHERE $parentWhere ORDER BY position ASC, id ASC"
            );
            $statement->execute($parameters);
            $siblings = $statement->fetchAll();
            $ids = array_map(static fn (array $sibling): int => (int) $sibling['id'], $siblings);
            $index = array_search($id, $ids, true);
            if ($index === false) {
                $this->db->commit();
                return null;
            }

            $target = $index + ($direction === 'up' ? -1 : 1);
            if (!array_key_exists($target, $siblings)) {
                $this->db->commit();
                return false;
            }

            [$siblings[$index], $siblings[$target]] = [$siblings[$target], $siblings[$index]];
            $update = $this->db->prepare('UPDATE pages SET position = ?, updated_at = ? WHERE id = ?');
            foreach ($siblings as $position => $sibling) {
                // Die Positionswerte werden normalisiert; der redaktionelle Zeitstempel bleibt erhalten.
                $update->execute([$position + 1, $sibling['updated_at'], $sibling['id']]);
            }

            $this->db->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function clearPdf(int $id, string $language): ?string
    {
        if (!in_array($language, ['de', 'en'], true)) {
            throw new \InvalidArgumentException('Ungültige Sprache.');
        }

        $this->db->beginTransaction();
        try {
            $statement = $this->db->prepare('SELECT pdf_file FROM page_translations WHERE page_id = ? AND language = ?');
            $statement->execute([$id, $language]);
            $pdfFile = $statement->fetchColumn();
            if (!is_string($pdfFile) || trim($pdfFile) === '') {
                $this->db->commit();
                return null;
            }

            $update = $this->db->prepare('UPDATE page_translations SET pdf_file = NULL WHERE page_id = ? AND language = ?');
            $update->execute([$id, $language]);
            $this->db->commit();

            return $pdfFile;
        } catch (\Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function setPublished(int $id, bool $published): bool
    {
        $statement = $this->db->prepare('UPDATE pages SET is_published = ?, updated_at = ? WHERE id = ?');
        $statement->execute([$published ? 1 : 0, date('Y-m-d H:i:s'), $id]);
        if ($statement->rowCount() > 0) {
            return true;
        }

        // Bei unverändertem Status melden manche Treiber keine betroffene Zeile.
        $statement = $this->db->prepare('SELECT COUNT(*) FROM pages WHERE id = ?');
        $statement->execute([$id]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function delete(int $id): void
    {
        $statement = $this->db->prepare('DELETE FROM pages WHERE id = ?');
        $statement->execute([$id]);
    }
}
