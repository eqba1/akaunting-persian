<?php

namespace App\Mcp;

use App\Models\Auth\ApiKey;
use Illuminate\Support\Collection;

/**
 * Every tool the server knows, and the subset one API key may use.
 */
class ToolRegistry
{
    /** Group that cannot be switched off (company information). */
    public const ALWAYS_ON = 'company';

    /** Groups shown in Settings > MCP, in display order. */
    public const GROUPS = ['customers', 'items', 'invoices', 'payments', 'postal_labels', 'reports', 'reference'];

    public const TOOLS = [
        Tools\GetCompany::class,
        Tools\ListReferenceData::class,
        Tools\SearchCustomers::class,
        Tools\GetCustomer::class,
        Tools\CreateCustomer::class,
        Tools\SearchItems::class,
        Tools\CreateItem::class,
        Tools\ListInvoices::class,
        Tools\GetInvoice::class,
        Tools\CreateInvoice::class,
        Tools\MarkInvoiceSent::class,
        Tools\RecordInvoicePayment::class,
        Tools\ListPostalLabels::class,
        Tools\CreatePostalLabels::class,
        Tools\GetFinancialSummary::class,
    ];

    /** @return Collection<string, Tool> keyed by tool name */
    public function all(): Collection
    {
        return collect(static::TOOLS)
            ->map(fn (string $class) => app($class))
            ->keyBy(fn (Tool $tool) => $tool->name());
    }

    public function find(string $name): ?Tool
    {
        return $this->all()->get($name);
    }

    /**
     * Tools the key may call right now: the feature is on, the group is allowed, the key's access level
     * covers it and the key's user has the permission.
     *
     * @return Collection<string, Tool>
     */
    public function for(ApiKey $key): Collection
    {
        return $this->all()->filter(fn (Tool $tool) => $this->refusal($tool, $key) === null);
    }

    /**
     * Why the key may not call the tool, or null when it may.
     */
    public function refusal(Tool $tool, ApiKey $key): ?ToolRejected
    {
        if (! $tool->available() || ! Settings::groupEnabled($tool->group())) {
            return new ToolRejected('tool_disabled', 'The "' . $tool->name() . '" tool is turned off for this company in Settings > MCP.');
        }

        if ($tool->isWrite() && ! $key->allowsMcpWrites()) {
            return ToolRejected::forbidden('This API key has read-only MCP access, so it cannot call "' . $tool->name() . '". Ask an administrator for a key with write access.');
        }

        if (($permission = $tool->permission()) && ! user()?->can($permission)) {
            return ToolRejected::forbidden('The user of this API key does not have the "' . $permission . '" permission needed for "' . $tool->name() . '".');
        }

        return null;
    }
}
