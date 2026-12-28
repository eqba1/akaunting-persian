<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolRejected;
use App\Mcp\ToolResult;
use App\Models\Common\Contact;
use App\Models\Document\Document;

class GetCustomer extends Tool
{
    public function name(): string { return 'get_customer'; }

    public function title(): string { return 'Customer details'; }

    public function description(): string
    {
        return 'Returns one customer with full address, contact details, open (unpaid) balance per currency and the latest invoices.';
    }

    public function group(): string { return 'customers'; }

    public function permission(): ?string { return 'read-sales-customers'; }

    public function required(): array { return ['customer_id']; }

    public function properties(): array
    {
        return ['customer_id' => ['type' => 'integer', 'description' => 'Id from search_customers.']];
    }

    public function rules(): array
    {
        return ['customer_id' => 'required|integer'];
    }

    public function handle(array $arguments): ToolResult
    {
        $customer = Contact::customer()->find($arguments['customer_id']);

        if (! $customer) {
            throw ToolRejected::notFound('customer', $arguments['customer_id']);
        }

        $invoices = Document::invoice()->where('contact_id', $customer->id)->with('transactions')->orderByDesc('issued_at')->get();

        $open = [];

        foreach ($invoices->whereNotIn('status', ['paid', 'cancelled', 'draft']) as $invoice) {
            $open[$invoice->currency_code] = ($open[$invoice->currency_code] ?? 0) + max(0, $invoice->amount - $invoice->paid);
        }

        $data = SearchCustomers::summary($customer) + [
            'tax_number' => $customer->tax_number,
            'website' => $customer->website,
            'address' => $customer->address,
            'state' => $customer->state,
            'zip_code' => $customer->zip_code,
            'country' => $customer->country,
            'reference' => $customer->reference,
            'open_balance' => collect($open)->map(fn ($amount, $currency) => $this->money($amount, $currency))->values()->all(),
            'invoice_count' => $invoices->count(),
            'latest_invoices' => $invoices->take(5)->map(fn (Document $d) => ListInvoices::row($d, $this))->values()->all(),
        ];

        return new ToolResult($data, 'Read customer #' . $customer->id, $customer);
    }
}
