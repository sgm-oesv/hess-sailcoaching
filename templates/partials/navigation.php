<?php
$renderLevel = function (?int $parentId, int $level) use (&$renderLevel, $menu, $lang, $currentSlug): void {
    $items = array_filter($menu, static fn (array $item): bool => (int) ($item['parent_id'] ?? 0) === (int) ($parentId ?? 0));
    if (!$items) {
        return;
    }
    echo '<ul class="' . ($level === 0 ? 'nav-list' : 'submenu') . '">';
    foreach ($items as $item) {
        $hasChildren = (bool) array_filter($menu, static fn (array $child): bool => (int) ($child['parent_id'] ?? 0) === (int) $item['id']);
        $current = $item['slug'] === $currentSlug;
        echo '<li class="nav-item' . ($hasChildren ? ' has-children' : '') . '">';
        echo '<a class="nav-link" href="' . e(url($lang . '/' . $item['slug'])) . '"' . ($current ? ' aria-current="page"' : '') . '>' . e($item['title']) . '</a>';
        if ($hasChildren) {
            $renderLevel((int) $item['id'], $level + 1);
        }
        echo '</li>';
    }
    echo '</ul>';
};
$renderLevel(null, 0);
