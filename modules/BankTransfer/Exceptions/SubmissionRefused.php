<?php

namespace Modules\BankTransfer\Exceptions;

class SubmissionRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }

    public function translated(): string
    {
        return trans('bank-transfer::general.refused.' . $this->reason);
    }
}
