<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\Common\Item;

class SearchItems extends Tool
{
    public function name(): string { return 'search_items'; }

    public function title(): string { return 'Search products and services'; }

    public function description(): string
    {
        return 'Finds products and services by name or description (partial match), with sale price and tax ids. Use item_id on invoice lines so the saved price, description and taxes are used.';
    }

    public function group(): string { return 'items'; }

    public function permission(): ?string { return 'read-common-items'; }

    public function properties(): array
    {
        return [
            'query' => ['type' => 'string', 'description' => 'Text to look for; omit to list items alphabetically.'],
            'type' => ['type' => 'string', 'enum' => ['product', 'service']],
        ] + $this->paginationProperties();
    }

    public function rules(): array
    {
        return ['query' => 'nullable|string|max:191', 'type' => 'nullable|in:product,service'] + $this->paginationRules();
    }

    public function handle(array $arguments): ToolResult
    {
        $query = Item::enabled()->with('taxes')->orderBy('name');

        if (! empty($arguments['type'])) {
            $query->where('type', $arguments['type']);
        }

        if ($text = trim((string) ($arguments['query'] ?? ''))) {
            $query->where(fn ($q) => $q->where('name', 'like', '%' . $text . '%')->orWhere('description', 'like', '%' . $text . '%'));
        }

        $items = $query->paginate($this->limit($arguments), ['*'], 'page', $this->page($arguments));

        $rows = $items->getCollection()->map(fn (Item $item) => static::summary($item, $this))->values()->all();

        return new ToolResult($this->paginated($items, $rows), 'Found ' . $items->total() . ' item(s)');
    }

    public static function summary(Item $item, Tool $tool): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'type' => $item->type,
            'description' => $item->description,
            'sale_price' => $item->sale_price !== null ? $tool->money($item->sale_price, default_currency()) : null,
            'tax_ids' => $item->taxes->pluck('tax_id')->map(fn ($id) => (int) $id)->values()->all(),
        ];
    }
}
