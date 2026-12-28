<?php

namespace App\Mcp\Tools;

use App\Http\Requests\Sale\PostalLabel as PostalLabelRequest;
use App\Jobs\Sale\CreatePostalLabels as CreatePostalLabelsJob;
use App\Mcp\Tool;
use App\Mcp\ToolRejected;
use App\Mcp\ToolResult;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels;

class CreatePostalLabels extends Tool
{
    public function name(): string { return 'create_postal_labels'; }

    public function title(): string { return 'Create postal labels'; }

    public function description(): string
    {
        return 'Creates shipping labels: one per customer in customer_ids, one per invoice in invoice_ids (using the address on the invoice), and one for a receiver typed in. The sender is the company. Returns the labels and one PDF link with all of them, printed with the chosen or the default template.';
    }

    public function group(): string { return 'postal_labels'; }

    public function scope(): string { return static::WRITE; }

    public function permission(): ?string { return 'create-sales-postal-labels'; }

    public function available(): bool { return PostalLabels::enabled(); }

    public function properties(): array
    {
        return [
            'customer_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 200],
            'invoice_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'maxItems' => 200],
            'receiver' => [
                'type' => 'object',
                'description' => 'A receiver that is not saved as a customer.',
                'properties' => [
                    'name' => ['type' => 'string'],
                    'phone' => ['type' => 'string'],
                    'address' => ['type' => 'string'],
                    'city' => ['type' => 'string'],
                    'state' => ['type' => 'string'],
                    'zip_code' => ['type' => 'string'],
                ],
                'required' => ['name'],
                'additionalProperties' => false,
            ],
            'template' => ['type' => 'string', 'enum' => array_keys(PostalLabels::TEMPLATES), 'description' => 'Defaults to the company default template.'],
            'reference' => ['type' => 'string', 'description' => 'Order number printed on the label.'],
        ];
    }

    public function rules(): array
    {
        return [
            'customer_ids' => 'nullable|array|max:200',
            'customer_ids.*' => 'integer',
            'invoice_ids' => 'nullable|array|max:200',
            'invoice_ids.*' => 'integer',
            'receiver' => 'nullable|array',
            'receiver.name' => 'required_with:receiver|string|max:191',
            'receiver.phone' => 'nullable|string|max:191',
            'receiver.address' => 'nullable|string',
            'receiver.city' => 'nullable|string|max:191',
            'receiver.state' => 'nullable|string|max:191',
            'receiver.zip_code' => 'nullable|string|max:191',
            'template' => 'nullable|in:' . implode(',', array_keys(PostalLabels::TEMPLATES)),
            'reference' => 'nullable|string|max:191',
        ];
    }

    public function handle(array $arguments): ToolResult
    {
        if (empty($arguments['customer_ids']) && empty($arguments['invoice_ids']) && empty($arguments['receiver'])) {
            throw ToolRejected::validation(['customer_ids' => ['Give customer_ids, invoice_ids or a receiver.']]);
        }

        $payload = [
            'contact_ids' => $arguments['customer_ids'] ?? [],
            'document_ids' => $arguments['invoice_ids'] ?? [],
            'template' => $arguments['template'] ?? null,
            'reference' => $arguments['reference'] ?? null,
            'created_from' => 'core::mcp',
        ];

        foreach ($arguments['receiver'] ?? [] as $field => $value) {
            $payload['receiver_' . $field] = $value;
        }

        $labels = $this->dispatch(new CreatePostalLabelsJob($this->formRequest(PostalLabelRequest::class, $payload)));

        if ($labels->isEmpty()) {
            throw ToolRejected::notFound('customer or invoice', null);
        }

        $data = [
            'labels' => $labels->map(fn (PostalLabel $label) => ListPostalLabels::row($label, $this))->values()->all(),
            'pdf_url' => $this->signedUrl('signed.postal-labels.pdf', array_filter(['ids' => $labels->pluck('id')->implode(','), 'template' => $arguments['template'] ?? null])),
            'link_expires_in_minutes' => (int) config('mcp.link_ttl', 60),
        ];

        return new ToolResult($data, 'Created ' . $labels->count() . ' postal label(s)', $labels->count() === 1 ? $labels->first() : null);
    }
}
