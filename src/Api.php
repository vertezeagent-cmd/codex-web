<?php

declare(strict_types=1);

namespace CodexWeb;

final class Api
{
    private const MAX_PROMPT = 400_000;
    private const MAX_UPLOAD_FILES = 10;
    private const STREAM_SECONDS = 40;

    public static function dispatch(string $path): never
    {
        Http::securityHeaders();
        try {
            Http::guardRequest();
            if (!Auth::check()) {
                throw new ApiError('unauthorized', 'Authentication required', 401);
            }
            $route = Http::method() . ' ' . $path;
            $data = match ($route) {
                'GET /api/health' => self::health(),
                'GET /api/doctor' => self::doctor(),
                'GET /api/chats' => ['chats' => Chats::summaries()],
                'GET /api/chat' => self::chat(),
                'POST /api/chat/rename' => self::rename(),
                'POST /api/chat/delete' => self::delete(),
                'POST /api/chat/settings' => self::settings(),
                'POST /api/send' => self::send(),
                'POST /api/stop' => self::stop(),
                'GET /api/events' => self::events(),
                'GET /api/stream' => self::stream(),
                'POST /api/upload' => self::upload(),
                'GET /api/file' => self::file(),
                'GET /api/fs' => self::fs(),
                default => throw new ApiError('not_found', 'Unknown endpoint', 404),
            };
            Http::json($data);
        } catch (ApiError $e) {
            Http::error($e);
        } catch (\Throwable $e) {
            error_log('[codex-web] ' . $e::class . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            Http::error(new ApiError('internal', 'Internal error', 500));
        }
    }

    private static function health(): array
    {
        $bin = Proc::which(Config::str('codex_bin'));
        return [
            'ok' => true,
            'version' => Config::str('version'),
            'time' => time(),
            'codex' => ['found' => $bin !== null, 'path' => $bin],
            'transport' => Page::transport(),
        ];
    }

    private static function doctor(): array
    {
        $bin = Proc::which(Config::str('codex_bin'));
        $result = [
            'php' => PHP_VERSION,
            'codex' => ['found' => $bin !== null, 'path' => $bin, 'version' => '', 'login' => ''],
            'data' => Config::str('data'),
            'cwd' => Config::str('cwd'),
        ];
        if ($bin !== null) {
            $v = Proc::capture([$bin, '--version'], 15);
            $result['codex']['version'] = trim($v['out'] !== '' ? $v['out'] : $v['err']);
            $l = Proc::capture([$bin, 'login', 'status'], 15);
            $result['codex']['login'] = trim($l['out'] !== '' ? $l['out'] : $l['err']);
        }
        return $result;
    }

    private static function chatFromQuery(): array
    {
        $chat = Chats::get(Http::query('id'));
        if ($chat === null) {
            throw new ApiError('chat_not_found', 'Chat not found', 404);
        }
        return $chat;
    }

    private static function chat(): array
    {
        return ['chat' => Chats::view(self::chatFromQuery(), true)];
    }

    private static function rename(): array
    {
        $in = Http::body();
        $title = Util::clip(trim((string) preg_replace('/\s+/u', ' ', (string) ($in['title'] ?? ''))), 80);
        if ($title === '') {
            throw new ApiError('bad_title', 'The title cannot be empty', 400);
        }
        $chat = Chats::mutate((string) ($in['id'] ?? ''), static function (array $c) use ($title): array {
            $c['title'] = $title;
            return $c;
        });
        if ($chat === null) {
            throw new ApiError('chat_not_found', 'Chat not found', 404);
        }
        return ['ok' => true, 'title' => $title];
    }

    private static function delete(): array
    {
        $in = Http::body();
        $chat = Chats::get((string) ($in['id'] ?? ''));
        if ($chat === null) {
            throw new ApiError('chat_not_found', 'Chat not found', 404);
        }
        if (Chats::activeRun($chat) !== null) {
            throw new ApiError('busy', 'Stop the running task before deleting this chat', 409);
        }
        Chats::delete($chat);
        return ['ok' => true];
    }

    private static function settings(): array
    {
        $in = Http::body();
        $chat = Chats::get((string) ($in['id'] ?? ''));
        if ($chat === null) {
            throw new ApiError('chat_not_found', 'Chat not found', 404);
        }
        $clean = Chats::cleanSettings((array) ($in['settings'] ?? []), $chat['settings']);
        Chats::mutate($chat['id'], static function (array $c) use ($clean): array {
            $c['settings'] = $clean;
            return $c;
        });
        return ['ok' => true, 'settings' => $clean];
    }

    private static function send(): array
    {
        $in = Http::body();
        $prompt = trim((string) ($in['prompt'] ?? ''));
        $ids = array_values(array_filter((array) ($in['attachments'] ?? []), static fn($v): bool => Store::validId($v)));
        if ($prompt === '' && !$ids) {
            throw new ApiError('empty_prompt', 'Write a message first', 400);
        }
        if (strlen($prompt) > self::MAX_PROMPT) {
            throw new ApiError('too_large', 'The message is too long', 413);
        }
        if (Proc::which(Config::str('codex_bin')) === null) {
            throw new ApiError('codex_missing', 'The Codex CLI was not found. Install it or set CODEX_BIN.', 503);
        }
        if ($prompt === '') {
            $prompt = 'Please look at the attached file(s).';
        }

        $incoming = is_array($in['settings'] ?? null) ? $in['settings'] : [];
        $chatId = isset($in['chat_id']) ? (string) $in['chat_id'] : '';

        $created = Store::locked(static function () use ($chatId, $incoming, $prompt, $ids): array {
            if ($chatId !== '') {
                $chat = Chats::get($chatId);
                if ($chat === null) {
                    throw new ApiError('chat_not_found', 'Chat not found', 404);
                }
                if (Chats::activeRun($chat) !== null) {
                    throw new ApiError('busy', 'A task is already running in this chat', 409);
                }
                $chat['settings'] = Chats::cleanSettings($incoming, $chat['settings']);
            } else {
                $settings = Chats::cleanSettings($incoming, Config::defaults());
                $chat = Chats::create($settings, Chats::titleFrom($prompt));
            }

            $attachments = Uploads::resolve($ids);
            $run = Runs::create($chat, $prompt, $attachments);
            Uploads::markAttached($ids);

            $turn = [
                'id' => Store::id(),
                'run_id' => $run['id'],
                'prompt' => $prompt,
                'attachments' => array_map([Uploads::class, 'publicMeta'], $attachments),
                'ts' => time(),
            ];
            $chat['turns'][] = $turn;
            $chat['updated'] = time();
            if (count($chat['turns']) === 1) {
                $chat['title'] = Chats::titleFrom($prompt);
            }
            Store::write(Chats::path($chat['id']), $chat);
            return ['chat' => $chat, 'run' => $run];
        });

        try {
            Runs::spawn((string) $created['run']['id']);
        } catch (ApiError $e) {
            Runs::patch((string) $created['run']['id'], ['status' => 'failed', 'finished' => time()]);
            throw $e;
        }
        Uploads::purgeStale();

        return [
            'chat' => Chats::view($created['chat'], false),
            'run_id' => $created['run']['id'],
        ];
    }

    private static function stop(): array
    {
        $in = Http::body();
        $run = (string) ($in['run'] ?? '');
        if (Runs::meta($run) === null) {
            throw new ApiError('run_not_found', 'Run not found', 404);
        }
        Runs::requestStop($run);
        return ['ok' => true];
    }

    private static function runFromQuery(): array
    {
        $meta = Runs::meta(Http::query('run'));
        if ($meta === null) {
            throw new ApiError('run_not_found', 'Run not found', 404);
        }
        return Runs::reconcile($meta);
    }

    /** Plain polling alternative to the event stream. */
    private static function events(): array
    {
        $meta = self::runFromQuery();
        $page = Runs::events((string) $meta['id'], max(0, (int) Http::query('after', '0')));
        return $page + ['status' => $meta['status']];
    }

    /** Server-sent events. Reconnects resume from Last-Event-ID or ?after=. */
    private static function stream(): never
    {
        $meta = self::runFromQuery();
        $id = (string) $meta['id'];
        $after = max((int) Http::query('after', '0'), (int) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? 0));

        ignore_user_abort(false);
        set_time_limit(0);
        Http::unbuffer();
        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-store, no-transform');
        header('X-Accel-Buffering: no');
        echo "retry: 400\n\n";
        flush();

        $file = Runs::path($id, 'events.jsonl');
        $fh = fopen($file, 'rb');
        if ($fh === false) {
            exit;
        }
        $pos = 0;
        $began = time();
        $lastWrite = time();
        $lastCheck = 0.0;
        $closing = false;

        while (true) {
            clearstatcache(true, $file);
            fseek($fh, $pos);
            $sent = false;
            while (($line = fgets($fh)) !== false) {
                if (!str_ends_with($line, "\n")) {
                    break;
                }
                $pos += strlen($line);
                if (preg_match('/^\{"seq":(\d+)/', $line, $m) !== 1 || (int) $m[1] <= $after) {
                    continue;
                }
                echo 'id: ' . $m[1] . "\ndata: " . rtrim($line) . "\n\n";
                $sent = true;
            }
            if ($sent) {
                flush();
                $lastWrite = time();
            }
            if (connection_aborted()) {
                break;
            }
            if ($closing) {
                echo 'event: end' . "\n" . 'data: ' . json_encode(['status' => (Runs::meta($id)['status'] ?? 'unknown')]) . "\n\n";
                flush();
                break;
            }
            if (microtime(true) - $lastCheck > 0.4) {
                $lastCheck = microtime(true);
                $current = Runs::meta($id);
                if ($current === null) {
                    break;
                }
                $current = Runs::reconcile($current);
                if (!Runs::isActive($current)) {
                    $closing = true;
                    continue;
                }
            }
            if (time() - $lastWrite >= 10) {
                echo ": ping\n\n";
                flush();
                $lastWrite = time();
            }
            if (time() - $began >= self::STREAM_SECONDS) {
                break;
            }
            usleep(100_000);
        }
        fclose($fh);
        exit;
    }

