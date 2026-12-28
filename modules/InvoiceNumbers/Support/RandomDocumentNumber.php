<?php

namespace Modules\InvoiceNumbers\Support;

use App\Interfaces\Utility\DocumentNumber;
use App\Models\Common\Contact;
use App\Models\Document\Document;
use App\Utilities\DocumentNumber as SequentialDocumentNumber;
use Modules\InvoiceNumbers\Contracts\NumberSource;
use Modules\InvoiceNumbers\Models\Reservation;

/**
 * Random invoice numbers for companies that use them; everything else (bills, recurring templates,
 * companies with the module disabled or random numbers switched off) stays with core's sequence.
 */
class RandomDocumentNumber implements DocumentNumber
{
    public function __construct(
        protected SequentialDocumentNumber $sequential,
        protected NumberSource $source,
    ) {
    }

    public function getNextNumber(string $type, ?Contact $contact): string
    {
        $settings = InvoiceNumberSettings::current();

        if ($type !== Document::INVOICE_TYPE || ! $settings->active()) {
            return $this->sequential->getNextNumber($type, $contact);
        }

        $generator = new RandomNumberGenerator($this->source, (int) config('invoice-numbers.max_attempts', 100));

        return $generator->generate(
            (string) setting('invoice.number_prefix'),
            $settings->digits(),
            fn (string $number) => static::isTaken((int) company_id(), $type, $number),
        );
    }

    public function increaseNextNumber(string $type, ?Contact $contact): void
    {
        // The sequential counter stays accurate for when random numbers are switched off.
        $this->sequential->increaseNextNumber($type, $contact);
    }

    /**
     * Reserved, or already on a document of this company (including deleted ones and documents created
     * before the module was installed).
     */
    public static function isTaken(int $company_id, string $type, string $number): bool
    {
        return Reservation::withoutGlobalScopes()->where('company_id', $company_id)->where('type', $type)->where('number', $number)->exists()
            || Document::withoutGlobalScopes()->withTrashed()->where('company_id', $company_id)->where('type', $type)->where('document_number', $number)->exists();
    }
}
