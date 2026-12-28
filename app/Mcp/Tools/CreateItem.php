<?php

namespace App\Mcp\Tools;

use App\Http\Requests\Common\Item as ItemRequest;
use App\Jobs\Common\CreateItem as CreateItemJob;
use App\Mcp\Tool;
use App\Mcp\ToolResult;

class CreateItem extends Tool
{
    public function name(): string { return 'create_item'; }

    public function title(): string { return 'Create product or service'; }

    public function description(): string
    {
        return 'Creates a product or service with a sale price (in the company currency) and optional tax ids from list_reference_data. Search with search_items first to avoid duplicates.';
    }

    public function group(): string { return 'items'; }

    public function scope(): string { return static::WRITE; }

    public function permission(): ?string { return 'create-common-items'; }

    public function required(): array { return ['name', 'sale_price']; }

    public function properties(): array
    {
        return [
            'name' => ['type' => 'string'],
            'type' => ['type' => 'string', 'enum' => ['product', 'service'], 'default' => 'product'],
            'sale_price' => ['type' => 'number', 'minimum' => 0],
            'purchase_price' => ['type' => 'number', 'minimum' => 0],
            'description' => ['type' => 'string'],
            'tax_ids' => ['type' => 'array', 'items' => ['type' => 'integer']],
        ];
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:191',
            'type' => 'nullable|in:product,service',
            'sale_price' => 'required|numeric|min:0',
            'purchase_price' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
            'tax_ids' => 'nullable|array',
            'tax_ids.*' => 'integer',
        ];
    }

    public function handle(array $arguments): ToolResult
    {
        $request = $this->formRequest(ItemRequest::class, [
            'type' => $arguments['type'] ?? 'product',
            'name' => $arguments['name'],
            'description' => $arguments['description'] ?? null,
            'sale_price' => (string) $arguments['sale_price'],
            'purchase_price' => isset($arguments['purchase_price']) ? (string) $arguments['purchase_price'] : null,
            'sale_information' => 'true',
            'tax_ids' => $arguments['tax_ids'] ?? [],
            'enabled' => 1,
            'created_from' => 'core::mcp',
        ]);

        $item = $this->dispatch(new CreateItemJob($request));

        return new ToolResult(SearchItems::summary($item->load('taxes'), $this), 'Created item #' . $item->id . ' ' . $item->name, $item);
    }
}
