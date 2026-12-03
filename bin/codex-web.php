<?php

declare(strict_types=1);

/**
 * Codex Web launcher. Works the same on Termux, Linux, macOS and Windows.
 *
 *   codex-web [start] [options]   start the web UI
 *   codex-web doctor              check the installation
 *   codex-web token [--new]       print (or rotate) the saved access token
 *   codex-web update              pull the latest version with git
 *   codex-web help | version
 */

$root = dirname(__DIR__);

// ---------------------------------------------------------------------------
// Arguments
// ---------------------------------------------------------------------------

/** @return array{0:string,1:array<string,string|bool>} */
function parse_args(array $argv): array
{
    $flags = ['lan', 'open', 'new', 'help', 'version', 'quiet', 'verbose'];
    $short = ['h' => 'help', 'v' => 'version', 'p' => 'port', 'q' => 'quiet'];
    $command = '';
    $options = [];
    $count = count($argv);
    for ($i = 1; $i < $count; $i++) {
        $arg = $argv[$i];
        if ($arg === '--') {
            break;
        }
        if (str_starts_with($arg, '--')) {
            $name = substr($arg, 2);
            $value = null;
            if (str_contains($name, '=')) {
                [$name, $value] = explode('=', $name, 2);
            }
            if (in_array($name, $flags, true)) {
                $options[$name] = true;
                continue;
            }
            if ($value === null) {
                $value = $argv[++$i] ?? null;
            }
            if ($value === null) {
                fail("Option --{$name} needs a value.");
            }
            $options[$name] = $value;
            continue;
        }
        if (strlen($arg) === 2 && $arg[0] === '-' && isset($short[$arg[1]])) {
            $name = $short[$arg[1]];
            if (in_array($name, $flags, true)) {
                $options[$name] = true;
            } else {
                $value = $argv[++$i] ?? null;
                if ($value === null) {
                    fail("Option -{$arg[1]} needs a value.");
                }
                $options[$name] = $value;
            }
            continue;
        }
        if ($command === '' && $arg[0] !== '-') {
            $command = $arg;
            continue;
        }
        fail("Unknown argument: {$arg}");
    }
    return [$command === '' ? 'start' : $command, $options];
}

// ---------------------------------------------------------------------------
// Terminal helpers
// ---------------------------------------------------------------------------

function color_enabled(): bool
{
    static $enabled = null;
    if ($enabled !== null) {
        return $enabled;
    }
    if (getenv('NO_COLOR') !== false || !function_exists('stream_isatty') || !@stream_isatty(STDOUT)) {
        return $enabled = false;
    }
    if (PHP_OS_FAMILY === 'Windows') {
        return $enabled = function_exists('sapi_windows_vt100_support') && @sapi_windows_vt100_support(STDOUT, true);
    }
    return $enabled = getenv('TERM') !== 'dumb';
}

function paint(string $text, string $code): string
{
    return color_enabled() ? "\033[{$code}m{$text}\033[0m" : $text;
}

function out(string $line = ''): void
{
    fwrite(STDOUT, $line . PHP_EOL);
}

function fail(string $message, int $code = 1): never
{
    fwrite(STDERR, paint('error', '31;1') . ' ' . $message . PHP_EOL);
    exit($code);
}

function ok(string $label, string $detail = ''): void
{
    out('  ' . paint('✔', '32') . ' ' . $label . ($detail !== '' ? paint('  ' . $detail, '2') : ''));
}

function warn(string $label, string $detail = ''): void
{
    out('  ' . paint('!', '33;1') . ' ' . $label . ($detail !== '' ? paint('  ' . $detail, '2') : ''));
}

function bad(string $label, string $detail = ''): void
{
    out('  ' . paint('✘', '31;1') . ' ' . $label . ($detail !== '' ? paint('  ' . $detail, '2') : ''));
}

