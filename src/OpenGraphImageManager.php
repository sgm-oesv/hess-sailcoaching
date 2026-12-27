<?php

declare(strict_types=1);

namespace HessSailcoaching;

final class OpenGraphImageManager
{
    private const VARIANTS = [
        'og' => [1200, 630],
        'twitter' => [1200, 675],
    ];

    private string $directory;

    public function __construct(?string $directory = null)
    {
        $this->directory = $directory ?? ROOT_PATH . '/public/uploads/og';
    }

    public function ensureVariants(?string $sourcePath): array
    {
        $sourcePath = trim((string) $sourcePath);
        if ($sourcePath === '') {
            return [];
        }

        if (preg_match('#^https?://#i', $sourcePath)) {
            $description = $this->describe($sourcePath);
            return ['og' => $description, 'twitter' => $description];
        }

        $sourceFile = $this->localFile($sourcePath);
        if ($sourceFile === null || !is_array(@getimagesize($sourceFile))) {
            return [];
        }
        if (str_starts_with($sourcePath, 'uploads/og/')) {
            $description = $this->describe($sourcePath, $sourceFile);
            return ['og' => $description, 'twitter' => $description];
        }

        $variants = [];
        foreach (self::VARIANTS as $name => [$width, $height]) {
            $filename = $this->filename($sourcePath, $width, $height);
            $destination = $this->directory . '/' . $filename;
            if (!is_file($destination) || (int) filemtime($destination) < (int) filemtime($sourceFile)) {
                $this->generate($sourceFile, $destination, $width, $height);
            }
            $variants[$name] = is_file($destination) && is_array(@getimagesize($destination))
                ? $this->describe('uploads/og/' . $filename, $destination)
                : $this->describe($sourcePath, $sourceFile);
        }

        return $variants;
    }

    public function deleteVariants(?string $sourcePath): void
    {
        $sourcePath = trim((string) $sourcePath);
        if ($sourcePath === '' || !str_starts_with($sourcePath, 'uploads/headers/')) {
            return;
        }

        foreach (self::VARIANTS as [$width, $height]) {
            $file = $this->directory . '/' . $this->filename($sourcePath, $width, $height);
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    private function filename(string $sourcePath, int $width, int $height): string
    {
        return substr(hash('sha256', $sourcePath), 0, 32) . '-' . $width . 'x' . $height . '.jpg';
    }

    private function localFile(string $path): ?string
    {
        if (!preg_match('#^(assets|uploads)/[A-Za-z0-9._/-]+$#', $path) || str_contains($path, '..')) {
            return null;
        }
        $publicRoot = realpath(ROOT_PATH . '/public');
        $file = realpath(ROOT_PATH . '/public/' . $path);
        if ($publicRoot === false || $file === false || !is_file($file)
            || !str_starts_with($file, $publicRoot . DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $file;
    }

    private function describe(string $path, ?string $file = null): array
    {
        $info = $file !== null && is_file($file) ? @getimagesize($file) : null;

        return [
            'path' => $path,
            'width' => is_array($info) ? (int) $info[0] : null,
            'height' => is_array($info) ? (int) $info[1] : null,
            'mime' => is_array($info) && isset($info['mime']) ? (string) $info['mime'] : null,
        ];
    }

    private function generate(string $source, string $destination, int $width, int $height): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            return;
        }

        $temporary = $destination . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $generated = false;
        try {
            $generated = $this->generateWithGd($source, $temporary, $width, $height);
        } catch (\Throwable $exception) {
            error_log('OG-Bildgenerierung mit GD fehlgeschlagen: ' . $exception->getMessage());
        }
        if (!$generated) {
            try {
                $generated = $this->generateWithImagick($source, $temporary, $width, $height);
            } catch (\Throwable $exception) {
                error_log('OG-Bildgenerierung mit Imagick fehlgeschlagen: ' . $exception->getMessage());
            }
        }

        if ($generated && is_file($temporary)) {
            @copy($temporary, $destination);
            @chmod($destination, 0664);
        }
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }

    private function generateWithGd(string $source, string $destination, int $width, int $height): bool
    {
        if (!function_exists('imagecreatetruecolor')) {
            return false;
        }
        $info = @getimagesize($source);
        if (!is_array($info)) {
            return false;
        }

        $sourceImage = match ($info['mime'] ?? '') {
            'image/jpeg' => @imagecreatefromjpeg($source),
            'image/png' => @imagecreatefrompng($source),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($source) : null,
            'image/gif' => function_exists('imagecreatefromgif') ? @imagecreatefromgif($source) : null,
            default => null,
        };
        if (!$sourceImage) {
            return false;
        }

        $target = imagecreatetruecolor($width, $height);
        try {
            $background = imagecolorallocate($target, 255, 255, 255);
            imagefill($target, 0, 0, $background);
            $sourceWidth = imagesx($sourceImage);
            $sourceHeight = imagesy($sourceImage);
            $targetRatio = $width / $height;
            $sourceRatio = $sourceWidth / $sourceHeight;
            if ($sourceRatio > $targetRatio) {
                $cropWidth = max(1, (int) round($sourceHeight * $targetRatio));
                $cropHeight = $sourceHeight;
                $sourceX = (int) (($sourceWidth - $cropWidth) / 2);
                $sourceY = 0;
            } else {
                $cropWidth = $sourceWidth;
                $cropHeight = max(1, (int) round($sourceWidth / $targetRatio));
                $sourceX = 0;
                $sourceY = (int) (($sourceHeight - $cropHeight) / 2);
            }
            imagecopyresampled(
                $target,
                $sourceImage,
                0,
                0,
                $sourceX,
                $sourceY,
                $width,
                $height,
                $cropWidth,
                $cropHeight
            );

            return imagejpeg($target, $destination, 90);
        } finally {
            imagedestroy($target);
            imagedestroy($sourceImage);
        }
    }

    private function generateWithImagick(string $source, string $destination, int $width, int $height): bool
    {
        if (!class_exists(\Imagick::class)) {
            return false;
        }

        $image = new \Imagick($source);
        try {
            $image->setImageBackgroundColor('white');
            $image->cropThumbnailImage($width, $height);
            $image->setImageFormat('jpeg');
            $image->setImageCompressionQuality(90);

            return $image->writeImage($destination);
        } finally {
            $image->clear();
            $image->destroy();
        }
    }
}
