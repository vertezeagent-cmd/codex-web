<?php

declare(strict_types=1);

namespace CodexWeb;

/** Follows a growing text file and yields complete lines as they appear. */
final class TailReader
{
    /** @var resource|null */
    private $handle = null;
    private int $position = 0;
    private string $partial = '';

    public function __construct(private readonly string $path)
    {
    }

    /**
     * @param bool $flush also return a final line that has no trailing newline
     * @return string[]
     */
    public function lines(bool $flush = false): array
    {
        if ($this->handle === null) {
            $handle = @fopen($this->path, 'rb');
            if ($handle === false) {
                return [];
            }
            $this->handle = $handle;
        }
        clearstatcache(true, $this->path);
        fseek($this->handle, $this->position);
        $lines = [];
        while (($chunk = fread($this->handle, 65536)) !== false && $chunk !== '') {
            $this->position += strlen($chunk);
            $this->partial .= $chunk;
            while (($pos = strpos($this->partial, "\n")) !== false) {
                $lines[] = substr($this->partial, 0, $pos);
                $this->partial = substr($this->partial, $pos + 1);
            }
        }
        if ($flush && trim($this->partial) !== '') {
            $lines[] = $this->partial;
            $this->partial = '';
        }
        return $lines;
    }

    public function close(): void
    {
        if (is_resource($this->handle)) {
            fclose($this->handle);
        }
        $this->handle = null;
    }
}
