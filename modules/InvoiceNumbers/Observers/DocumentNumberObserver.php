<?php

namespace Modules\InvoiceNumbers\Observers;

use App\Models\Document\Document;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\InvoiceNumbers\Exceptions\NumberAlreadyUsed;
use Modules\InvoiceNumbers\Models\Reservation;
use Modules\InvoiceNumbers\Support\InvoiceNumberSettings;
use Modules\InvoiceNumbers\Support\RandomDocumentNumber;

/**
 * Reserves an invoice number when an invoice is saved with it — through the form, the API, an import
 * or a copy — and refuses a number that has been used before. Runs in the save's own transaction when
 * there is one; the unique key decides between two saves racing for the same number.
 */
class DocumentNumberObserver
{
    public function creating(Document $document): void
    {
        $this->reserve($document);
    }

    public function updating(Document $document): void
    {
        if ($document->isDirty('document_number')) {
            $this->reserve($document);
        }
    }

    public function created(Document $document): void
    {
        Reservation::withoutGlobalScopes()
            ->where('company_id', $document->company_id)
            ->where('type', $document->type)
            ->where('number', $document->document_number)
            ->whereNull('document_id')
            ->update(['document_id' => $document->id]);
    }

    protected function reserve(Document $document): void
    {
        if ($document->type !== Document::INVOICE_TYPE || ! InvoiceNumberSettings::moduleEnabledFor((int) $document->company_id)) {
            return;
        }

        $number = (string) $document->document_number;

        if (RandomDocumentNumber::isTaken((int) $document->company_id, $document->type, $number)) {
            throw new NumberAlreadyUsed();
        }

        try {
            // A savepoint, so a duplicate key does not abort an enclosing transaction.
            DB::transaction(fn () => Reservation::withoutGlobalScopes()->create([
                'company_id' => $document->company_id,
                'type' => $document->type,
                'number' => $number,
                'document_id' => $document->exists ? $document->id : null,
            ]));
        } catch (QueryException $e) {
            // Another save reserved it between the check and the insert.
            throw new NumberAlreadyUsed();
        }
    }
}