function help_text(string $version): string
{
    return <<<TXT
Codex Web {$version} - a browser UI for the OpenAI Codex CLI

Usage
  codex-web [start] [options]     Start the web UI (default)
  codex-web doctor                Check PHP, Codex and the data folder
  codex-web token [--new]         Print or rotate the saved access token
  codex-web update                Update to the latest version (git pull)
  codex-web help | version

Options
  --host <addr>       Address to bind (default 127.0.0.1)
  -p, --port <n>      Port to listen on (default 8765)
  --lan               Listen on every interface (0.0.0.0) and require a token
  --token <secret>    Require this token; opened once via /?token=<secret>
  --cwd <dir>         Default working folder for new chats
  --sandbox <mode>    read-only | workspace-write | danger-full-access
  --codex <path>      Path to the codex executable (default: codex)
  --workers <n>       PHP server workers (default 8, not used on Windows)
  --open              Open the browser after starting
  -q, --quiet         Do not print the banner
  --verbose           Print the server's request log in this terminal

Everything can also be set with environment variables or a .env file.
See .env.example for the full list.

TXT;
}

// ---------------------------------------------------------------------------
// Parse arguments and apply them to the environment before the app loads
// ---------------------------------------------------------------------------

[$command, $options] = parse_args($argv);

$map = [
    'token' => 'CODEX_WEB_TOKEN',
    'cwd' => 'CODEX_WEB_CWD',
    'sandbox' => 'CODEX_WEB_SANDBOX',
    'codex' => 'CODEX_BIN',
];
foreach ($map as $option => $env) {
    if (isset($options[$option]) && is_string($options[$option])) {
        putenv($env . '=' . $options[$option]);
    }
}
if (isset($options['cwd']) && is_string($options['cwd'])) {
    $resolved = realpath($options['cwd']);
    if ($resolved === false || !is_dir($resolved)) {
        fail('The folder does not exist: ' . $options['cwd']);
    }
    putenv('CODEX_WEB_CWD=' . $resolved);
}
if (isset($options['sandbox']) && is_string($options['sandbox']) && !in_array($options['sandbox'], ['read-only', 'workspace-write', 'danger-full-access'], true)) {
    fail('--sandbox must be read-only, workspace-write or danger-full-access.');
}

require $root . '/src/bootstrap.php';

use CodexWeb\Config;
use CodexWeb\Proc;

$version = Config::str('version');

if (isset($options['help']) || $command === 'help') {
    out(help_text($version));
    exit(0);
}
if (isset($options['version']) || $command === 'version') {
    out($version);
    exit(0);
}

// ---------------------------------------------------------------------------
// Shared pieces
// ---------------------------------------------------------------------------

function is_loopback(string $host): bool
{
    return in_array(strtolower($host), ['127.0.0.1', 'localhost', '::1', '[::1]'], true) || str_starts_with($host, '127.');
}

function token_file(): string
{
    return Config::str('data') . DIRECTORY_SEPARATOR . 'token';
}

function saved_token(bool $rotate = false): string
{
    $file = token_file();
    if (!$rotate && is_file($file)) {
        $existing = trim((string) @file_get_contents($file));
        if ($existing !== '') {
            return $existing;
        }
    }
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        fail('Cannot create the data folder: ' . $dir);
    }
    $token = bin2hex(random_bytes(16));
    if (@file_put_contents($file, $token . PHP_EOL, LOCK_EX) === false) {
        fail('Cannot write ' . $file);
    }
    @chmod($file, 0600);
    return $token;
}

