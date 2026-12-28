<?php

namespace Tests\Support\E2E;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class ResetCommand extends Command
{
    protected $signature = 'e2e:reset {--force : Required; drops every table in the e2e database}';

    protected $description = 'Recreate the E2E database schema and load the fixed browser-test fixtures';

    public function handle(): int
    {
        $database = (string) config('database.connections.' . config('database.default') . '.database');

        // Refuse anything that is not unmistakably the disposable e2e database.
        if (! app()->environment('e2e') || ! str_ends_with($database, '_e2e') || ! $this->option('force')) {
            $this->error('Refusing to reset: requires APP_ENV=e2e, a *_e2e database and --force.');

            return self::FAILURE;
        }

        $started = microtime(true);

        File::delete(base_path(ClockCommand::FILE));
        \Carbon\Carbon::setTestNow();

        $this->line('Dropping and migrating ' . $database);
        Artisan::call('migrate:fresh', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => \Database\Seeds\Permissions::class, '--force' => true]);

        Cache::flush();
        File::cleanDirectory(storage_path('framework/sessions'));

        $data = (new Fixtures())->load();

        $path = base_path('tests/e2e/.runtime/fixtures.json');
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        Cache::flush();

        $this->info(sprintf('E2E fixtures loaded in %.1fs -> %s', microtime(true) - $started, $path));

        return self::SUCCESS;
    }
}
