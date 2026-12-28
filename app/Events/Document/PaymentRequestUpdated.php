<?php

namespace App\Events\Document;

use App\Models\Document\Document;

/**
 * A customer's payment declaration on an invoice was submitted, approved or rejected: cheque, bank
 * transfer and expected cash (App\Utilities\PaymentRequests) or card-to-card (bank-transfer module).
 * Raised after the change is saved; listeners (customer SMS) must never stop it.
 */
class PaymentRequestUpdated
{
    public const SUBMITTED = 'submitted';
    public const APPROVED = 'approved';
    public const REJECTED = 'rejected';

    /**
     * @param  string  $option  App\Utilities\InvoicePaymentOptions option (cheque, bank_transfer, receipt, cash)
     * @param  string  $key  the request's own id ("request:12", "card:7")
     */
    public function __construct(
        public Document $document,
        public string $stage,
        public string $option,
        public string $amount,
        public string $currency_code,
        public string $key,
        public ?string $reason = null,
    ) {
    }

    /** The payment method as the customer knows it ("پرداخت چک", "حواله بانکی", ...). */
    public function methodLabel(): string
    {
        return (string) trans('invoice_payments.options.' . $this->option);
    }
}
