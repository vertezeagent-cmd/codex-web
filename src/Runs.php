<?php

declare(strict_types=1);

namespace CodexWeb;

/**
 * A run is one Codex invocation (one chat turn). Each run owns a directory:
 *   meta.json     status, pids, command line
 *   prompt.txt    prompt sent on stdin
 *   events.jsonl  one JSON event per line, numbered by "seq"
 *   stop          created to request a stop
 */
final class Runs
{
    public const ACTIVE = ['queued', 'running'];

    public static function path(string $id, string $file = ''): string
    {
        return Store::root() . '/runs/' . $id . ($file !== '' ? '/' . $file : '');
    }

    public static function meta(string $id): ?array
    {
        if (!Store::validId($id)) {
            return null;
        }
        $meta = Store::read(self::path($id, 'meta.json'));
        return is_array($meta) ? $meta : null;
    }

    public static function patch(string $id, array $changes): array
    {
        return Store::locked(static function () use ($id, $changes): array {
            $meta = array_replace(self::meta($id) ?? [], $changes);
            Store::write(self::path($id, 'meta.json'), $meta);
            return $meta;
        });
    }

    public static function isActive(array $meta): bool
    {
        return in_array($meta['status'] ?? '', self::ACTIVE, true);
    }

    /**
     * Register a new run for a chat turn. The process is started by spawn().
     *
     * @param array<string,mixed> $chat
     * @param array<int,array<string,mixed>> $attachments resolved uploads
     */
    public static function create(array $chat, string $prompt, array $attachments): array
    {
        $id = Store::id();
        $dir = Store::dir('runs/' . $id);

        $images = [];
        foreach ($attachments as $a) {
            if (!empty($a['image'])) {
                $images[] = (string) $a['path'];
            }
        }

        $full = $prompt;
        $listed = $attachments;
        if ($listed) {
            $full = rtrim($full) . "\n\nAttached files (absolute paths on this machine):\n";
            foreach ($listed as $a) {
                $kind = !empty($a['image']) ? 'image, also attached inline' : (string) $a['mime'];
                $full .= '- ' . $a['path'] . ' (' . $kind . ', ' . self::humanSize((int) $a['size']) . ")\n";
            }
        }
        file_put_contents($dir . '/prompt.txt', $full);
        @chmod($dir . '/prompt.txt', 0600);
        touch($dir . '/events.jsonl');

        $settings = $chat['settings'];
        $meta = [
            'id' => $id,
            'chat_id' => $chat['id'],
            'status' => 'queued',
            'created' => time(),
            'started' => null,
            'finished' => null,
            'exit_code' => null,
            'worker_pid' => null,
            'codex_pid' => null,
            'cwd' => $settings['cwd'],
            'args' => self::buildArgs($settings, (string) ($chat['thread_id'] ?? ''), $images),
            'usage' => null,
        ];
        Store::write($dir . '/meta.json', $meta);
        return $meta;
    }

    /**
     * Command line for one turn. New threads use `codex exec`, later turns use
     * `codex exec resume <thread>`. The prompt always arrives on stdin ("-").
     *
     * @param string[] $images
     * @return string[]
     */
    public static function buildArgs(array $settings, string $threadId, array $images): array
    {
        $args = [Config::str('codex_bin'), 'exec'];
        $resume = $threadId !== '';
        if ($resume) {
            $args[] = 'resume';
            $args[] = $threadId;
        }
        foreach ($images as $image) {
            $args[] = '-i';
            $args[] = $image;
        }
        $args[] = '--json';
        $args[] = '--skip-git-repo-check';
        if (($settings['model'] ?? '') !== '') {
            $args[] = '-m';
            $args[] = (string) $settings['model'];
        }
        if ($resume) {
            $args[] = '-c';
            $args[] = 'sandbox_mode="' . $settings['sandbox'] . '"';
        } else {
            $args[] = '--sandbox';
            $args[] = (string) $settings['sandbox'];
        }
        if (($settings['effort'] ?? '') !== '') {
            $args[] = '-c';
            $args[] = 'model_reasoning_effort="' . $settings['effort'] . '"';
        }
        $extra = trim(Config::str('extra_args'));
        if ($extra !== '') {
            foreach (preg_split('/\s+/', $extra) ?: [] as $piece) {
                $args[] = $piece;
            }
        }
        $args[] = '-';
        return $args;
    }

    /** Start the detached worker process for a run. */
    public static function spawn(string $id): void
    {
        $dir = self::path($id);
        $log = $dir . '/worker.log';
        $cmd = [
            PHP_BINARY ?: 'php',
            '-d', 'display_errors=0',
            '-d', 'memory_limit=256M',
            Config::str('root') . '/bin/worker.php',
            $id,
        ];
        $spec = [
            0 => ['file', Proc::nullDevice(), 'r'],
            1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a'],
        ];
        $proc = @proc_open($cmd, $spec, $pipes, Config::str('root'));
        if (!is_resource($proc)) {
            throw new ApiError('spawn_failed', 'Unable to start the worker process', 500);
        }
        $status = proc_get_status($proc);
        self::patch($id, ['worker_pid' => (int) $status['pid']]);
        // The handle is intentionally left open: the worker outlives this request.
    }

