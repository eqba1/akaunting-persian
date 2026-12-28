<?php

namespace App\Http\Controllers\Portal;

use App\Abstracts\Http\Controller;
use App\Http\Requests\Portal\InvoicePaymentRequest;
use App\Models\Document\Document;
use App\Models\Document\PaymentRequest;
use App\Utilities\InvoicePaymentOptions;
use App\Utilities\Jalali;
use App\Utilities\PaymentRequests;
use App\Utilities\SellerAccounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Cheque and bank-transfer cards of the invoice link. The customer only declares a payment;
 * an admin approves it on the invoice (App\Http\Controllers\Sales\InvoicePayments).
 *
 * Method names avoid the CRUD names that App\Abstracts\Http\Controller guards with permissions:
 * guests reach these routes through the signed link.
 */
class InvoicePaymentRequests extends Controller
{
    public function form(Document $invoice, Request $request)
    {
        $this->authorizeInvoice($invoice);

        $code = (string) $request->get('payment_method', '');
        $methods = InvoicePaymentOptions::methodsFor($invoice);

        if (! isset($methods[$code]) || ! InvoicePaymentOptions::isManual($code)) {
            return response()->json([
                'code' => $code,
                'name' => 'N/A',
                'description' => '',
                'redirect' => false,
                'html' => '<p class="text-sm" role="alert">' . e(trans('invoice_payments.refused.method')) . '</p>',
            ]);
        }

        $service = app(PaymentRequests::class);
        $option = InvoicePaymentOptions::optionOf($code);

        $html = view('portal.invoices.payment-request', [
            'invoice' => $invoice,
            'code' => $code,
            'name' => $methods[$code],
            'option' => $option,
            'quote' => $service->quote($invoice),
            'pending' => $service->pending($invoice),
            // The customer's own declarations; cash payments recorded by the seller are not listed.
            'requests' => PaymentRequest::where('document_id', $invoice->id)->where('origin', '<>', 'admin')->orderByDesc('id')->limit(5)->get(),
            'submit_url' => URL::signedRoute('signed.invoices.payment-requests.submit', [$invoice->id]),
            'today' => Jalali::isActive() ? Jalali::format(now(), 'Y/m/d') : now()->format('Y-m-d'),
            'payees' => $option === InvoicePaymentOptions::CHEQUE ? SellerAccounts::chequePayees($invoice->currency_code) : [],
            'accounts' => $option === InvoicePaymentOptions::BANK_TRANSFER ? SellerAccounts::transferAccounts($invoice->currency_code) : [],
        ])->render();

        return response()->json([
            'code' => $code,
            'name' => $methods[$code],
            'description' => '',
            'redirect' => false,
            'html' => $html,
        ]);
    }

    public function submit(Document $invoice, InvoicePaymentRequest $request)
    {
        $this->authorizeInvoice($invoice);

        $origin = $request->isPortal($invoice->company_id) ? 'portal' : 'signed';

        $result = app(PaymentRequests::class)->submit($invoice, $request->input('payment_method'), $request->details(), $origin);

        if (is_string($result)) {
            flash(trans('invoice_payments.refused.' . $result))->error()->important();
        } else {
            flash(trans('invoice_payments.submitted'))->success()->important();
        }

        return redirect(URL::signedRoute('signed.invoices.show', [$invoice->id]));
    }

    protected function authorizeInvoice(Document $invoice): void
    {
        if ($invoice->type !== Document::INVOICE_TYPE) {
            abort(404);
        }
    }
}
