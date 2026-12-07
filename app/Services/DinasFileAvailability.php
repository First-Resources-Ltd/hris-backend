<?php

namespace App\Services;

// Whether a stored booking / ticket path is really on disk. api-hris keeps these files in its own storage/ folder.
// ESS has its own version of this class (it also reads HRIS_STORAGE_PATH), so the two are not copied between the repos.
class DinasFileAvailability
{
    private const MIME_BY_EXTENSION = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
    ];

    public function exists(string $file_path): bool
    {
        $file_path = trim($file_path);
        if ($file_path === '' || str_contains($file_path, "\0")) {
            return false;
        }
        $root = realpath(storage_path());
        $real = realpath(storage_path(ltrim($file_path, '/')));

        return $root && $real && is_file($real) && str_starts_with($real, $root.DIRECTORY_SEPARATOR);
    }

    // Type from the extension only, so the detail does not read every file.
    public function mime_type(string $name): string
    {
        return self::MIME_BY_EXTENSION[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    }
}
