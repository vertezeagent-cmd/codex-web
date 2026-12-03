<?php

declare(strict_types=1);

namespace CodexWeb;

/** Locale files live in lang/<code>.json. English is the base catalogue. */
final class Lang
{
    private const BASE = 'en';

    /** @return array<string, array{name:string, dir:string}> */
    public static function available(): array
    {
        $out = [];
        foreach (glob(Config::str('root') . '/lang/*.json') ?: [] as $file) {
            $code = basename($file, '.json');
            if (preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $code) !== 1) {
                continue;
            }
            $data = json_decode((string) file_get_contents($file), true);
            $meta = is_array($data) && isset($data['_meta']) && is_array($data['_meta']) ? $data['_meta'] : [];
            $out[$code] = [
                'name' => (string) ($meta['name'] ?? $code),
                'dir' => ($meta['dir'] ?? 'ltr') === 'rtl' ? 'rtl' : 'ltr',
            ];
        }
        return $out;
    }

    public static function resolve(): string
    {
        $available = self::available();
        $cookie = $_COOKIE['cw_lang'] ?? '';
        if (is_string($cookie) && isset($available[$cookie])) {
            return $cookie;
        }
        $forced = Config::str('lang');
        if ($forced !== 'auto' && isset($available[$forced])) {
            return $forced;
        }
        $header = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
        $candidates = [];
        foreach (explode(',', $header) as $i => $part) {
            $bits = explode(';', trim($part));
            $tag = strtolower(trim($bits[0]));
            $q = 1.0;
            if (isset($bits[1]) && preg_match('/q=([0-9.]+)/', $bits[1], $m) === 1) {
                $q = (float) $m[1];
            }
            if ($tag !== '') {
                $candidates[] = [$tag, $q, $i];
            }
        }
        usort($candidates, static fn(array $a, array $b): int => [$b[1], $a[2]] <=> [$a[1], $b[2]]);
        foreach ($candidates as [$tag]) {
            foreach ([$tag, explode('-', $tag)[0]] as $try) {
                foreach (array_keys($available) as $code) {
                    if (strtolower($code) === $try) {
                        return $code;
                    }
                }
            }
        }
        return isset($available[self::BASE]) ? self::BASE : (string) array_key_first($available);
    }

    /** @return array<string, string> */
    public static function strings(string $code): array
    {
        $load = static function (string $c): array {
            $file = Config::str('root') . '/lang/' . $c . '.json';
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
            if (!is_array($data)) {
                return [];
            }
            unset($data['_meta']);
            return array_map('strval', $data);
        };
        $base = $load(self::BASE);
        return $code === self::BASE ? $base : array_replace($base, $load($code));
    }
}
