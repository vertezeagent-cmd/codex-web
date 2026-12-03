<?php

declare(strict_types=1);

/**
 * End-to-end smoke test. Starts the real server with the mock Codex CLI on a
 * free port and a temporary data folder, then exercises the main API paths.
 *
 *   php tests/smoke.php
 *
 * Linux, macOS and Termux only (the mock is a script with a shebang line).
 */

$root = dirname(__DIR__);
if (PHP_OS_FAMILY === 'Windows') {
    fwrite(STDERR, "The smoke test needs a POSIX system. Run it inside WSL.\n");
    exit(2);
}

$tmp = sys_get_temp_dir() . '/codex-web-smoke-' . bin2hex(random_bytes(4));
mkdir($tmp . '/work', 0777, true);

$port = 0;
for ($i = 0; $i < 50 && $port === 0; $i++) {
    $candidate = random_int(20000, 45000);
    $probe = @stream_socket_client('tcp://127.0.0.1:' . $candidate, $e, $s, 0.2);
    if ($probe === false) {
        $port = $candidate;
    } else {
        fclose($probe);
    }
}
if ($port === 0) {
    fwrite(STDERR, "No free port found.\n");
    exit(2);
}

$env = getenv();
$env['CODEX_WEB_HOME'] = $tmp . '/home';
$env['CODEX_WEB_CWD'] = $tmp . '/work';
$env['CODEX_BIN'] = $root . '/tests/mock-codex.php';
$env['MOCK_ARGS_LOG'] = $tmp . '/args.log';
unset($env['CODEX_WEB_TOKEN']);

$server = proc_open(
    [PHP_BINARY, $root . '/bin/codex-web.php', '--port', (string) $port, '--quiet'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', $tmp . '/server.out', 'w'], 2 => ['file', $tmp . '/server.err', 'w']],
    $pipes,
    $root,
    $env,
);
if (!is_resource($server)) {
    fwrite(STDERR, "Cannot start the server.\n");
    exit(2);
}

$failures = 0;
$total = 0;

function check(string $name, bool $ok, string $detail = ''): void
{
    global $failures, $total;
    $total++;
    if (!$ok) {
        $failures++;
    }
    echo ($ok ? "  ok   " : "  FAIL ") . $name . ($ok || $detail === '' ? '' : '  -> ' . $detail) . PHP_EOL;
}

/** @return array{0:int,1:array<string,mixed>|null,2:string} */
function call(int $port, string $method, string $path, ?array $json = null, array $headers = []): array
{
    $h = ['Accept: application/json'];
    $content = '';
    $custom = array_filter($headers, static fn(string $line): bool => stripos($line, 'X-Codex-Web:') === 0);
    if ($method !== 'GET' && !$custom) {
        $h[] = 'X-Codex-Web: 1';
    }
    if ($json !== null) {
        $content = json_encode($json, JSON_UNESCAPED_SLASHES);
        $h[] = 'Content-Type: application/json';
    }
    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", array_merge($h, $headers)),
        'content' => $content,
        'ignore_errors' => true,
        'timeout' => 15,
    ]]);
    $body = (string) @file_get_contents('http://127.0.0.1:' . $port . $path, false, $context);
    $status = 0;
    foreach ($http_response_header ?? [] as $line) {
        if (preg_match('#^HTTP/\S+\s+(\d+)#', $line, $m) === 1) {
            $status = (int) $m[1];
        }
    }
    $decoded = json_decode($body, true);
    return [$status, is_array($decoded) ? $decoded : null, $body];
}

/** @return array{0:string,1:array<int,array<string,mixed>>} final status and every event */
function run_to_end(int $port, string $runId, int $timeout = 30): array
{
    $events = [];
    $after = 0;
    $status = 'queued';
    $end = microtime(true) + $timeout;
    while (microtime(true) < $end) {
        [, $page] = call($port, 'GET', '/api/events?run=' . $runId . '&after=' . $after);
        foreach ($page['events'] ?? [] as $event) {
            $events[] = $event;
            $after = max($after, (int) $event['seq']);
        }
        $status = (string) ($page['status'] ?? $status);
        if (!in_array($status, ['queued', 'running', 'stopping'], true) && empty($page['events'])) {
            break;
        }
        usleep(150_000);
    }
    return [$status, $events];
}

