<?php

namespace Modules\BankTransfer\Services;

use Modules\BankTransfer\Models\Submission;

final class ReviewResult
{
    public function __construct(
        public readonly Submission $submission,
        public readonly bool $changed,
        public readonly ?string $reason = null,
    ) {
    }

    public function message(): string
    {
        return $this->changed
            ? trans('bank-transfer::general.review.' . $this->submission->status)
            : trans('bank-transfer::general.review_refused.' . $this->reason);
    }

    public function level(): string
    {
        return $this->changed ? 'success' : 'warning';
    }
}
