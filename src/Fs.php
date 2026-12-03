<?php

declare(strict_types=1);

namespace CodexWeb;

/** Directory listing for the working-folder picker. */
final class Fs
{
    public const DRIVES = '::drives';
    private const LIMIT = 1000;

    /** @return array{path:string,parent:?string,home:string,dirs:array<int,array{name:string,path:string}>} */
    public static function browse(string $path, bool $hidden = false): array
    {
        $windows = Proc::isWindows();
        if ($windows && $path === self::DRIVES) {
            return self::drives();
        }
        $real = $path !== '' ? realpath($path) : false;
        if ($real === false || !is_dir($real)) {
            $real = Config::str('cwd');
        }
        $dirs = [];
        foreach (@scandir($real) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || (!$hidden && $entry[0] === '.')) {
                continue;
            }
            $full = rtrim($real, '/\\') . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($full)) {
                $dirs[] = ['name' => $entry, 'path' => $full];
                if (count($dirs) >= self::LIMIT) {
                    break;
                }
            }
        }
        usort($dirs, static fn(array $a, array $b): int => strcasecmp($a['name'], $b['name']));
        $parent = dirname($real);
        if ($parent === $real) {
            $parent = $windows ? self::DRIVES : null;
        }
        return ['path' => $real, 'parent' => $parent, 'home' => Config::home(), 'dirs' => $dirs];
    }

    /** @return array{path:string,parent:?string,home:string,dirs:array<int,array{name:string,path:string}>} */
    private static function drives(): array
    {
        $dirs = [];
        foreach (range('A', 'Z') as $letter) {
            if (@is_dir($letter . ':\\')) {
                $dirs[] = ['name' => $letter . ':\\', 'path' => $letter . ':\\'];
            }
        }
        return ['path' => self::DRIVES, 'parent' => null, 'home' => Config::home(), 'dirs' => $dirs];
    }
}
