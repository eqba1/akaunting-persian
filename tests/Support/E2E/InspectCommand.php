<?php

namespace Tests\Support\E2E;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prints the database truth about one invoice as JSON, so browser tests can assert
 * ledger effects (transactions, statuses, card-to-card submissions) and not just the UI.
 */
class InspectCommand extends Command
{
    protected $signature = 'e2e:inspect {invoice : Document id}';

    protected $description = 'Dump invoice, transactions and card-to-card submissions as JSON (e2e only)';

    public function handle(): int
    {
        $id = (int) $this->argument('invoice');

        $invoice = DB::table('documents')->where('id', $id)->first(['id', 'company_id', 'document_number', 'status', 'amount', 'currency_code', 'deleted_at']);

        $transactions = DB::table('transactions')->where('document_id', $id)->whereNull('deleted_at')->orderBy('id')
            ->get(['id', 'company_id', 'type', 'amount', 'currency_code', 'payment_method', 'reference', 'account_id', 'number']);

        $submissions = DB::getSchemaBuilder()->hasTable('bank_transfer_submissions')
            ? DB::table('bank_transfer_submissions')->where('document_id', $id)->orderBy('id')
                ->get(['id', 'uuid', 'company_id', 'status', 'amount', 'currency_code', 'paid_at', 'payer_name', 'reference', 'receipt_path', 'receipt_mime', 'transaction_id', 'reviewed_by', 'reviewed_at', 'review_note'])
            : [];

        $submission_events = DB::getSchemaBuilder()->hasTable('bank_transfer_events')
            ? DB::table('bank_transfer_events')->whereIn('submission_id', collect($submissions)->pluck('id'))->orderBy('id')->get(['submission_id', 'event', 'user_id', 'note', 'created_at'])
            : [];

        $this->line(json_encode([
            'invoice' => $invoice,
            'submissions' => $submissions,
            'submission_events' => $submission_events,
            'transactions' => $transactions,
            'paid_total' => (float) $transactions->sum('amount'),
        ], JSON_UNESCAPED_UNICODE));

        return self::SUCCESS;
    }
}
