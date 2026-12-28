<?php

namespace App\Mcp;

/**
 * Per-company MCP settings (Settings > MCP), stored under the "mcp." prefix.
 */
class Settings
{
    /** Whether the company accepts MCP requests at all. Off until turned on. */
    public static function enabled(): bool
    {
        return (bool) setting('mcp.enabled', false);
    }

    /** Whether a tool group is allowed; every group is on until switched off. */
    public static function groupEnabled(string $group): bool
    {
        if ($group === ToolRegistry::ALWAYS_ON) {
            return true;
        }

        $value = setting('mcp.group_' . $group);

        return $value === null || $value === '' || (bool) $value;
    }

    public static function endpoint(): string
    {
        return rtrim((string) config('app.url'), '/') . '/mcp';
    }
}
