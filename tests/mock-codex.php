#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Stand-in for the Codex CLI used by the test-suite.
 * It speaks the same JSONL protocol as `codex exec --json`.
 *
 * Prompt keywords:
 *   "slow"  - a long running command that can be stopped
 *   "fail"  - the turn fails
 *   "long"  - a long markdown answer with code blocks and a table
 */

$args = array_slice($argv, 1);
if (($args[0] ?? '') === '--version') {
    echo "codex-cli 0.0.0-mock\n";
    exit(0);
}
if (($args[0] ?? '') === 'login') {
    echo "Logged in using mock\n";
    exit(0);
}

$resume = ($args[0] ?? '') === 'exec' && ($args[1] ?? '') === 'resume';
$thread = $resume ? (string) ($args[2] ?? 'unknown') : 'mock-thread-' . substr(bin2hex(random_bytes(8)), 0, 12);
$prompt = stream_get_contents(STDIN) ?: '';
file_put_contents(getenv('MOCK_ARGS_LOG') ?: '/dev/null', json_encode($args) . "\n", FILE_APPEND);

function out(array $ev): void
{
    echo json_encode($ev, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    fflush(STDOUT);
}

out(['type' => 'thread.started', 'thread_id' => $thread]);
out(['type' => 'turn.started']);
usleep(250_000);

out(['type' => 'item.completed', 'item' => ['id' => 'item_0', 'type' => 'reasoning', 'text' => '**Planning the work**' . "\n\n" . 'Looking at the request and deciding which files to inspect first.']]);
usleep(300_000);

if (str_contains($prompt, 'slow')) {
    $child = proc_open(['sleep', '120'], [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $p);
    out(['type' => 'item.started', 'item' => ['id' => 'item_1', 'type' => 'command_execution', 'command' => 'bash -lc "sleep 120"', 'aggregated_output' => '', 'exit_code' => null, 'status' => 'in_progress']]);
    sleep(120);
    exit(0);
}

if (str_contains($prompt, 'fail')) {
    out(['type' => 'item.completed', 'item' => ['id' => 'item_1', 'type' => 'error', 'message' => 'Something went wrong in the mock']]);
    out(['type' => 'turn.failed', 'error' => ['message' => 'The mock turn failed on purpose']]);
    exit(1);
}

out(['type' => 'item.started', 'item' => ['id' => 'item_1', 'type' => 'command_execution', 'command' => 'bash -lc "ls -la"', 'aggregated_output' => '', 'exit_code' => null, 'status' => 'in_progress']]);
usleep(500_000);
out(['type' => 'item.completed', 'item' => ['id' => 'item_1', 'type' => 'command_execution', 'command' => 'bash -lc "ls -la"', 'aggregated_output' => "total 8\ndrwxr-xr-x 2 u u 4096 Dec  2 11:00 .\n-rw-r--r-- 1 u u  120 Dec  2 11:00 README.md\n", 'exit_code' => 0, 'status' => 'completed']]);
usleep(200_000);

out(['type' => 'item.started', 'item' => ['id' => 'item_2', 'type' => 'command_execution', 'command' => 'bash -lc "cat missing.txt"', 'aggregated_output' => '', 'exit_code' => null, 'status' => 'in_progress']]);
usleep(300_000);
out(['type' => 'item.completed', 'item' => ['id' => 'item_2', 'type' => 'command_execution', 'command' => 'bash -lc "cat missing.txt"', 'aggregated_output' => "cat: missing.txt: No such file or directory\n", 'exit_code' => 1, 'status' => 'failed']]);

out(['type' => 'item.started', 'item' => ['id' => 'item_3', 'type' => 'web_search', 'query' => 'php sse best practices']]);
usleep(300_000);
out(['type' => 'item.completed', 'item' => ['id' => 'item_3', 'type' => 'web_search', 'query' => 'php sse best practices']]);
out(['type' => 'item.completed', 'item' => ['id' => 'item_4', 'type' => 'todo_list', 'items' => [['text' => 'Read the project', 'completed' => true], ['text' => 'Apply the fix', 'completed' => false]]]]);
out(['type' => 'item.completed', 'item' => ['id' => 'item_5', 'type' => 'file_change', 'status' => 'completed', 'changes' => [['path' => 'src/app.php', 'kind' => 'update'], ['path' => 'tests/new.php', 'kind' => 'add']]]]);
usleep(300_000);

$text = str_contains($prompt, 'long')
    ? "## Summary\n\nHere is a **longer** answer with `inline code`, a list and a table.\n\n- First point\n- Second point with a [link](https://example.com)\n- Third point\n\n```php\n<?php\nfunction add(int \$a, int \$b): int {\n    // sum two numbers\n    return \$a + \$b;\n}\n```\n\n| File | Change |\n|---|---|\n| src/app.php | updated |\n| tests/new.php | added |\n\n> Note: this is a quote.\n\n\u{0645}\u{0631}\u{062D}\u{0628}\u{0627}\u{060C} \u{0647}\u{0630}\u{0627} \u{0627}\u{062E}\u{062A}\u{0628}\u{0627}\u{0631} \u{0644}\u{0644}\u{0646}\u{0635} \u{0627}\u{0644}\u{0639}\u{0631}\u{0628}\u{064A}.\n"
    : "Done. I listed the folder, tried to read a missing file, and updated `src/app.php`.\n\nYour message had " . strlen($prompt) . " characters.";

out(['type' => 'item.completed', 'item' => ['id' => 'item_6', 'type' => 'agent_message', 'text' => $text]]);
out(['type' => 'turn.completed', 'usage' => ['input_tokens' => 1234, 'cached_input_tokens' => 1000, 'output_tokens' => 321]]);
exit(0);
