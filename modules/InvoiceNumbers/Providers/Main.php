<?php

namespace Modules\InvoiceNumbers\Providers;

use App\Http\Requests\Document\Document as DocumentRequest;
use App\Interfaces\Utility\DocumentNumber;
use App\Models\Document\Document;
use Illuminate\Support\ServiceProvider as Provider;
use Illuminate\Validation\ValidationException;
use Modules\InvoiceNumbers\Contracts\NumberSource;
use Modules\InvoiceNumbers\Observers\DocumentNumberObserver;
use Modules\InvoiceNumbers\Support\InvoiceNumberSettings;
use Modules\InvoiceNumbers\Support\RandomDocumentNumber;
use Modules\InvoiceNumbers\Support\SecureNumberSource;

class Main extends Provider
{
    public function boot()
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'invoice-numbers');
        $this->loadViewsFrom(__DIR__ . '/../Resources/views', 'invoice-numbers');

        // Schema comes from the regular `php artisan migrate`, never from module:install inside
        // CreateCompany's transaction (MySQL DDL would commit it). Guarded with hasTable.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        Document::observe(DocumentNumberObserver::class);

        // After core validation has passed (its afterResolving callback is registered first), turn a number
        // used before — including by a deleted invoice — into an error on the number field.
        $this->app->afterResolving(DocumentRequest::class, function (DocumentRequest $request) {
            if ($request->input('type') !== Document::INVOICE_TYPE || ! InvoiceNumberSettings::moduleEnabledFor((int) company_id())) {
                return;
            }

            $number = (string) $request->input('document_number');
            $current = $request->route('invoice');
            $current_number = is_object($current) ? (string) $current->document_number : null;

            if ($number === '' || $number === $current_number) {
                return;
            }

            if (RandomDocumentNumber::isTaken((int) company_id(), Document::INVOICE_TYPE, $number)) {
                throw ValidationException::withMessages([
                    'document_number' => trans('invoice-numbers::general.errors.used'),
                ]);
            }
        });
    }

    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/invoice-numbers.php', 'invoice-numbers');

        $this->app->bindIf(NumberSource::class, SecureNumberSource::class);

        // Module providers register after core's Binding provider, so this replaces the sequential
        // implementation; RandomDocumentNumber falls back to it wherever random numbers are not in effect.
        $this->app->bind(DocumentNumber::class, RandomDocumentNumber::class);

        if (app()->routesAreCached()) {
            return;
        }

        $this->loadRoutesFrom(__DIR__ . '/../Routes/admin.php');
    }
}