    public static function requestStop(string $id): void
    {
        $meta = self::meta($id);
        if ($meta === null || !self::isActive($meta)) {
            return;
        }
        @touch(self::path($id, 'stop'));
        $pid = (int) ($meta['worker_pid'] ?? 0);
        if ($pid > 0 && !Proc::alive($pid)) {
            self::finalizeLost($id, 'stopped');
        }
    }

    /** Detect runs whose worker vanished and close them out. */
    public static function reconcile(array $meta): array
    {
        if (!self::isActive($meta)) {
            return $meta;
        }
        $pid = (int) ($meta['worker_pid'] ?? 0);
        $age = time() - (int) ($meta['created'] ?? time());
        $lost = $pid > 0 ? !Proc::alive($pid) : $age > 20;
        return $lost ? self::finalizeLost((string) $meta['id'], 'failed') : $meta;
    }

    private static function finalizeLost(string $id, string $status): array
    {
        return Store::locked(static function () use ($id, $status): array {
            $meta = self::meta($id) ?? [];
            if (!self::isActive($meta)) {
                return $meta;
            }
            $codex = (int) ($meta['codex_pid'] ?? 0);
            if ($codex > 0 && Proc::alive($codex)) {
                Proc::terminateTree($codex, 800);
            }
            $message = $status === 'stopped' ? null : 'The worker process stopped unexpectedly.';
            $seq = self::lastSeq($id);
            $lines = [];
            if ($message !== null) {
                $lines[] = ['seq' => ++$seq, 'ts' => round(microtime(true), 3), 'type' => 'cw.failed', 'message' => $message];
            }
            $lines[] = ['seq' => ++$seq, 'ts' => round(microtime(true), 3), 'type' => 'cw.exit', 'status' => $status, 'code' => null, 'usage' => $meta['usage'] ?? null];
            foreach ($lines as $line) {
                file_put_contents(self::path($id, 'events.jsonl'), json_encode($line, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n", FILE_APPEND);
            }
            return self::patch($id, ['status' => $status, 'finished' => time()]);
        });
    }

    public static function lastSeq(string $id): int
    {
        $file = self::path($id, 'events.jsonl');
        $fh = @fopen($file, 'rb');
        if ($fh === false) {
            return 0;
        }
        $last = 0;
        while (($line = fgets($fh)) !== false) {
            if (preg_match('/^\{"seq":(\d+)/', $line, $m) === 1) {
                $last = (int) $m[1];
            }
        }
        fclose($fh);
        return $last;
    }

    /**
     * Events with seq greater than $after.
     *
     * @return array{events:array<int,array<string,mixed>>, last_seq:int}
     */
    public static function events(string $id, int $after, int $limit = 500): array
    {
        $fh = @fopen(self::path($id, 'events.jsonl'), 'rb');
        $events = [];
        $last = $after;
        if ($fh !== false) {
            while (($line = fgets($fh)) !== false) {
                if (!str_ends_with($line, "\n") || preg_match('/^\{"seq":(\d+)/', $line, $m) !== 1 || (int) $m[1] <= $after) {
                    continue;
                }
                $ev = json_decode($line, true);
                if (is_array($ev)) {
                    $events[] = $ev;
                    $last = (int) $ev['seq'];
                    if (count($events) >= $limit) {
                        break;
                    }
                }
            }
            fclose($fh);
        }
        return ['events' => $events, 'last_seq' => $last];
    }

    /**
     * Every event of a run, collapsed so each item keeps only its latest state.
     *
     * @return array{events:array<int,array<string,mixed>>, last_seq:int}
     */
    public static function history(string $id, int $cap = 4096): array
    {
        $fh = @fopen(self::path($id, 'events.jsonl'), 'rb');
        $out = [];
        $position = [];
        $last = 0;
        if ($fh !== false) {
            while (($line = fgets($fh)) !== false) {
                if (!str_ends_with($line, "\n")) {
                    break;
                }
                $ev = json_decode($line, true);
                if (!is_array($ev) || !isset($ev['seq'])) {
                    continue;
                }
                $last = (int) $ev['seq'];
                $type = (string) ($ev['type'] ?? '');
                if (str_starts_with($type, 'item.') && isset($ev['item']['id']) && is_array($ev['item'])) {
                    $ev['item'] = Util::capItem($ev['item'], $cap);
                    $key = (string) $ev['item']['id'];
                    if (isset($position[$key])) {
                        $out[$position[$key]] = $ev;
                        continue;
                    }
                    $position[$key] = count($out);
                }
                $out[] = $ev;
            }
            fclose($fh);
        }
        return ['events' => $out, 'last_seq' => $last];
    }

    private static function humanSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024) . ' KB';
        }
        return $bytes . ' B';
    }
}
