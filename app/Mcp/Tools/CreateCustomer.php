<?php

namespace App\Mcp\Tools;

use App\Http\Requests\Common\Contact as ContactRequest;
use App\Jobs\Common\CreateContact;
use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\Common\Contact;

class CreateCustomer extends Tool
{
    public function name(): string { return 'create_customer'; }

    public function title(): string { return 'Create customer'; }

    public function description(): string
    {
        return 'Creates a customer. Search first with search_customers to avoid duplicates. The address, city, state and zip_code are used on invoices and postal labels.';
    }

    public function group(): string { return 'customers'; }

    public function scope(): string { return static::WRITE; }

    public function permission(): ?string { return 'create-sales-customers'; }

    public function required(): array { return ['name']; }

    public function properties(): array
    {
        return [
            'name' => ['type' => 'string', 'description' => 'Full name or company name.'],
            'email' => ['type' => 'string', 'format' => 'email'],
            'phone' => ['type' => 'string'],
            'tax_number' => ['type' => 'string'],
            'address' => ['type' => 'string', 'description' => 'Street address.'],
            'city' => ['type' => 'string'],
            'state' => ['type' => 'string', 'description' => 'Province/state.'],
            'zip_code' => ['type' => 'string', 'description' => 'Postal code.'],
            'country' => ['type' => 'string', 'description' => 'ISO 3166-1 alpha-2 code, e.g. IR.'],
            'currency_code' => ['type' => 'string', 'description' => 'Defaults to the company currency.'],
            'website' => ['type' => 'string'],
            'reference' => ['type' => 'string'],
        ];
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:191',
            'email' => 'nullable|email|max:191',
            'phone' => 'nullable|string|max:191',
            'tax_number' => 'nullable|string|max:191',
            'address' => 'nullable|string',
            'city' => 'nullable|string|max:191',
            'state' => 'nullable|string|max:191',
            'zip_code' => 'nullable|string|max:191',
            'country' => 'nullable|string|size:2',
            'currency_code' => 'nullable|string|max:3',
            'website' => 'nullable|string|max:191',
            'reference' => 'nullable|string|max:191',
        ];
    }

    public function handle(array $arguments): ToolResult
    {
        $request = $this->formRequest(ContactRequest::class, array_merge($arguments, [
            'type' => Contact::CUSTOMER_TYPE,
            'currency_code' => $arguments['currency_code'] ?? default_currency(),
            'country' => isset($arguments['country']) ? strtoupper($arguments['country']) : null,
            'enabled' => 1,
            'created_from' => 'core::mcp',
        ]));

        $customer = $this->dispatch(new CreateContact($request));

        return new ToolResult(SearchCustomers::summary($customer), 'Created customer #' . $customer->id . ' ' . $customer->name, $customer);
    }
}
