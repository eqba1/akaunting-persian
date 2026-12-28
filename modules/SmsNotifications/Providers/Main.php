<?php

namespace Modules\SmsNotifications\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider as Provider;
use Modules\SmsNotifications\Console\ManagerDue;
use Modules\SmsNotifications\Console\Reconcile;
use Modules\SmsNotifications\Drivers\IppanelProvider;
use Modules\SmsNotifications\Drivers\KavenegarProvider;
use Modules\SmsNotifications\Drivers\ProviderRegistry;

class Main extends Provider
{
    public function boot()
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'sms-notifications');
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'sms-notifications');

        // Schema comes from the regular `php artisan migrate`, never from module:install inside
        // CreateCompany's transaction (MySQL DDL would commit it). Guarded with hasTable.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        // Test messages cost money: 5 per minute per user. Over the limit the administrator is sent back to
        // the settings page with a readable message instead of a bare 429 page.
        RateLimiter::for('sms-notifications-test', function (Request $request) {
            return Limit::perMinute(5)
                ->by('sms-notifications-test|' . optional($request->user())->id . '|' . $request->ip())
                ->response(fn () => redirect()
                    ->route('sms-notifications.settings.edit')
                    ->withErrors(['receptor' => trans('sms-notifications::general.settings.test_too_many')]));
        });
    }

    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/sms-notifications.php', 'sms-notifications');

        // New SMS services register here; the outbox and screens only see the SmsProvider contract.
        $this->app->singleton(ProviderRegistry::class, function () {
            $registry = new ProviderRegistry();

            $registry->add('kavenegar', fn () => new KavenegarProvider(config('sms-notifications.kavenegar')));
            $registry->add('ippanel', fn () => new IppanelProvider(config('sms-notifications.ippanel')));

            return $registry;
        });

        if ($this->app->runningInConsole()) {
            $this->commands([Reconcile::class, ManagerDue::class]);
        }

        if (app()->routesAreCached()) {
            return;
        }

        $this->loadRoutesFrom(__DIR__ . '/../Routes/admin.php');
    }
}
