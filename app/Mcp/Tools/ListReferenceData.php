<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\Banking\Account;
use App\Models\Setting\Category;
use App\Models\Setting\Currency;
use App\Models\Setting\Tax;
use App\Utilities\Modules;

class ListReferenceData extends Tool
{
    public const TYPES = ['currencies', 'taxes', 'accounts', 'income_categories', 'payment_methods'];

    public function name(): string { return 'list_reference_data'; }

    public function title(): string { return 'Currencies, taxes, accounts, categories and payment methods'; }

    public function description(): string
    {
        return 'Lists the enabled currencies, tax rates, bank/cash accounts, income categories and payment methods, with the ids and codes other tools expect (tax_ids, account_id, category_id, payment_method, currency_code).';
    }

    public function group(): string { return 'reference'; }

    public function properties(): array
    {
        return [
            'types' => [
                'type' => 'array',
                'items' => ['type' => 'string', 'enum' => static::TYPES],
                'description' => 'Which lists to return; all of them when omitted.',
            ],
        ];
    }

    public function rules(): array
    {
        return [
            'types' => 'nullable|array',
            'types.*' => 'string|in:' . implode(',', static::TYPES),
        ];
    }

    public function handle(array $arguments): ToolResult
    {
        $types = $arguments['types'] ?? static::TYPES;
        $data = [];

        if (in_array('currencies', $types)) {
            $data['currencies'] = Currency::enabled()->orderBy('name')->get()->map(fn ($c) => [
                'code' => $c->code, 'name' => $c->name, 'rate' => (float) $c->rate, 'default' => $c->code === default_currency(),
            ])->values()->all();
        }

        if (in_array('taxes', $types)) {
            $data['taxes'] = Tax::enabled()->orderBy('name')->get()->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'rate' => (float) $t->rate, 'type' => $t->type,
            ])->values()->all();
        }

        if (in_array('accounts', $types)) {
            $data['accounts'] = Account::enabled()->orderBy('name')->get()->map(fn ($a) => [
                'id' => $a->id, 'name' => $a->name, 'currency' => $a->currency_code, 'default' => (int) setting('default.account') === $a->id,
            ])->values()->all();
        }

        if (in_array('income_categories', $types)) {
            $data['income_categories'] = Category::income()->enabled()->orderBy('name')->get()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'default' => (int) setting('default.income_category') === $c->id,
            ])->values()->all();
        }

        if (in_array('payment_methods', $types)) {
            $data['payment_methods'] = collect(Modules::getPaymentMethods())->map(fn ($name, $code) => [
                'code' => $code, 'name' => $name, 'default' => setting('default.payment_method') === $code,
            ])->values()->all();
        }

        return new ToolResult($data, 'Read reference data: ' . implode(', ', array_keys($data)));
    }
}