function lan_addresses(): array
{
    $found = [];
    if (function_exists('net_get_interfaces')) {
        foreach ((@net_get_interfaces() ?: []) as $name => $info) {
            if (empty($info['up'])) {
                continue;
            }
            foreach ($info['unicast'] ?? [] as $addr) {
                $ip = $addr['address'] ?? '';
                if (($addr['family'] ?? 0) === (defined('AF_INET') ? AF_INET : 2) && $ip !== '' && !str_starts_with($ip, '127.') && !str_starts_with($ip, '169.254.')) {
                    $found[$ip] = true;
                }
            }
        }
    }
    if (!$found) {
        // A UDP "connect" sends nothing; it only asks the OS which address it would use.
        $socket = @stream_socket_client('udp://192.0.2.1:9', $errno, $errstr, 1);
        if ($socket !== false) {
            $local = (string) stream_socket_get_name($socket, false);
            fclose($socket);
            $ip = explode(':', $local)[0] ?? '';
            if ($ip !== '' && $ip !== '0.0.0.0' && !str_starts_with($ip, '127.')) {
                $found[$ip] = true;
            }
        }
    }
    return array_keys($found);
}

function open_browser(string $url): void
{
    if (PHP_OS_FAMILY === 'Windows') {
        $cmd = ['cmd', '/c', 'start', '', $url];
    } elseif (PHP_OS_FAMILY === 'Darwin') {
        $cmd = ['open', $url];
    } elseif (Proc::which('termux-open-url') !== null) {
        $cmd = ['termux-open-url', $url];
    } else {
        $cmd = ['xdg-open', $url];
    }
    Proc::capture($cmd, 5);
}

function origin_url(string $host, int $port): string
{
    $display = $host === '0.0.0.0' || $host === '::' ? '127.0.0.1' : $host;
    if (str_contains($display, ':') && !str_starts_with($display, '[')) {
        $display = '[' . $display . ']';
    }
    return 'http://' . $display . ':' . $port;
}

// ---------------------------------------------------------------------------
// Commands
// ---------------------------------------------------------------------------

if ($command === 'token') {
    if (isset($options['new'])) {
        saved_token(true);
        out(paint('A new token was generated.', '2'));
    }
    out(saved_token());
    exit(0);
}

if ($command === 'update') {
    if (!is_dir($root . '/.git')) {
        fail('This copy was not installed with git, so it cannot update itself. Download the new version instead.');
    }
    if (Proc::which('git') === null) {
        fail('git is not installed.');
    }
    $before = trim(Proc::capture(['git', '-C', $root, 'rev-parse', '--short', 'HEAD'], 15)['out']);
    $pull = Proc::capture(['git', '-C', $root, 'pull', '--ff-only'], 120);
    if (!$pull['ok']) {
        fail("git pull failed:\n" . trim($pull['err'] !== '' ? $pull['err'] : $pull['out']));
    }
    $after = trim(Proc::capture(['git', '-C', $root, 'rev-parse', '--short', 'HEAD'], 15)['out']);
    out($before === $after ? 'Already up to date (' . $after . ').' : "Updated {$before} -> {$after}.");
    exit(0);
}

if ($command === 'doctor') {
    out();
    out(paint('Codex Web ' . $version, '1') . paint(' - ' . PHP_OS_FAMILY, '2'));
    out();
    PHP_VERSION_ID >= 80100 ? ok('PHP ' . PHP_VERSION, PHP_BINARY) : bad('PHP ' . PHP_VERSION, 'version 8.1 or newer is required');

    $disabled = array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions'))));
    $missing = array_values(array_intersect(['proc_open', 'proc_get_status', 'exec'], $disabled));
    $missing ? bad('Required PHP functions are disabled', implode(', ', $missing)) : ok('Process functions are available');

    $bin = Proc::which(Config::str('codex_bin'));
    $codexOk = false;
    if ($bin === null) {
        bad('Codex CLI was not found', 'install it with: npm install -g @openai/codex');
    } else {
        $v = Proc::capture([$bin, '--version'], 20);
        $text = trim($v['out'] !== '' ? $v['out'] : $v['err']);
        if ($v['ok']) {
            $codexOk = true;
            ok('Codex CLI', ($text !== '' ? $text . '  ' : '') . $bin);
        } else {
            bad('Codex CLI did not run', $bin);
        }
    }
    if ($codexOk && $bin !== null) {
        $login = Proc::capture([$bin, 'login', 'status'], 20);
        $text = trim($login['out'] !== '' ? $login['out'] : $login['err']);
        $login['ok'] ? ok('Codex login', $text) : warn('Codex is not signed in yet', 'run: codex login');
    }

    $data = Config::str('data');
    if (!is_dir($data)) {
        @mkdir($data, 0700, true);
    }
    is_dir($data) && is_writable($data) ? ok('Data folder', $data) : bad('Data folder is not writable', $data);
    is_dir(Config::str('cwd')) ? ok('Default working folder', Config::str('cwd')) : warn('Default working folder is missing', Config::str('cwd'));

    if (PHP_OS_FAMILY === 'Windows') {
        warn('Windows runs the server with a single worker', 'the UI falls back to polling automatically');
    } else {
        ok('Parallel server workers supported');
    }
    if (PHP_OS_FAMILY === 'Windows' || stripos((string) php_uname('r'), 'microsoft') !== false) {
        warn('Codex support on Windows is experimental', 'WSL is the recommended way to run Codex');
    }
    out();
    exit(($bin === null || $missing) ? 1 : 0);
}

