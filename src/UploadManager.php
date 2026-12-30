<?php

declare(strict_types=1);

namespace HessSailcoaching;

use RuntimeException;

final class UploadManager
{
    private const MAX_BYTES = 5242880;
    private const MAX_PDF_BYTES = 20971520;
    private const MIME_TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    public function uploadHeader(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Bitte wählen Sie ein Bild aus.');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Der Upload ist fehlgeschlagen. Bitte versuchen Sie es erneut.');
        }
        if (($file['size'] ?? 0) <= 0 || (int) $file['size'] > self::MAX_BYTES) {
            throw new RuntimeException('Das Bild darf höchstens 5 MB groß sein.');
        }
        $temporaryPath = (string) ($file['tmp_name'] ?? '');
        if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
            throw new RuntimeException('Die hochgeladene Datei ist ungültig.');
        }

        $extension = $this->validateMime($temporaryPath);
        $directory = ROOT_PATH . '/public/uploads/headers';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Das Upload-Verzeichnis konnte nicht erstellt werden.');
        }
        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            throw new RuntimeException('Das Bild konnte nicht gespeichert werden.');
        }
        @chmod($destination, 0664);

        return 'uploads/headers/' . $filename;
    }

    public function uploadPdf(array $file): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('Bitte wählen Sie ein PDF aus.');
        }
        if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Der PDF-Upload ist fehlgeschlagen. Bitte prüfen Sie auch die PHP-Upload-Limits.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0 || $size > self::MAX_PDF_BYTES) {
            throw new RuntimeException('Das PDF darf höchstens 20 MB groß sein.');
        }
        $temporaryPath = (string) ($file['tmp_name'] ?? '');
        if ($temporaryPath === '' || !is_uploaded_file($temporaryPath)) {
            throw new RuntimeException('Die hochgeladene PDF-Datei ist ungültig.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($temporaryPath);
        $handle = @fopen($temporaryPath, 'rb');
        $header = $handle !== false ? fread($handle, 1024) : false;
        if ($handle !== false) {
            fclose($handle);
        }
        if ($mime !== 'application/pdf' || !is_string($header) || !str_contains($header, '%PDF-')) {
            throw new RuntimeException('Erlaubt ist nur eine gültige PDF-Datei.');
        }

        $directory = ROOT_PATH . '/public/uploads/documents';
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Das PDF-Upload-Verzeichnis konnte nicht erstellt werden.');
        }
        $filename = bin2hex(random_bytes(16)) . '.pdf';
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($temporaryPath, $destination)) {
            throw new RuntimeException('Die PDF-Datei konnte nicht gespeichert werden.');
        }
        @chmod($destination, 0664);

        return 'uploads/documents/' . $filename;
    }

    public function validateMime(string $temporaryPath): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($temporaryPath);
        if (!is_string($mime) || !isset(self::MIME_TYPES[$mime])) {
            throw new RuntimeException('Erlaubt sind nur JPEG-, PNG-, WebP- und GIF-Bilder.');
        }

        return self::MIME_TYPES[$mime];
    }

    public function deleteHeader(?string $path): void
    {
        if (!$path || !str_starts_with($path, 'uploads/headers/')) {
            return;
        }
        $filename = basename($path);
        if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp|gif)$/', $filename)) {
            return;
        }
        $file = ROOT_PATH . '/public/' . $path;
        if (is_file($file)) {
            unlink($file);
        }
    }

    public function deletePdf(?string $path): void
    {
        if (!$path || !str_starts_with($path, 'uploads/documents/')) {
            return;
        }
        $filename = basename($path);
        if (!preg_match('/^[a-f0-9]{32}\.pdf$/', $filename)) {
            return;
        }
        $file = ROOT_PATH . '/public/' . $path;
        if (is_file($file)) {
            unlink($file);
        }
    }
}
