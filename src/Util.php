<?php

declare(strict_types=1);

namespace CodexWeb;

final class Util
{
    /** Keep the last $bytes bytes of a string without splitting a UTF-8 sequence. */
    public static function tail(string $s, int $bytes): string
    {
        if (strlen($s) <= $bytes) {
            return $s;
        }
        $cut = substr($s, -$bytes);
        return (string) preg_replace('/^[\x80-\xBF]+/', '', $cut);
    }

    /** First $chars characters of a string (UTF-8 aware, no mbstring needed). */
    public static function clip(string $s, int $chars): string
    {
        if (preg_match('/^.{0,' . $chars . '}/su', $s, $m) === 1) {
            return $m[0];
        }
        return substr($s, 0, $chars);
    }

    /** Cap very large fields of a Codex item so event logs stay small. */
    public static function capItem(array $item, int $max): array
    {
        if (isset($item['aggregated_output']) && is_string($item['aggregated_output'])
            && strlen($item['aggregated_output']) > $max) {
            $item['aggregated_output'] = self::tail($item['aggregated_output'], $max);
            $item['truncated'] = true;
        }
        foreach (['result', 'arguments'] as $key) {
            if (isset($item[$key]) && !is_string($item[$key])) {
                $encoded = json_encode($item[$key], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
                if (is_string($encoded) && strlen($encoded) > $max) {
                    $item[$key] = self::tail($encoded, $max);
                    $item['truncated'] = true;
                }
            }
        }
        return $item;
    }

    public static function rmrf(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);
            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                self::rmrf($path . '/' . $entry);
            }
        }
        @rmdir($path);
    }

    public static function safeFileName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $clean = preg_replace('/[\x00-\x1F\x7F<>:"|?*,;\/\\\\]+/u', '_', $name);
        $name = is_string($clean) ? $clean : preg_replace('/[^A-Za-z0-9._-]+/', '_', $name);
        $name = ltrim((string) $name, '.');
        $name = trim($name);
        if ($name === '') {
            return 'file';
        }
        if (strlen($name) > 120) {
            $ext = pathinfo($name, PATHINFO_EXTENSION);
            $ext = strlen($ext) > 10 ? '' : $ext;
            $base = self::clip(pathinfo($name, PATHINFO_FILENAME), 80);
            $name = $ext !== '' ? $base . '.' . $ext : $base;
        }
        return $name;
    }
}