if ($command !== 'start') {
    fail("Unknown command: {$command}. Run 'codex-web help'.");
}

// ---------------------------------------------------------------------------
// start
// ---------------------------------------------------------------------------

$host = isset($options['host']) && is_string($options['host']) ? $options['host'] : Config::env('CODEX_WEB_HOST', '127.0.0.1');
if (isset($options['lan'])) {
    $host = '0.0.0.0';
}
if ($host === '' || preg_match('/^[A-Za-z0-9.:\-\[\]]+$/', $host) !== 1) {
    fail('Invalid host: ' . $host);
}
$portValue = isset($options['port']) && is_string($options['port']) ? $options['port'] : Config::env('CODEX_WEB_PORT', '8765');
if (preg_match('/^\d+$/', $portValue) !== 1 || (int) $portValue < 1 || (int) $portValue > 65535) {
    fail('Invalid port: ' . $portValue);
}
$port = (int) $portValue;

$token = Config::str('token');
$generated = false;
if ($token === '' && !is_loopback($host)) {
    $token = saved_token();
    $generated = true;
    putenv('CODEX_WEB_TOKEN=' . $token);
}

// Is something already listening?
$probe = @stream_socket_client('tcp://' . ($host === '0.0.0.0' ? '127.0.0.1' : trim($host, '[]')) . ':' . $port, $errno, $errstr, 0.4);
if ($probe !== false) {
    fclose($probe);
    $health = @file_get_contents(origin_url($host, $port) . '/api/health', false, stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]));
    $same = is_string($health) && (str_contains($health, '"transport"') || str_contains($health, '"code":"unauthorized"'));
    fail($same
        ? 'Codex Web is already running at ' . origin_url($host, $port) . '.'
        : "Port {$port} is already in use. Pick another one with --port.");
}

// Parallel workers keep the live stream from blocking other requests.
$env = getenv();
$workers = 1;
if (PHP_OS_FAMILY !== 'Windows') {
    $workers = isset($options['workers']) && is_string($options['workers']) ? (int) $options['workers'] : (int) Config::env('PHP_CLI_SERVER_WORKERS', '8');
    $workers = max(1, min(64, $workers));
    $env['PHP_CLI_SERVER_WORKERS'] = (string) $workers;
}

$uploadMb = Config::int('max_upload_mb');
$cmd = [
    PHP_BINARY,
    '-d', 'display_errors=0',
    '-d', 'log_errors=1',
    '-d', 'memory_limit=256M',
    '-d', 'max_execution_time=0',
    '-d', 'max_input_time=-1',
    '-d', 'output_buffering=0',
    '-d', 'zlib.output_compression=0',
    '-d', 'upload_max_filesize=' . $uploadMb . 'M',
    '-d', 'post_max_size=' . ($uploadMb + 8) . 'M',
    '-d', 'max_file_uploads=20',
    '-S', $host . ':' . $port,
    '-t', $root . '/public',
    $root . '/public/index.php',
];

