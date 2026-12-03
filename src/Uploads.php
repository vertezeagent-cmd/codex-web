<?php

declare(strict_types=1);

namespace CodexWeb;

/** Files and images attached to prompts. Stored as uploads/<id>/<name> plus uploads/<id>.json. */
final class Uploads
{
    public const IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    private const EXT_TYPES = [
        'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
        'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'pdf' => 'application/pdf',
        'txt' => 'text/plain', 'md' => 'text/markdown', 'json' => 'application/json', 'csv' => 'text/csv',
        'zip' => 'application/zip', 'html' => 'text/html', 'xml' => 'application/xml',
    ];

    /** @param array{name:string,tmp_name:string,error:int,size:int} $file */
    public static function store(array $file): array
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
            throw new ApiError('too_large', 'The file is larger than the allowed upload size', 413);
        }
        if ($error !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
            throw new ApiError('upload_failed', 'Upload failed (code ' . $error . ')', 400);
        }
        $size = (int) $file['size'];
        if ($size > Config::int('max_upload_mb') * 1024 * 1024) {
            throw new ApiError('too_large', 'The file is larger than the allowed upload size', 413);
        }

        $name = Util::safeFileName((string) $file['name']);
        $id = Store::id();
        $dir = Store::dir('uploads/' . $id);
        $target = $dir . '/' . $name;
        if (!move_uploaded_file((string) $file['tmp_name'], $target)) {
            Util::rmrf($dir);
            throw new ApiError('upload_failed', 'Unable to store the file', 500);
        }
        @chmod($target, 0600);

        $mime = self::detect($target, $name);
        $meta = [
            'id' => $id,
            'name' => $name,
            'size' => $size,
            'mime' => $mime,
            'image' => in_array($mime, self::IMAGE_TYPES, true),
            'created' => time(),
            'attached' => false,
        ];
        Store::write(self::metaPath($id), $meta);
        return self::publicMeta($meta);
    }

    /** @param string[] $ids @return array<int, array<string,mixed>> metas with an absolute 'path' */
    public static function resolve(array $ids): array
    {
        $out = [];
        foreach ($ids as $id) {
            $meta = Store::validId($id) ? Store::read(self::metaPath($id)) : null;
            if (!is_array($meta)) {
                throw new ApiError('missing_attachment', 'An attached file no longer exists', 400);
            }
            $path = Store::root() . '/uploads/' . $id . '/' . $meta['name'];
            if (!is_file($path)) {
                throw new ApiError('missing_attachment', 'An attached file no longer exists', 400);
            }
            $meta['path'] = $path;
            $out[] = $meta;
        }
        return $out;
    }

    public static function find(string $id): ?array
    {
        if (!Store::validId($id)) {
            return null;
        }
        $meta = Store::read(self::metaPath($id));
        if (!is_array($meta)) {
            return null;
        }
        $path = Store::root() . '/uploads/' . $id . '/' . $meta['name'];
        if (!is_file($path)) {
            return null;
        }
        $meta['path'] = $path;
        return $meta;
    }

    /** @param string[] $ids */
    public static function markAttached(array $ids): void
    {
        foreach ($ids as $id) {
            $meta = Store::read(self::metaPath($id));
            if (is_array($meta)) {
                $meta['attached'] = true;
                Store::write(self::metaPath($id), $meta);
            }
        }
    }

    public static function remove(string $id): void
    {
        if (!Store::validId($id)) {
            return;
        }
        Util::rmrf(Store::root() . '/uploads/' . $id);
        @unlink(self::metaPath($id));
    }

    /** Delete uploads that were never sent with a message. */
    public static function purgeStale(int $maxAgeSeconds = 86400): void
    {
        $dir = Store::root() . '/uploads';
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            $meta = Store::read($file);
            if (is_array($meta) && empty($meta['attached']) && time() - (int) ($meta['created'] ?? 0) > $maxAgeSeconds) {
                self::remove((string) $meta['id']);
            }
        }
    }

    /** @return array{id:string,name:string,size:int,mime:string,image:bool} */
    public static function publicMeta(array $meta): array
    {
        return [
            'id' => (string) $meta['id'],
            'name' => (string) $meta['name'],
            'size' => (int) $meta['size'],
            'mime' => (string) $meta['mime'],
            'image' => (bool) $meta['image'],
        ];
    }

    private static function metaPath(string $id): string
    {
        return Store::root() . '/uploads/' . $id . '.json';
    }

    private static function detect(string $path, string $name): string
    {
        $mime = '';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo !== false) {
                $detected = @finfo_file($finfo, $path);
                $mime = is_string($detected) ? $detected : '';
            }
        }
        if ($mime === '' || $mime === 'application/octet-stream' || $mime === 'text/plain') {
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $mime = self::EXT_TYPES[$ext] ?? ($mime !== '' ? $mime : 'application/octet-stream');
        }
        return $mime;
    }
}
