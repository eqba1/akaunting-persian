<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\Document\Document;
use App\Utilities\Date;

class ListInvoices extends Tool
{
    public const STATUSES = ['draft', 'sent', 'viewed', 'partial', 'paid', 'cancelled', 'overdue', 'open'];

    public function name(): string { return 'list_invoices'; }

    public function title(): string { return 'List invoices'; }

    public function description(): string
    {
        return 'Lists sales invoices, newest first, with totals, amount paid and balance. Filter by status ("open" = sent, viewed or partially paid; "overdue" = open and past the due date), customer, invoice/order number or issue date range.';
    }

    public function group(): string { return 'invoices'; }

    public function permission(): ?string { return 'read-sales-invoices'; }

    public function properties(): array
    {
        return [
            'status' => ['type' => 'string', 'enum' => static::STATUSES],
            'customer_id' => ['type' => 'integer'],
            'search' => ['type' => 'string', 'description' => 'Part of the invoice number, order number or customer name.'],
            'issued_from' => ['type' => 'string', 'description' => 'YYYY-MM-DD (Gregorian or Jalali).'],
            'issued_to' => ['type' => 'string', 'description' => 'YYYY-MM-DD (Gregorian or Jalali).'],
        ] + $this->paginationProperties();
    }

    public function rules(): array
    {
        return [
            'status' => 'nullable|in:' . implode(',', static::STATUSES),
            'customer_id' => 'nullable|integer',
            'search' => 'nullable|string|max:191',
            'issued_from' => 'nullable|string|max:10',
            'issued_to' => 'nullable|string|max:10',
        ] + $this->paginationRules();
    }

    public function handle(array $arguments): ToolResult
    {
        $query = Document::invoice()->with('transactions')->orderByDesc('issued_at')->orderByDesc('id');

        $open = ['sent', 'viewed', 'partial'];

        match ($arguments['status'] ?? null) {
            null => null,
            'open' => $query->whereIn('status', $open),
            'overdue' => $query->whereIn('status', $open)->where('due_at', '<', Date::now()->toDateTimeString()),
            default => $query->where('status', $arguments['status']),
        };

        if (! empty($arguments['customer_id'])) {
            $query->where('contact_id', $arguments['customer_id']);
        }

        if ($text = trim((string) ($arguments['search'] ?? ''))) {
            $query->where(fn ($q) => $q->where('document_number', 'like', '%' . $text . '%')
                ->orWhere('order_number', 'like', '%' . $text . '%')
                ->orWhere('contact_name', 'like', '%' . $text . '%'));
        }

        if ($from = $this->date($arguments['issued_from'] ?? null, 'issued_from')) {
            $query->where('issued_at', '>=', $from . ' 00:00:00');
        }

        if ($to = $this->date($arguments['issued_to'] ?? null, 'issued_to')) {
            $query->where('issued_at', '<=', $to . ' 23:59:59');
        }

        $invoices = $query->paginate($this->limit($arguments), ['*'], 'page', $this->page($arguments));

        $rows = $invoices->getCollection()->map(fn (Document $d) => static::row($d, $this))->values()->all();

        return new ToolResult($this->paginated($invoices, $rows), 'Listed ' . $invoices->total() . ' invoice(s)');
    }

    public static function row(Document $invoice, Tool $tool): array
    {
        $paid = (float) $invoice->paid;

        return [
            'id' => $invoice->id,
            'number' => $invoice->document_number,
            'order_number' => $invoice->order_number,
            'status' => $invoice->status,
            'customer' => ['id' => $invoice->contact_id, 'name' => $invoice->contact_name],
            'issued_at' => $tool->dateOut($invoice->issued_at),
            'due_at' => $tool->dateOut($invoice->due_at),
            'overdue' => in_array($invoice->status, ['sent', 'viewed', 'partial']) && $invoice->due_at && $invoice->due_at->isPast(),
            'total' => $tool->money($invoice->amount, $invoice->currency_code),
            'paid' => $tool->money($paid, $invoice->currency_code),
            'balance' => $tool->money(max(0, $invoice->amount - $paid), $invoice->currency_code),
        ];
    }
}
