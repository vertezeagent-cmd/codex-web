<?php

declare(strict_types=1);

namespace CodexWeb;

/** Process helpers that work on Linux, Android (Termux), macOS and Windows. */
final class Proc
{
    public static function isWindows(): bool
    {
        return PHP_OS_FAMILY === 'Windows';
    }

    public static function nullDevice(): string
    {
        return self::isWindows() ? 'NUL' : '/dev/null';
    }

    /** Resolve an executable name or path; null when it cannot be found. */
    public static function which(string $bin): ?string
    {
        if ($bin === '') {
            return null;
        }
        $extensions = [''];
        if (self::isWindows()) {
            $pathext = (string) getenv('PATHEXT');
            $extensions = array_merge([''], array_filter(explode(';', strtolower($pathext !== '' ? $pathext : '.exe;.cmd;.bat;.com'))));
        }
        $dirs = (str_contains($bin, '/') || str_contains($bin, '\\')) ? [''] : explode(PATH_SEPARATOR, (string) getenv('PATH'));
        foreach ($dirs as $dir) {
            foreach ($extensions as $ext) {
                $candidate = $dir === '' ? $bin . $ext : rtrim($dir, '/\\') . DIRECTORY_SEPARATOR . $bin . $ext;
                if (is_file($candidate) && (self::isWindows() || is_executable($candidate))) {
                    return $candidate;
                }
            }
        }
        return null;
    }

    public static function alive(int $pid): bool
    {
        if ($pid <= 1) {
            return false;
        }
        if (self::isWindows()) {
            $out = [];
            @exec('tasklist /FI "PID eq ' . $pid . '" /FO CSV /NH 2>NUL', $out);
            foreach ($out as $line) {
                if (str_contains($line, '"' . $pid . '"')) {
                    return true;
                }
            }
            return false;
        }
        $stat = @file_get_contents('/proc/' . $pid . '/stat');
        if ($stat !== false) {
            $close = strrpos($stat, ')');
            $state = $close !== false ? ($stat[$close + 2] ?? '') : '';
            return $state !== 'Z' && $state !== 'X';
        }
        if (is_dir('/proc/self')) {
            return false;
        }
        $out = [];
        @exec('ps -o stat= -p ' . $pid . ' 2>/dev/null', $out);
        $state = trim($out[0] ?? '');
        return $state !== '' && $state[0] !== 'Z';
    }

    /** @return int[] all descendants of $pid, parents before children (POSIX only) */
    public static function descendants(int $pid): array
    {
        $parents = self::parentMap();
        $children = [];
        foreach ($parents as $child => $parent) {
            $children[$parent][] = $child;
        }
        $result = [];
        $queue = [$pid];
        while ($queue) {
            $current = array_shift($queue);
            foreach ($children[$current] ?? [] as $child) {
                if (!in_array($child, $result, true)) {
                    $result[] = $child;
                    $queue[] = $child;
                }
            }
        }
        return $result;
    }

    /** Stop a process and everything it started: SIGTERM first, SIGKILL after a grace period. */
    public static function terminateTree(int $root, int $graceMs = 2500): void
    {
        if ($root <= 1) {
            return;
        }
        if (self::isWindows()) {
            @exec('taskkill /PID ' . $root . ' /T /F 2>NUL');
            return;
        }
        $targets = array_merge(array_reverse(self::descendants($root)), [$root]);
        self::signal($targets, 15);
        $deadline = microtime(true) + $graceMs / 1000;
        while (microtime(true) < $deadline) {
            if (!array_filter($targets, [self::class, 'alive'])) {
                return;
            }
            usleep(80_000);
        }
        $left = array_unique(array_merge($targets, self::descendants($root)));
        self::signal(array_values(array_filter($left, [self::class, 'alive'])), 9);
    }

    /**
     * Run a short command and capture its output. Output goes through temporary
     * files because pipes cannot be polled reliably on Windows.
     *
     * @param string[] $cmd
     * @return array{ok:bool, code:?int, out:string, err:string, timeout:bool}
     */
    public static function capture(array $cmd, int $timeoutSec = 10, ?string $cwd = null): array
    {
        $outFile = (string) tempnam(sys_get_temp_dir(), 'cwo');
        $errFile = (string) tempnam(sys_get_temp_dir(), 'cwe');
        $spec = [0 => ['file', self::nullDevice(), 'r'], 1 => ['file', $outFile, 'w'], 2 => ['file', $errFile, 'w']];
        $proc = @proc_open($cmd, $spec, $pipes, $cwd);
        if (!is_resource($proc)) {
            @unlink($outFile);
            @unlink($errFile);
            return ['ok' => false, 'code' => null, 'out' => '', 'err' => 'Unable to start the process', 'timeout' => false];
        }
        $code = null;
        $timeout = false;
        $end = microtime(true) + $timeoutSec;
        while (true) {
            $status = proc_get_status($proc);
            if (!$status['running']) {
                $code = (int) $status['exitcode'];
                break;
            }
            if (microtime(true) > $end) {
                $timeout = true;
                self::terminateTree((int) $status['pid'], 500);
                break;
            }
            usleep(50_000);
        }
        proc_close($proc);
        $out = (string) @file_get_contents($outFile);
        $err = (string) @file_get_contents($errFile);
        @unlink($outFile);
        @unlink($errFile);
        return ['ok' => !$timeout && $code === 0, 'code' => $code, 'out' => $out, 'err' => $err, 'timeout' => $timeout];
    }

    /** @param int[] $pids */
    private static function signal(array $pids, int $signal): void
    {
        foreach ($pids as $pid) {
            if ($pid <= 1) {
                continue;
            }
            if (function_exists('posix_kill')) {
                @posix_kill($pid, $signal);
            } else {
                @exec('kill -' . $signal . ' ' . $pid . ' 2>/dev/null');
            }
        }
    }

    /** @return array<int,int> pid => parent pid */
    private static function parentMap(): array
    {
        $map = [];
        if (is_dir('/proc/self')) {
            foreach (glob('/proc/[0-9]*', GLOB_ONLYDIR) ?: [] as $dir) {
                $stat = @file_get_contents($dir . '/stat');
                $close = $stat === false ? false : strrpos($stat, ')');
                if ($stat === false || $close === false) {
                    continue;
                }
                $fields = explode(' ', trim(substr($stat, $close + 2)));
                $map[(int) basename($dir)] = (int) ($fields[1] ?? 0);
            }
            return $map;
        }
        $lines = [];
        @exec('ps -A -o pid= -o ppid= 2>/dev/null', $lines);
        foreach ($lines as $line) {
            if (preg_match('/^\s*(\d+)\s+(\d+)/', $line, $m) === 1) {
                $map[(int) $m[1]] = (int) $m[2];
            }
        }
        return $map;
    }
}
