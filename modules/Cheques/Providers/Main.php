<?php

namespace Modules\Cheques\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider as Provider;
use Modules\Cheques\Console\Reminder;

class Main extends Provider
{
    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->loadRoutes();
    }

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->loadTranslations();
        $this->loadViews();
        $this->loadMigrations();
        $this->loadCommands();
    }

    public function loadTranslations()
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'cheques');
    }

    public function loadViews()
    {
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'cheques');
    }

    public function loadMigrations()
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }

    public function loadCommands()
    {
        if (! $this->app->runningInConsole()) {
            return;
        }

        $this->commands([
            Reminder::class,
        ]);

        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);

            $schedule->command('reminder:cheque')->dailyAt(config('app.schedule_time', '09:00'));
        });
    }

    public function loadRoutes()
    {
        if (app()->routesAreCached()) {
            return;
        }

        $this->loadRoutesFrom(__DIR__ . '/../Routes/admin.php');
    }

    public function provides()
    {
        return [];
    }
}
