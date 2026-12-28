<?php

namespace Tests\Support\E2E;

use App\Jobs\Banking\CreateBankingDocumentTransaction;
use App\Models\Common\Company;
use App\Models\Document\Document;
use App\Traits\Jobs;
use App\Traits\Transactions;
use Illuminate\Console\Command;

/**
 * Records payment of an invoice's whole balance through the core job, as an admin would do on the
 * invoice page. For browser tests that need a paid invoice, not the payment form itself.
 */
class PayCommand extends Command
{
    use Jobs, Transactions;

    protected $signature = 'e2e:pay {invoice : Document id}';

    protected $description = 'Record full payment of an invoice (e2e only)';

    public function handle(): int
    {
        $invoice = Document::allCompanies()->invoice()->findOrFail((int) $this->argument('invoice'));

        Company::findOrFail($invoice->company_id)->makeCurrent(true);

        $this->dispatch(new CreateBankingDocumentTransaction($invoice, [
            'type' => 'income',
            'number' => $this->getNextTransactionNumber(),
        ]));

        $this->line($invoice->fresh()->status);

        return self::SUCCESS;
    }
}
