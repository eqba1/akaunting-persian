<?php

namespace App\Providers;

use App\Interfaces\Utility\DocumentNumber as DocumentNumberInterface;
use App\Interfaces\Utility\TransactionNumber as TransactionNumberInterface;
use App\Utilities\DocumentNumber;
use App\Utilities\Pdf\MpdfWrapper;
use App\Utilities\TransactionNumber;
use Barryvdh\DomPDF\PDF as DompdfWrapper;
use Illuminate\Support\ServiceProvider;

class Binding extends ServiceProvider
{
    /**
     * All container bindings that should be registered.
     *
     * @var array
     */
    public array $bindings = [
        DocumentNumberInterface::class => DocumentNumber::class,
        TransactionNumberInterface::class => TransactionNumber::class,
    ];

    public function register()
    {
        // Every PDF (invoices, bills, payments, reports, e-mail attachments) is made through 'dompdf.wrapper'.
        // dompdf cannot lay out right-to-left scripts (no bidi, no OpenType shaping), so those languages get
        // mPDF behind the same methods. Decided per resolution, after the request's locale is known. This
        // provider registers after the non-deferred laravel-dompdf provider, so this binding replaces its own.
        $this->app->bind('dompdf.wrapper', function ($app) {
            if (language()->direction() === 'rtl') {
                return new MpdfWrapper($app['files']);
            }

            return new DompdfWrapper($app['dompdf'], $app['config'], $app['files'], $app['view']);
        });
    }
}
