<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels;

class ListPostalLabels extends Tool
{
    public function name(): string { return 'list_postal_labels'; }

    public function title(): string { return 'List postal labels'; }

    public function description(): string
    {
        return 'Lists saved postal labels, newest first, with receiver details and a PDF link for each. Filter by receiver name, city, postal code or reference.';
    }

    public function group(): string { return 'postal_labels'; }

    public function permission(): ?string { return 'read-sales-postal-labels'; }

    public function available(): bool { return PostalLabels::enabled(); }

    public function properties(): array
    {
        return ['search' => ['type' => 'string']] + $this->paginationProperties();
    }

    public function rules(): array
    {
        return ['search' => 'nullable|string|max:191'] + $this->paginationRules();
    }

    public function handle(array $arguments): ToolResult
    {
        $query = PostalLabel::orderByDesc('id');

        if ($text = trim((string) ($arguments['search'] ?? ''))) {
            $query->where(function ($q) use ($text) {
                foreach (['receiver_name', 'receiver_city', 'receiver_zip_code', 'reference'] as $column) {
                    $q->orWhere($column, 'like', '%' . $text . '%');
                }
            });
        }

        $labels = $query->paginate($this->limit($arguments), ['*'], 'page', $this->page($arguments));

        $rows = $labels->getCollection()->map(fn (PostalLabel $label) => static::row($label, $this))->values()->all();

        return new ToolResult($this->paginated($labels, $rows), 'Listed ' . $labels->total() . ' postal label(s)');
    }

    public static function row(PostalLabel $label, Tool $tool): array
    {
        return [
            'id' => $label->id,
            'template' => $label->template ?: PostalLabels::defaultTemplate(),
            'reference' => $label->reference,
            'customer_id' => $label->contact_id,
            'invoice_id' => $label->document_id,
            'receiver' => [
                'name' => $label->receiver_name,
                'phone' => $label->receiver_phone,
                'address' => $label->receiver_full_address,
                'zip_code' => $label->receiver_zip_code,
            ],
            'created_at' => $tool->dateOut($label->created_at),
        ];
    }
}
