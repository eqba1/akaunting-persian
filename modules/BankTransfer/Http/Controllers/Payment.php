<?php

namespace Modules\BankTransfer\Http\Controllers;

use App\Abstracts\Http\PaymentController;
use App\Http\Requests\Portal\InvoicePayment as PaymentRequest;
use App\Models\Document\Document;
use App\Utilities\Jalali;
use App\Utilities\SellerAccounts;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\BankTransfer\Exceptions\SubmissionRefused;
use Modules\BankTransfer\Http\Requests\Submission as SubmissionRequest;
use Modules\BankTransfer\Models\Submission;
use Modules\BankTransfer\Services\SubmissionService;
use Modules\BankTransfer\Support\BankTransferSettings;

class Payment extends PaymentController
{
    public $alias = 'bank-transfer';

    public $type = 'redirect';

    public function show(Document $invoice, PaymentRequest $request, $cards = [])
    {
        $this->authorizeInvoice($invoice);

        $settings = BankTransferSettings::current();

        $submissions = Submission::where('document_id', $invoice->id)->orderByDesc('id')->get();

        $receipt_urls = $submissions->filter(fn ($s) => $s->receipt_path)->mapWithKeys(fn ($s) => [$s->id => $this->receiptUrl($invoice, $s)]);

        $html = view('bank-transfer::show', [
            'invoice' => $invoice,
            'settings' => $settings,
            'quote' => app(SubmissionService::class)->quote($invoice),
            'accounts' => SellerAccounts::cardAccounts($invoice->currency_code),
            'submissions' => $submissions,
            'receipt_urls' => $receipt_urls,
            'submit_url' => $this->getModuleUrl($invoice, 'submit'),
            'today' => Jalali::isActive() ? Jalali::format(now(), 'Y/m/d') : now()->format('Y-m-d'),
            'contact_name' => $invoice->contact_name,
        ])->render();

        return response()->json([
            'code' => BankTransferSettings::METHOD_CODE,
            'name' => $settings->name(),
            'description' => '',
            'redirect' => false,
            'html' => $html,
        ]);
    }

    public function submit(Document $invoice, SubmissionRequest $request)
    {
        $this->authorizeInvoice($invoice);

        $origin = $request->isPortal($invoice->company_id) ? 'portal' : 'signed';

        // The admin may have left card-to-card out of this invoice's payment options.
        if (! \App\Utilities\InvoicePaymentOptions::optionAllowed($invoice, BankTransferSettings::METHOD_CODE)) {
            flash(trans('invoice_payments.refused.method'))->error()->important();

            return redirect($this->getInvoiceUrl($invoice));
        }

        try {
            app(SubmissionService::class)->submit($invoice, $request->declaration(), null, $origin);
        } catch (SubmissionRefused $e) {
            flash($e->translated())->error()->important();

            return redirect($this->getInvoiceUrl($invoice));
        }

        flash(trans('bank-transfer::general.messages.submitted'))->success()->important();

        return redirect($this->getInvoiceUrl($invoice));
    }

    /**
     * A receipt is visible only through the invoice it belongs to: the portal owner, or the holder
     * of a short-lived signed link issued on that invoice's signed page.
     */
    public function receipt(string $submission)
    {
        $record = Submission::where('uuid', $submission)->firstOrFail();

        if (request()->isPortal($record->company_id)) {
            $contact = user()?->contact;

            if (! $contact || (int) $contact->id !== (int) $record->contact_id) {
                abort(403);
            }
        }

        return static::streamReceipt($record);
    }

    public static function streamReceipt(Submission $record)
    {
        $disk = Storage::disk(config('bank-transfer.receipt.disk'));

        if (! $record->receipt_path || ! $disk->exists($record->receipt_path)) {
            abort(404);
        }

        $extension = config('bank-transfer.receipt.mimetypes')[$record->receipt_mime] ?? 'bin';

        return $disk->response($record->receipt_path, 'receipt-' . $record->uuid . '.' . $extension, [
            'Content-Type' => $record->receipt_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }

    protected function receiptUrl(Document $invoice, Submission $submission): string
    {
        if (request()->isPortal($invoice->company_id)) {
            return route('portal.bank-transfer.submissions.receipt', $submission->uuid);
        }

        return URL::temporarySignedRoute(
            'signed.bank-transfer.submissions.receipt',
            now()->addMinutes((int) config('bank-transfer.signed_receipt_minutes', 30)),
            [$submission->uuid],
        );
    }

    protected function authorizeInvoice(Document $invoice): void
    {
        if ($invoice->type !== Document::INVOICE_TYPE) {
            abort(404);
        }

        if (request()->isPortal($invoice->company_id)) {
            $contact = user()?->contact;

            if (! $contact || (int) $contact->id !== (int) $invoice->contact_id) {
                abort(403);
            }
        }
    }
}
