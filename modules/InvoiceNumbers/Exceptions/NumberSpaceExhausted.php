<?php

namespace Modules\InvoiceNumbers\Exceptions;

use RuntimeException;

/** Every draw was taken: the configured digits leave too few free numbers. */
class NumberSpaceExhausted extends RuntimeException
{
    public function __construct()
    {
        // The generator is a plain class that can run without the application; translate only when possible.
        $message = function_exists('app') && app()->bound('translator')
            ? trans('invoice-numbers::general.errors.exhausted')
            : 'No free invoice number was found; increase the digits in the invoice number settings.';

        parent::__construct($message);
    }
}