// The built-in server logs every request. Keep that out of the terminal unless asked.
$logFile = Config::str('data') . DIRECTORY_SEPARATOR . 'server.log';
$streams = [0 => STDIN, 1 => STDOUT, 2 => STDERR];
if (!isset($options['verbose'])) {
    if (!is_dir(dirname($logFile))) {
        @mkdir(dirname($logFile), 0700, true);
    }
    $streams = [0 => STDIN, 1 => ['file', $logFile, 'w'], 2 => ['file', $logFile, 'a']];
}

$process = @proc_open($cmd, $streams, $pipes, $root, $env);
if (!is_resource($process)) {
    fail('Unable to start the PHP server.');
}

// If this launcher is asked to quit (kill, closing the terminal) take the server down with it.
if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    $stopServer = static function () use ($process): void {
        $pid = (int) (proc_get_status($process)['pid'] ?? 0);
        Proc::terminateTree($pid, 1500);
        exit(0);
    };
    foreach ([SIGINT, SIGTERM, SIGHUP] as $signal) {
        pcntl_signal($signal, $stopServer);
    }
}

// Give the server a moment to bind, and make sure it did not exit straight away.
$deadline = microtime(true) + 4.0;
$up = false;
while (microtime(true) < $deadline) {
    if (!proc_get_status($process)['running']) {
        break;
    }
    $c = @stream_socket_client('tcp://' . ($host === '0.0.0.0' ? '127.0.0.1' : trim($host, '[]')) . ':' . $port, $errno, $errstr, 0.2);
    if ($c !== false) {
        fclose($c);
        $up = true;
        break;
    }
    usleep(100_000);
}
if (!$up) {
    $code = proc_close($process);
    fail("The server did not start (exit code {$code}).");
}

$base = origin_url($host, $port);
$loginUrl = $token !== '' ? $base . '/?token=' . rawurlencode($token) : $base;

if (!isset($options['quiet'])) {
    $codex = Proc::which(Config::str('codex_bin'));
    out();
    out('  ' . paint('Codex Web', '1;35') . ' ' . paint('v' . $version, '2'));
    out();
    out('  ' . str_pad('Local', 9) . paint($loginUrl, '36;1'));
    if (!is_loopback($host)) {
        foreach (lan_addresses() as $ip) {
            out('  ' . str_pad('Network', 9) . paint('http://' . $ip . ':' . $port . '/?token=' . rawurlencode($token), '36'));
        }
    }
    out('  ' . str_pad('Folder', 9) . Config::str('cwd'));
    out('  ' . str_pad('Sandbox', 9) . Config::str('sandbox'));
    out('  ' . str_pad('Codex', 9) . ($codex !== null ? $codex : paint('not found - run: npm install -g @openai/codex', '33')));
    if ($token !== '') {
        out('  ' . str_pad('Token', 9) . ($generated ? 'saved in ' . token_file() : 'set'));
    }
    if (!isset($options['verbose'])) {
        out('  ' . str_pad('Log', 9) . $logFile);
    }
    out();
    if (!is_loopback($host)) {
        out('  ' . paint('Anyone on your network with the token can run Codex on this device.', '33'));
        out();
    }
    out('  ' . paint('Press Ctrl+C to stop.', '2'));
    if (Config::get('credit')) {
        $author = Config::AUTHOR;
        out();
        out('  ' . paint('Made by @' . $author['handle'] . ' on Instagram: ', '2') . paint($author['url'], '4;2'));
    }
    out();
}

if (isset($options['open'])) {
    open_browser($loginUrl);
}

// Block until the server exits. Ctrl+C reaches both processes, so there is nothing to forward.
$exit = 0;
while (true) {
    $status = proc_get_status($process);
    if (!$status['running']) {
        $exit = (int) $status['exitcode'];
        break;
    }
    usleep(250_000);
}
proc_close($process);
exit($exit > 0 && $exit < 128 ? $exit : 0);
