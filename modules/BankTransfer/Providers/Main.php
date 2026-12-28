<?php

namespace Modules\BankTransfer\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider as Provider;

class Main extends Provider
{
    public function boot()
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'bank-transfer');
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'bank-transfer');

        // Schema comes from the regular `php artisan migrate`, never from module:install inside
        // CreateCompany's transaction (MySQL DDL would commit it). Guarded with hasTable.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        RateLimiter::for('bank-transfer-submit', function (Request $request) {
            $invoice = $request->route('invoice');
            $invoice_id = is_object($invoice) ? $invoice->getKey() : (string) $invoice;

            return Limit::perMinute(5)->by('bank-transfer-submit|' . $request->ip() . '|' . $invoice_id);
        });
    }

    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/bank-transfer.php', 'bank-transfer');

        if (app()->routesAreCached()) {
            return;
        }

        foreach (['admin.php', 'portal.php', 'signed.php'] as $route) {
            $this->loadRoutesFrom(__DIR__ . '/../Routes/' . $route);
        }
    }
}
