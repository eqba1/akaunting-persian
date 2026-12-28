<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\Common\Contact;

class SearchCustomers extends Tool
{
    public function name(): string { return 'search_customers'; }

    public function title(): string { return 'Search customers'; }

    public function description(): string
    {
        return 'Finds customers by name, email, phone or tax number (partial match). Use it to get the customer_id for invoices and postal labels. Returns enabled customers unless include_disabled is true.';
    }

    public function group(): string { return 'customers'; }

    public function permission(): ?string { return 'read-sales-customers'; }

    public function properties(): array
    {
        return [
            'query' => ['type' => 'string', 'description' => 'Text to look for; omit to list customers alphabetically.'],
            'include_disabled' => ['type' => 'boolean', 'default' => false],
        ] + $this->paginationProperties();
    }

    public function rules(): array
    {
        return ['query' => 'nullable|string|max:191', 'include_disabled' => 'nullable|boolean'] + $this->paginationRules();
    }

    public function handle(array $arguments): ToolResult
    {
        $query = Contact::customer()->orderBy('name');

        if (empty($arguments['include_disabled'])) {
            $query->enabled();
        }

        if ($text = trim((string) ($arguments['query'] ?? ''))) {
            $query->where(function ($q) use ($text) {
                foreach (['name', 'email', 'phone', 'tax_number'] as $column) {
                    $q->orWhere($column, 'like', '%' . $text . '%');
                }
            });
        }

        $customers = $query->paginate($this->limit($arguments), ['*'], 'page', $this->page($arguments));

        $rows = $customers->getCollection()->map(fn (Contact $c) => static::summary($c))->values()->all();

        return new ToolResult($this->paginated($customers, $rows), 'Found ' . $customers->total() . ' customer(s)');
    }

    public static function summary(Contact $contact): array
    {
        return [
            'id' => $contact->id,
            'name' => $contact->name,
            'email' => $contact->email,
            'phone' => $contact->phone,
            'city' => $contact->city,
            'currency' => $contact->currency_code,
            'enabled' => (bool) $contact->enabled,
        ];
    }
}
