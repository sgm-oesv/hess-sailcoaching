<?php

declare(strict_types=1);

namespace HessSailcoaching;

final class View
{
    public static function render(string $template, array $data = [], string $layout = 'public'): void
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require ROOT_PATH . '/templates/' . $template . '.php';
        $content = ob_get_clean();
        require ROOT_PATH . '/templates/layouts/' . $layout . '.php';
    }

    public static function partial(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require ROOT_PATH . '/templates/' . $template . '.php';
    }
}
