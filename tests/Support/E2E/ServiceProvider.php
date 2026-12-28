<?php

namespace Tests\Support\E2E;

use Illuminate\Support\ServiceProvider as Provider;

/**
 * Tooling for the browser end-to-end stack. Registered by App\Providers\App
 * only when APP_ENV=e2e, so none of it exists in production or PHPUnit runs.
 */
class ServiceProvider extends Provider
{
    public function boot()
    {
        $clock = base_path(ClockCommand::FILE);

        if (is_file($clock)) {
            $timestamp = (int) (json_decode((string) file_get_contents($clock), true)['timestamp'] ?? 0);

            if ($timestamp > 0) {
                // App\Utilities\Date and Illuminate\Support\Carbon share Carbon's test clock.
                \Carbon\Carbon::setTestNow(\Carbon\Carbon::createFromTimestamp($timestamp));
            }
        }
    }

    public function register()
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ResetCommand::class,
                InspectCommand::class,
                PayCommand::class,
                ClockCommand::class,
                SettingCommand::class,
                IncomeTotalCommand::class,
                SmsInspectCommand::class,
                UserSecurityCommand::class,
            ]);
        }
    }
}
