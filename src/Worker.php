<?php

declare(strict_types=1);

namespace CodexWeb;

/**
 * Background process that owns one Codex invocation. It feeds the prompt on
 * stdin, turns every JSONL line from stdout into a numbered event on disk and
 * watches for a stop request. Because it is independent of the HTTP request,
 * the browser may disconnect and reconnect at any time without losing output.
 */
final class Worker
{
    private const EVENT_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR;

    private array $meta = [];
    /** @var resource */
    private $events;
    private int $seq = 0;
    private bool $sawFailure = false;
    private array $usage = [];

    private function __construct(private readonly string $id)
    {
    }

    public static function main(array $argv): int
    {
        $id = $argv[1] ?? '';
        if (!Store::validId($id)) {
            fwrite(STDERR, "Invalid run id\n");
            return 2;
        }
        return (new self($id))->run();
    }

    private function run(): int
    {
        $meta = Runs::meta($this->id);
        if ($meta === null) {
            fwrite(STDERR, "Unknown run\n");
            return 2;
        }
        $this->meta = $meta;
        $dir = Runs::path($this->id);
        $fh = fopen($dir . '/events.jsonl', 'ab');
        if ($fh === false) {
            return 2;
        }
        $this->events = $fh;
        $this->seq = Runs::lastSeq($this->id);

        Runs::patch($this->id, ['status' => 'running', 'started' => time(), 'worker_pid' => getmypid()]);
        $this->emit(['type' => 'cw.started', 'run_id' => $this->id]);

        $binary = Proc::which((string) $meta['args'][0]);
        if ($binary === null) {
            return $this->finish('failed', null, 'The Codex executable "' . $meta['args'][0] . '" was not found. Install the Codex CLI or set CODEX_BIN.');
        }
        if (!is_dir((string) $meta['cwd'])) {
            return $this->finish('failed', null, 'The working folder no longer exists: ' . $meta['cwd']);
        }

        $env = array_merge(getenv() ?: [], ['NO_COLOR' => '1', 'TERM' => 'dumb']);
        $outPath = $dir . '/codex.out';
        $errPath = $dir . '/codex.err';
        // Files instead of pipes: identical behaviour on every OS, nothing to poll or block on.
        $spec = [
            0 => ['file', $dir . '/prompt.txt', 'r'],
            1 => ['file', $outPath, 'w'],
            2 => ['file', $errPath, 'w'],
        ];
        $args = $meta['args'];
        $args[0] = $binary;
        $proc = @proc_open($args, $spec, $pipes, (string) $meta['cwd'], $env);
        if (!is_resource($proc)) {
            return $this->finish('failed', null, 'Unable to start the Codex process.');
        }
        $pid = (int) proc_get_status($proc)['pid'];
        Runs::patch($this->id, ['codex_pid' => $pid]);

        $reader = new TailReader($outPath);
        $stopped = false;
        $timedOut = false;
        $exit = null;
        $limit = Config::int('max_seconds');
        $startedAt = time();

        while (true) {
            foreach ($reader->lines() as $line) {
                $this->handleLine($line);
            }

            if (!$stopped && is_file($dir . '/stop')) {
                $stopped = true;
                $this->emit(['type' => 'cw.stopping']);
                Proc::terminateTree($pid);
            } elseif (!$stopped && $limit > 0 && time() - $startedAt > $limit) {
                $stopped = true;
                $timedOut = true;
                $this->emit(['type' => 'cw.stopping', 'reason' => 'timeout']);
                Proc::terminateTree($pid);
            }

            $status = proc_get_status($proc);
            if (!$status['running']) {
                $exit = !empty($status['signaled']) ? 128 + (int) $status['termsig'] : (int) $status['exitcode'];
                break;
            }
            usleep(70_000);
        }

        foreach ($reader->lines(true) as $line) {
            $this->handleLine($line);
        }
        $reader->close();
        proc_close($proc);

        $stderr = Util::tail((string) @file_get_contents($errPath), 8192);
        @unlink($outPath);

        if ($stopped) {
            @unlink($errPath);
            return $this->finish($timedOut ? 'failed' : 'stopped', $exit, $timedOut ? 'The run exceeded the time limit and was stopped.' : null);
        }
        if ($exit === 0 && !$this->sawFailure) {
            @unlink($errPath);
            return $this->finish('done', 0);
        }
        $message = null;
        if (!$this->sawFailure) {
            $message = trim($stderr) !== '' ? trim($stderr) : 'Codex exited with code ' . (string) $exit . '.';
        }
        return $this->finish('failed', $exit, $message);
    }

    private function handleLine(string $line): void
    {
        $line = trim($line);
        if ($line === '') {
            return;
        }
        $ev = json_decode($line, true);
        if (!is_array($ev) || !isset($ev['type']) || !is_string($ev['type'])) {
            $this->emit(['type' => 'cw.raw', 'text' => Util::tail($line, 4000)]);
            return;
        }
        switch ($ev['type']) {
            case 'thread.started':
                $thread = (string) ($ev['thread_id'] ?? '');
                if ($thread !== '') {
                    $this->bindThread($thread);
                }
                break;
            case 'turn.completed':
                $this->usage = is_array($ev['usage'] ?? null) ? $ev['usage'] : [];
                break;
            case 'turn.failed':
                $this->sawFailure = true;
                break;
        }
        if (isset($ev['item']) && is_array($ev['item'])) {
            $ev['item'] = Util::capItem($ev['item'], 65536);
        }
        $this->emit($ev);
    }

    private function bindThread(string $thread): void
    {
        Runs::patch($this->id, ['thread_id' => $thread]);
        Chats::mutate((string) $this->meta['chat_id'], static function (array $chat) use ($thread): array {
            if (empty($chat['thread_id'])) {
                $chat['thread_id'] = $thread;
            }
            return $chat;
        });
    }

    private function emit(array $event): void
    {
        $line = ['seq' => ++$this->seq, 'ts' => round(microtime(true), 3)] + $event;
        fwrite($this->events, json_encode($line, self::EVENT_FLAGS) . "\n");
        fflush($this->events);
    }

    private function finish(string $status, ?int $code, ?string $message = null): int
    {
        if ($message !== null && $message !== '') {
            $this->emit(['type' => 'cw.failed', 'message' => $message]);
        }
        $this->emit(['type' => 'cw.exit', 'status' => $status, 'code' => $code, 'usage' => $this->usage ?: null]);
        Runs::patch($this->id, [
            'status' => $status,
            'finished' => time(),
            'exit_code' => $code,
            'usage' => $this->usage ?: null,
        ]);
        Chats::mutate((string) $this->meta['chat_id'], static function (array $chat): array {
            $chat['updated'] = time();
            return $chat;
        });
        if (is_resource($this->events)) {
            fclose($this->events);
        }
        return $status === 'done' ? 0 : 1;
    }
}
