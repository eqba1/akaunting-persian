<?php

namespace App\Logging;

use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use RuntimeException;

class BoundedFileHandler extends AbstractProcessingHandler
{
    public const MAX_BYTES = 10 * 1024 * 1024;

    public const MAX_ARCHIVES = 7;

    public function __construct(
        private readonly string $path,
        private readonly int $maxBytes = self::MAX_BYTES,
        private readonly int $maxFiles = self::MAX_ARCHIVES,
        int|string|Level $level = Level::Debug,
        bool $bubble = true
    ) {
        if ($maxBytes < 1024 || $maxFiles < 0) {
            throw new \InvalidArgumentException('Invalid log size or retention limit.');
        }

        parent::__construct($level, $bubble);
    }

    protected function write(LogRecord $record): void
    {
        $directory = dirname($this->path);

        if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
            throw new RuntimeException("Could not create log directory: {$directory}");
        }

        // All PHP workers use the same stable lock, even while log files are renamed.
        $lock = fopen($this->path . '.lock', 'c');

        if ($lock === false) {
            throw new RuntimeException("Could not open log lock: {$this->path}.lock");
        }

        try {
            if (!flock($lock, LOCK_EX)) {
                throw new RuntimeException("Could not lock log: {$this->path}");
            }

            $message = (string) $record->formatted;

            if (strlen($message) > $this->maxBytes) {
                $marker = "\n[log record truncated to fit file size limit]\n";
                $message = substr($message, 0, $this->maxBytes - strlen($marker)) . $marker;
            }

            $this->shrinkLegacyFile();

            $size = is_file($this->path) ? filesize($this->path) : 0;

            if ($size === false) {
                throw new RuntimeException("Could not read log size: {$this->path}");
            }

            if ($size > 0 && $size + strlen($message) > $this->maxBytes) {
                $this->rotate();
            }

            $file = fopen($this->path, 'ab');

            if ($file === false) {
                throw new RuntimeException("Could not open log: {$this->path}");
            }

            try {
                chmod($this->path, 0640);
                $remaining = strlen($message);
                $offset = 0;

                while ($remaining > 0) {
                    $written = fwrite($file, substr($message, $offset));

                    if ($written === false || $written === 0) {
                        throw new RuntimeException("Could not write log: {$this->path}");
                    }

                    $offset += $written;
                    $remaining -= $written;
                }
            } finally {
                fclose($file);
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function rotate(): void
    {
        if ($this->maxFiles === 0) {
            if (is_file($this->path) && !unlink($this->path)) {
                throw new RuntimeException("Could not remove old log: {$this->path}");
            }

            return;
        }

        $oldest = $this->path . '.' . $this->maxFiles;

        if (is_file($oldest) && !unlink($oldest)) {
            throw new RuntimeException("Could not remove old log: {$oldest}");
        }

        for ($index = $this->maxFiles - 1; $index >= 1; $index--) {
            $source = $this->path . '.' . $index;

            if (is_file($source) && !rename($source, $this->path . '.' . ($index + 1))) {
                throw new RuntimeException("Could not rotate log: {$source}");
            }
        }

        if (is_file($this->path) && !rename($this->path, $this->path . '.1')) {
            throw new RuntimeException("Could not rotate log: {$this->path}");
        }
    }

    private function shrinkLegacyFile(): void
    {
        if (!is_file($this->path)) {
            return;
        }

        clearstatcache(true, $this->path);
        $size = filesize($this->path);

        if ($size === false || $size <= $this->maxBytes) {
            return;
        }

        // Preserve the most recent bytes of an existing oversized laravel.log.
        $source = fopen($this->path, 'rb');
        $target = fopen($this->path . '.trim', 'wb');

        if ($source === false || $target === false) {
            if (is_resource($source)) {
                fclose($source);
            }

            if (is_resource($target)) {
                fclose($target);
            }

            throw new RuntimeException("Could not trim old log: {$this->path}");
        }

        try {
            chmod($this->path . '.trim', 0640);

            if (fseek($source, -$this->maxBytes, SEEK_END) !== 0 ||
                stream_copy_to_stream($source, $target, $this->maxBytes) !== $this->maxBytes) {
                throw new RuntimeException("Could not copy tail of old log: {$this->path}");
            }
        } finally {
            fclose($source);
            fclose($target);
        }

        if (!rename($this->path . '.trim', $this->path)) {
            throw new RuntimeException("Could not replace old log: {$this->path}");
        }
    }
}
