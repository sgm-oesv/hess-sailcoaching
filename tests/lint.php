<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$files = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $file, string $key, RecursiveIterator $iterator) use ($root): bool {
            $path = $file->getPathname();
            foreach (['/.tools/', '/vendor/', '/research/', '/node_modules/'] as $excluded) {
                if (str_contains(str_replace('\\', '/', $path), $excluded)) {
                    return false;
                }
            }
            return true;
        }
    )
);

$failed = 0;
$count = 0;
foreach ($files as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') {
        continue;
    }
    $count++;
    $path = $file->getPathname();
    try {
        token_get_all(file_get_contents($path), TOKEN_PARSE);
        echo "OK  " . substr($path, strlen($root) + 1) . PHP_EOL;
    } catch (ParseError $error) {
        $failed++;
        echo "FAIL " . substr($path, strlen($root) + 1) . ': ' . $error->getMessage() . PHP_EOL;
    }
}

echo PHP_EOL . $count . ' Dateien geprüft, ' . $failed . ' Fehler.' . PHP_EOL;
exit($failed > 0 ? 1 : 0);
