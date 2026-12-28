<?php

namespace App\Mcp\Tools;

use App\Http\Requests\Document\Document as DocumentRequest;
use App\Interfaces\Utility\DocumentNumber;
use App\Jobs\Document\CreateDocument;
use App\Mcp\Tool;
use App\Mcp\ToolRejected;
use App\Mcp\ToolResult;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use App\Utilities\Date;

class CreateInvoice extends Tool
{
    public function name(): string { return 'create_invoice'; }

    public function title(): string { return 'Create invoice'; }

    public function description(): string
    {
        return 'Creates a draft sales invoice for an existing customer (find or create it first). Each line uses an item_id from search_items, or a name and price for a one-off line; quantity defaults to 1 and tax_ids come from list_reference_data. Totals and taxes are calculated by Akaunting. The number, dates and currency default to the company settings. Returns the invoice with a PDF link.';
    }

    public function group(): string { return 'invoices'; }

    public function scope(): string { return static::WRITE; }

    public function permission(): ?string { return 'create-sales-invoices'; }

    public function required(): array { return ['customer_id', 'lines']; }

    public function properties(): array
    {
        return [
            'customer_id' => ['type' => 'integer'],
            'lines' => [
                'type' => 'array',
                'minItems' => 1,
                'maxItems' => 100,
                'items' => [
                    'type' => 'object',
                    'properties' => [
                        'item_id' => ['type' => 'integer', 'description' => 'Product/service id; its name, price and taxes are used unless given here.'],
                        'name' => ['type' => 'string', 'description' => 'Required without item_id.'],
                        'description' => ['type' => 'string'],
                        'quantity' => ['type' => 'number', 'exclusiveMinimum' => 0, 'default' => 1],
                        'price' => ['type' => 'number', 'minimum' => 0, 'description' => 'Unit price in the invoice currency. Required without item_id.'],
                        'tax_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            'issued_at' => ['type' => 'string', 'description' => 'Invoice date, YYYY-MM-DD (Gregorian or Jalali). Defaults to today.'],
            'due_at' => ['type' => 'string', 'description' => 'Due date, YYYY-MM-DD. Defaults to the invoice date plus the company payment terms.'],
            'currency_code' => ['type' => 'string', 'description' => 'Defaults to the customer currency, then the company currency.'],
            'category_id' => ['type' => 'integer', 'description' => 'Income category; defaults to the company default.'],
            'order_number' => ['type' => 'string', 'description' => 'Order or reference number, e.g. from an online shop.'],
            'notes' => ['type' => 'string'],
        ];
    }

    public function rules(): array
    {
        return [
            'customer_id' => 'required|integer',
            'lines' => 'required|array|min:1|max:100',
            'lines.*.item_id' => 'nullable|integer',
            'lines.*.name' => 'nullable|string|max:180',
            'lines.*.description' => 'nullable|string',
            'lines.*.quantity' => 'nullable|numeric|gt:0',
            'lines.*.price' => 'nullable|numeric|min:0',
            'lines.*.tax_ids' => 'nullable|array',
            'lines.*.tax_ids.*' => 'integer',
            'issued_at' => 'nullable|string|max:10',
            'due_at' => 'nullable|string|max:10',
            'currency_code' => 'nullable|string|max:3',
            'category_id' => 'nullable|integer',
            'order_number' => 'nullable|string|max:191',
            'notes' => 'nullable|string',
        ];
    }

    public function handle(array $arguments): ToolResult
    {
        $customer = Contact::customer()->find($arguments['customer_id']);

        if (! $customer) {
            throw ToolRejected::notFound('customer', $arguments['customer_id']);
        }

        $issued = $this->date($arguments['issued_at'] ?? null, 'issued_at') ?? Date::today()->format('Y-m-d');
        $due = $this->date($arguments['due_at'] ?? null, 'due_at')
            ?? Date::parse($issued)->addDays((int) setting('invoice.payment_terms', 0))->format('Y-m-d');

        $currency = strtoupper($arguments['currency_code'] ?? ($customer->currency_code ?: default_currency()));
        $rate = currency($currency)?->getRate() ?: 1;

        $request = $this->formRequest(DocumentRequest::class, [
            'type' => Document::INVOICE_TYPE,
            'document_number' => app(DocumentNumber::class)->getNextNumber(Document::INVOICE_TYPE, $customer),
            'status' => 'draft',
            'issued_at' => $issued . ' 00:00:00',
            'due_at' => $due . ' 00:00:00',
            'amount' => 0,
            'currency_code' => $currency,
            'currency_rate' => $rate,
            'category_id' => $arguments['category_id'] ?? setting('default.income_category'),
            'contact_id' => $customer->id,
            'contact_name' => $customer->name,
            'contact_email' => $customer->email,
            'contact_tax_number' => $customer->tax_number,
            'contact_phone' => $customer->phone,
            'contact_address' => $customer->address,
            'contact_city' => $customer->city,
            'contact_state' => $customer->state,
            'contact_zip_code' => $customer->zip_code,
            'contact_country' => $customer->country,
            'order_number' => $arguments['order_number'] ?? null,
            'notes' => $arguments['notes'] ?? setting('invoice.notes'),
            'footer' => setting('invoice.footer'),
            'items' => $this->lines($arguments['lines']),
            'created_from' => 'core::mcp',
        ]);

        $invoice = $this->dispatch(new CreateDocument($request));

        $details = app(GetInvoice::class)->handle(['invoice_id' => $invoice->id]);

        return new ToolResult($details->data, 'Created invoice ' . $invoice->document_number . ' for ' . $customer->name . ' (' . money($invoice->amount, $invoice->currency_code)->format() . ')', $invoice);
    }

    /** Invoice lines in the shape the document form sends, filled from the saved item when item_id is given. */
    protected function lines(array $lines): array
    {
        $items = [];

        foreach (array_values($lines) as $index => $line) {
            $item = null;

            if (! empty($line['item_id'])) {
                $item = Item::with('taxes')->find($line['item_id']);

                if (! $item) {
                    throw ToolRejected::notFound('item (line ' . ($index + 1) . ')', $line['item_id']);
                }
            }

            $name = $line['name'] ?? $item?->name;
            $price = $line['price'] ?? $item?->sale_price;

            if ($name === null || $name === '' || $price === null) {
                throw ToolRejected::validation(['lines.' . $index => ['Give an item_id, or both a name and a price.']]);
            }

            $items[] = [
                'item_id' => $item?->id,
                'name' => $name,
                'description' => $line['description'] ?? $item?->description,
                'quantity' => (float) ($line['quantity'] ?? 1),
                'price' => (float) $price,
                'tax_ids' => $line['tax_ids'] ?? ($item ? $item->taxes->pluck('tax_id')->all() : []),
            ];
        }

        return $items;
    }
}