try {
    // Wait for the server.
    $up = false;
    for ($i = 0; $i < 50; $i++) {
        [$status] = call($port, 'GET', '/api/health');
        if ($status === 200) {
            $up = true;
            break;
        }
        usleep(100_000);
    }
    check('server starts and answers /api/health', $up);
    if (!$up) {
        throw new RuntimeException('server did not start: ' . trim((string) @file_get_contents($tmp . '/server.err')));
    }

    [$status, $health] = call($port, 'GET', '/api/health');
    check('mock Codex is detected', ($health['codex']['found'] ?? false) === true);

    // Security guards.
    [$status] = call($port, 'GET', '/api/health', null, ['Host: evil.example.com']);
    check('unknown Host header is rejected (421)', $status === 421, (string) $status);
    [$status] = call($port, 'POST', '/api/send', ['prompt' => 'x'], ['X-Codex-Web: 0']);
    check('write without the client header is rejected (403)', $status === 403, (string) $status);
    [$status] = call($port, 'POST', '/api/send', ['prompt' => 'x'], ['Origin: http://evil.example.com']);
    check('cross-origin write is rejected (403)', $status === 403, (string) $status);

    // A normal turn.
    [$status, $sent] = call($port, 'POST', '/api/send', ['prompt' => 'Say hello']);
    check('send starts a run', $status === 200 && isset($sent['run_id']), (string) $status);
    $chatId = (string) ($sent['chat']['id'] ?? '');
    [$final, $events] = run_to_end($port, (string) $sent['run_id']);
    $types = array_column($events, 'type');
    check('run finishes as done', $final === 'done', $final);
    check('events include thread start, a message and completion', in_array('thread.started', $types, true) && in_array('item.completed', $types, true) && in_array('turn.completed', $types, true), implode(',', $types));
    $seqs = array_column($events, 'seq');
    check('event numbers are consecutive', $seqs === range(1, count($seqs)), implode(',', $seqs));

    // Follow-up resumes the same thread.
    [, $second] = call($port, 'POST', '/api/send', ['prompt' => 'And again', 'chat_id' => $chatId]);
    run_to_end($port, (string) ($second['run_id'] ?? ''));
    $log = (string) @file_get_contents($tmp . '/args.log');
    check('follow-up uses "codex exec resume"', str_contains($log, '"resume"'));

    [, $chat] = call($port, 'GET', '/api/chat?id=' . $chatId);
    check('chat keeps both turns', count($chat['chat']['turns'] ?? []) === 2);

    // Upload and send an image.
    $boundary = 'cwsmoke' . bin2hex(random_bytes(4));
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
    $payload = "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"pixel.png\"\r\nContent-Type: image/png\r\n\r\n{$png}\r\n--{$boundary}--\r\n";
    $context = stream_context_create(['http' => [
        'method' => 'POST',
        'header' => "X-Codex-Web: 1\r\nContent-Type: multipart/form-data; boundary={$boundary}",
        'content' => $payload,
        'ignore_errors' => true,
    ]]);
    $upload = json_decode((string) @file_get_contents('http://127.0.0.1:' . $port . '/api/upload', false, $context), true);
    $uploadId = (string) ($upload['files'][0]['id'] ?? '');
    check('image upload is accepted', $uploadId !== '', json_encode($upload));
    if ($uploadId !== '') {
        [, $withImage] = call($port, 'POST', '/api/send', ['prompt' => 'Look at this', 'attachments' => [$uploadId]]);
        run_to_end($port, (string) ($withImage['run_id'] ?? ''));
        $log = (string) @file_get_contents($tmp . '/args.log');
        check('image is passed to Codex with -i', str_contains($log, '"-i"') && str_contains($log, 'pixel.png'));
    }

    // Stop kills the run and its children.
    [, $slow] = call($port, 'POST', '/api/send', ['prompt' => 'please do something slow']);
    $slowRun = (string) ($slow['run_id'] ?? '');
    usleep(1_500_000);
    call($port, 'POST', '/api/stop', ['run' => $slowRun]);
    [$final] = run_to_end($port, $slowRun, 20);
    check('stop ends the run as stopped', $final === 'stopped', $final);
    usleep(300_000);
    $left = trim((string) shell_exec("pgrep -f '[s]leep 120' 2>/dev/null | wc -l"));
    check('no child processes are left behind', $left === '0', $left);

    // A failing turn is reported, not hidden.
    [, $bad] = call($port, 'POST', '/api/send', ['prompt' => 'please fail']);
    [$final] = run_to_end($port, (string) ($bad['run_id'] ?? ''));
    check('a failing turn ends as failed', $final === 'failed', $final);
} catch (Throwable $e) {
    $failures++;
    echo '  FAIL ' . $e->getMessage() . PHP_EOL;
} finally {
    @proc_terminate($server, 15);
    usleep(300_000);
    @proc_terminate($server, 9);
    proc_close($server);
    // The launcher stops its own server on SIGTERM; clean any stragglers by port.
    @exec("pkill -f -- '-S 127.0.0.1:{$port}' 2>/dev/null");
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($tmp, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($tmp);
}

echo PHP_EOL . ($failures === 0 ? "All {$total} checks passed." : "{$failures} of {$total} checks failed.") . PHP_EOL;
exit($failures === 0 ? 0 : 1);