    private static function upload(): array
    {
        if (empty($_FILES)) {
            throw new ApiError('no_files', 'No files were received. The upload may exceed the server limit.', 400);
        }
        $files = [];
        foreach ($_FILES as $field) {
            if (is_array($field['name'])) {
                foreach (array_keys($field['name']) as $i) {
                    $files[] = [
                        'name' => $field['name'][$i], 'tmp_name' => $field['tmp_name'][$i],
                        'error' => $field['error'][$i], 'size' => $field['size'][$i],
                    ];
                }
            } else {
                $files[] = $field;
            }
        }
        if (count($files) > self::MAX_UPLOAD_FILES) {
            throw new ApiError('too_many', 'Too many files in one upload', 400);
        }
        $stored = [];
        foreach ($files as $file) {
            $stored[] = Uploads::store($file);
        }
        return ['files' => $stored];
    }

    private static function file(): never
    {
        $meta = Uploads::find(Http::query('id'));
        if ($meta === null) {
            throw new ApiError('file_not_found', 'File not found', 404);
        }
        $inline = !empty($meta['image']) && in_array($meta['mime'], Uploads::IMAGE_TYPES, true);
        header('Content-Type: ' . ($inline ? $meta['mime'] : 'application/octet-stream'));
        header('Content-Length: ' . filesize($meta['path']));
        header('Cache-Control: private, max-age=3600');
        $name = rawurlencode((string) $meta['name']);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . "; filename*=UTF-8''" . $name);
        readfile($meta['path']);
        exit;
    }

    private static function fs(): array
    {
        return Fs::browse(Http::query('path'), Http::query('hidden') === '1');
    }
}
