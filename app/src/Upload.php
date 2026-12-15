<?php
declare(strict_types=1);

namespace Jsr;

/** Validates and stores uploaded files outside the web root (storage/uploads/YYYY/MM/<random>.<ext>). */
final class Upload
{
    public const PDF = ['application/pdf' => 'pdf'];
    public const PROOF = ['application/pdf' => 'pdf', 'image/png' => 'png', 'image/jpeg' => 'jpg'];

    /** @return string|null error key (v.file_*) or null when the file is acceptable */
    public static function check(?array $file, array $types, int $maxBytes, bool $required): ?string
    {
        if (!$file || !isset($file['error']) || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return $required ? 'v.file_missing' : null;
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return 'v.file_size';
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return 'v.file_error';
        }
        if ($file['size'] <= 0 || $file['size'] > $maxBytes) {
            return 'v.file_size';
        }
        return self::detect($file['tmp_name'], $types) === null ? 'v.file_type' : null;
    }

    /** Real type from the file's content, never from its name or the browser. */
    public static function detect(string $path, array $types): ?string
    {
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path) ?: '';
        if (!isset($types[$mime])) {
            return null;
        }
        if ($mime === 'application/pdf' && file_get_contents($path, false, null, 0, 5) !== '%PDF-') {
            return null;
        }
        return $types[$mime];
    }

    /** Moves the file into storage and returns its path relative to storage/uploads. */
    public static function store(array $file, array $types): string
    {
        $ext = self::detect($file['tmp_name'], $types) ?? throw new \RuntimeException('bad file type');
        $sub = gmdate('Y/m');
        $dir = App::storagePath('uploads/' . $sub);
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            throw new \RuntimeException('cannot create upload folder');
        }
        $name = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
            throw new \RuntimeException('cannot move upload');
        }
        @chmod($dir . '/' . $name, 0640);
        return $sub . '/' . $name;
    }

    /** Absolute path of a stored file, or null if it is missing or outside storage/uploads. */
    public static function resolve(?string $relative): ?string
    {
        if (!$relative || !preg_match('#^\d{4}/\d{2}/[a-f0-9]{32}\.(pdf|png|jpg)$#', $relative)) {
            return null;
        }
        $path = App::storagePath('uploads/' . $relative);
        return is_file($path) ? $path : null;
    }

    public static function delete(?string $relative): void
    {
        $path = self::resolve($relative);
        if ($path !== null) {
            @unlink($path);
        }
    }
}
