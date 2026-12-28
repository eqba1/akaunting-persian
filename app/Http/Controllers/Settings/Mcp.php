<?php

namespace App\Http\Controllers\Settings;

use App\Abstracts\Http\SettingController;
use App\Mcp\Settings as McpSettings;
use App\Mcp\ToolRegistry;
use App\Models\Auth\ApiKey;
use App\Models\Common\McpRequest;

class Mcp extends SettingController
{
    public function edit(ToolRegistry $registry)
    {
        $groups = collect(ToolRegistry::GROUPS)->mapWithKeys(fn ($group) => [$group => [
            'enabled' => McpSettings::groupEnabled($group),
            'tools' => $registry->all()->filter(fn ($tool) => $tool->group() === $group)->keys()->values()->all(),
        ]])->all();

        $since = now()->subDay();

        $stats = McpRequest::where('created_at', '>=', $since)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $last_request = McpRequest::orderByDesc('id')->first();

        $keys_with_access = ApiKey::whereIn('mcp_scope', [ApiKey::MCP_READ, ApiKey::MCP_WRITE])->enabled()->count();

        $endpoint = McpSettings::endpoint();

        return view('settings.mcp.edit', compact('groups', 'stats', 'last_request', 'keys_with_access', 'endpoint'));
    }
}
