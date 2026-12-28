<?php

namespace App\Mcp\Tools;

use App\Events\Document\DocumentMarkedSent;
use App\Mcp\Tool;
use App\Mcp\ToolRejected;
use App\Mcp\ToolResult;

class MarkInvoiceSent extends Tool
{
    public function name(): string { return 'mark_invoice_sent'; }

    public function title(): string { return 'Mark invoice as sent'; }

    public function description(): string
    {
        return 'Marks a draft invoice as sent, which makes it an open receivable. It does not email the customer. Only draft invoices can be marked.';
    }

    public function group(): string { return 'invoices'; }

    public function scope(): string { return static::WRITE; }

    public function idempotent(): bool { return true; }

    public function permission(): ?string { return 'update-sales-invoices'; }

    public function required(): array { return ['invoice_id']; }

    public function properties(): array
    {
        return ['invoice_id' => ['type' => 'integer']];
    }

    public function rules(): array
    {
        return ['invoice_id' => 'required|integer'];
    }

    public function handle(array $arguments): ToolResult
    {
        $invoice = GetInvoice::find($arguments);

        if ($invoice->status !== 'draft') {
            throw new ToolRejected('invalid_state', 'Invoice ' . $invoice->document_number . ' is "' . $invoice->status . '"; only draft invoices can be marked as sent.');
        }

        event(new DocumentMarkedSent($invoice));

        $invoice->refresh();

        return new ToolResult(ListInvoices::row($invoice, $this), 'Marked invoice ' . $invoice->document_number . ' as sent', $invoice);
    }
}
