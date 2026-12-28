<?php

namespace Modules\InvoiceNumbers\Exceptions;

use RuntimeException;

/** The invoice number has been used before in this company (also by a deleted invoice). */
class NumberAlreadyUsed extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(trans('invoice-numbers::general.errors.used'));
    }
}
