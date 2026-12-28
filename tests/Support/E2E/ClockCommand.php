<?php

namespace Tests\Support\E2E;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Freezes the application clock for browser tests (two-factor codes, expiry). The frozen moment is read by
 * ServiceProvider::boot() on every request. Keep it within the session lifetime of real time.
 */
class ClockCommand extends Command
{
    public const FILE = 'tests/e2e/.runtime/clock.json';

    protected $signature = 'e2e:clock {action : set|clear} {timestamp? : Unix seconds}';

    protected $description = 'Freeze or release the application clock (e2e only)';

    public function handle(): int
    {
        $path = base_path(self::FILE);

        if ($this->argument('action') === 'clear') {
            File::delete($path);
            $this->line('clock cleared');

            return self::SUCCESS;
        }

        $timestamp = (string) $this->argument('timestamp');

        if (! ctype_digit($timestamp)) {
            $this->error('timestamp must be unix seconds');

            return self::INVALID;
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(['timestamp' => (int) $timestamp]));
        $this->line('clock set ' . $timestamp);

        return self::SUCCESS;
    }
}
