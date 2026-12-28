<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolRejected;
use App\Mcp\ToolResult;
use App\Models\Document\Document;

class GetInvoice extends Tool
{
    public function name(): string { return 'get_invoice'; }

    public function title(): string { return 'Invoice details'; }

    public function description(): string
    {
        return 'Returns one invoice with its lines, taxes and totals, payments received, balance, and a PDF link that works without logging in for a limited time. Look it up by id or by invoice number.';
    }

    public function group(): string { return 'invoices'; }

    public function permission(): ?string { return 'read-sales-invoices'; }

    public function properties(): array
    {
        return [
            'invoice_id' => ['type' => 'integer'],
            'number' => ['type' => 'string', 'description' => 'Invoice number, e.g. INV-00012, when the id is not known.'],
        ];
    }

    public function rules(): array
    {
        return [
            'invoice_id' => 'nullable|integer|required_without:number',
            'number' => 'nullable|string|max:191',
        ];
    }

    public function handle(array $arguments): ToolResult
    {
        $invoice = static::find($arguments);

        $invoice->load(['items.taxes', 'totals', 'transactions']);

        $data = ListInvoices::row($invoice, $this) + [
            'customer_details' => [
                'email' => $invoice->contact_email,
                'phone' => $invoice->contact_phone,
                'tax_number' => $invoice->contact_tax_number,
                'address' => $invoice->contact_address,
                'city' => $invoice->contact_city,
                'state' => $invoice->contact_state,
                'zip_code' => $invoice->contact_zip_code,
                'country' => $invoice->contact_country,
            ],
            'lines' => $invoice->items->map(fn ($line) => [
                'item_id' => $line->item_id ?: null,
                'name' => $line->name,
                'description' => $line->description,
                'quantity' => (float) $line->quantity,
                'price' => $this->money($line->price, $invoice->currency_code),
                'total' => $this->money($line->total, $invoice->currency_code),
                'taxes' => $line->taxes->map(fn ($tax) => ['tax_id' => $tax->tax_id, 'name' => $tax->name, 'amount' => (float) $tax->amount])->values()->all(),
            ])->values()->all(),
            'totals' => $invoice->totals->sortBy('sort_order')->map(fn ($total) => [
                'code' => $total->code,
                'name' => $total->title,
                'amount' => $this->money($total->amount, $invoice->currency_code),
            ])->values()->all(),
            'payments' => $invoice->transactions->map(fn ($payment) => [
                'id' => $payment->id,
                'paid_at' => $this->dateOut($payment->paid_at),
                'amount' => $this->money($payment->amount, $payment->currency_code),
                'payment_method' => $payment->payment_method,
            ])->values()->all(),
            'notes' => $invoice->notes,
            'pdf_url' => $this->signedUrl('signed.invoices.pdf', ['invoice' => $invoice->id]),
            'link_expires_in_minutes' => (int) config('mcp.link_ttl', 60),
        ];

        return new ToolResult($data, 'Read invoice ' . $invoice->document_number, $invoice);
    }

    /** The invoice named by invoice_id or number, or a not_found rejection. */
    public static function find(array $arguments): Document
    {
        $query = Document::invoice();

        $invoice = ! empty($arguments['invoice_id'])
            ? $query->find($arguments['invoice_id'])
            : $query->where('document_number', $arguments['number'] ?? '')->first();

        if (! $invoice) {
            throw ToolRejected::notFound('invoice', $arguments['invoice_id'] ?? ($arguments['number'] ?? null));
        }

        return $invoice;
    }
}
