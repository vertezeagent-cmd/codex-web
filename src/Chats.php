<?php

declare(strict_types=1);

namespace CodexWeb;

/** Conversations. One JSON file per chat; every turn points to a run. */
final class Chats
{
    public static function path(string $id): string
    {
        return Store::root() . '/chats/' . $id . '.json';
    }

    public static function get(string $id): ?array
    {
        if (!Store::validId($id)) {
            return null;
        }
        $chat = Store::read(self::path($id));
        return is_array($chat) ? $chat : null;
    }

    public static function create(array $settings, string $title): array
    {
        Store::dir('chats');
        $now = time();
        $chat = [
            'id' => Store::id(),
            'title' => $title,
            'created' => $now,
            'updated' => $now,
            'thread_id' => null,
            'settings' => $settings,
            'turns' => [],
        ];
        Store::write(self::path($chat['id']), $chat);
        return $chat;
    }

    /** Read-modify-write under the global lock. $fn receives and returns the chat array. */
    public static function mutate(string $id, callable $fn): ?array
    {
        return Store::locked(static function () use ($id, $fn): ?array {
            $chat = self::get($id);
            if ($chat === null) {
                return null;
            }
            $updated = $fn($chat);
            Store::write(self::path($id), $updated);
            return $updated;
        });
    }

    /** Metadata of the active run of a chat, or null when idle. */
    public static function activeRun(array $chat): ?array
    {
        $turns = $chat['turns'] ?? [];
        if (!$turns) {
            return null;
        }
        $meta = Runs::meta((string) end($turns)['run_id']);
        if ($meta === null) {
            return null;
        }
        $meta = Runs::reconcile($meta);
        return Runs::isActive($meta) ? $meta : null;
    }

    /** @return array<int,array<string,mixed>> */
    public static function summaries(): array
    {
        $list = [];
        foreach (glob(Store::root() . '/chats/*.json') ?: [] as $file) {
            $chat = Store::read($file);
            if (!is_array($chat) || !isset($chat['id'])) {
                continue;
            }
            $list[] = [
                'id' => $chat['id'],
                'title' => $chat['title'],
                'created' => $chat['created'],
                'updated' => $chat['updated'],
                'running' => self::activeRun($chat) !== null,
                'cwd' => $chat['settings']['cwd'] ?? '',
            ];
        }
        usort($list, static fn(array $a, array $b): int => $b['updated'] <=> $a['updated']);
        return $list;
    }

    /** Client representation of a chat; optionally with the full event history of each turn. */
    public static function view(array $chat, bool $withEvents): array
    {
        $turns = [];
        $active = null;
        foreach ($chat['turns'] as $turn) {
            $run = Runs::meta((string) $turn['run_id']);
            if ($run !== null) {
                $run = Runs::reconcile($run);
            }
            $view = [
                'id' => $turn['id'],
                'run_id' => $turn['run_id'],
                'prompt' => $turn['prompt'],
                'attachments' => $turn['attachments'],
                'ts' => $turn['ts'],
                'status' => $run['status'] ?? 'unknown',
                'started' => $run['started'] ?? null,
                'finished' => $run['finished'] ?? null,
                'usage' => $run['usage'] ?? null,
            ];
            if ($run !== null && Runs::isActive($run)) {
                $active = $run['id'];
            }
            if ($withEvents) {
                $history = Runs::history((string) $turn['run_id']);
                $view['events'] = $history['events'];
                $view['last_seq'] = $history['last_seq'];
            }
            $turns[] = $view;
        }
        return [
            'id' => $chat['id'],
            'title' => $chat['title'],
            'created' => $chat['created'],
            'updated' => $chat['updated'],
            'settings' => $chat['settings'],
            'active_run' => $active,
            'turns' => $turns,
        ];
    }

    public static function delete(array $chat): void
    {
        foreach ($chat['turns'] as $turn) {
            Util::rmrf(Runs::path((string) $turn['run_id']));
            foreach ($turn['attachments'] ?? [] as $att) {
                Uploads::remove((string) ($att['id'] ?? ''));
            }
        }
        @unlink(self::path((string) $chat['id']));
    }

    /**
     * Validate user supplied settings on top of a base set.
     *
     * @param array<string,mixed> $in
     * @param array<string,mixed> $base
     * @return array<string,string>
     */
    public static function cleanSettings(array $in, array $base): array
    {
        $out = $base;
        if (array_key_exists('model', $in)) {
            $model = trim((string) $in['model']);
            if (preg_match('/^[A-Za-z0-9._:\/@+-]{0,100}$/', $model) !== 1) {
                throw new ApiError('bad_model', 'Invalid model name', 400);
            }
            $out['model'] = $model;
        }
        if (array_key_exists('effort', $in)) {
            $effort = (string) $in['effort'];
            if (!in_array($effort, Config::EFFORTS, true)) {
                throw new ApiError('bad_effort', 'Invalid reasoning effort', 400);
            }
            $out['effort'] = $effort;
        }
        if (array_key_exists('sandbox', $in)) {
            $sandbox = (string) $in['sandbox'];
            if (!in_array($sandbox, Config::SANDBOXES, true)) {
                throw new ApiError('bad_sandbox', 'Invalid permission mode', 400);
            }
            $out['sandbox'] = $sandbox;
        }
        if (array_key_exists('cwd', $in)) {
            $real = realpath(trim((string) $in['cwd']));
            if ($real === false || !is_dir($real)) {
                throw new ApiError('bad_cwd', 'The working folder does not exist', 400);
            }
            $out['cwd'] = $real;
        }
        return $out;
    }

    public static function titleFrom(string $prompt): string
    {
        $flat = trim((string) preg_replace('/\s+/u', ' ', $prompt));
        $title = Util::clip($flat, 60);
        return $title !== '' ? $title : 'New chat';
    }
}
