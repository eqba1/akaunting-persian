<?php

namespace App\Http\Controllers\Settings;

use App\Abstracts\Http\Controller;
use App\Models\Common\McpRequest;

/**
 * Settings > MCP > Request log: every JSON-RPC message received on /mcp, accepted or refused.
 */
class McpRequests extends Controller
{
    public function index()
    {
        $requests = McpRequest::with('api_key', 'user')->collect(['created_at' => 'desc']);

        $counts = McpRequest::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return $this->response('settings.mcp.requests.index', compact('requests', 'counts'));
    }

    public function show(McpRequest $mcp_request)
    {
        $mcp_request->load('api_key', 'user');

        return view('settings.mcp.requests.show', ['item' => $mcp_request]);
    }
}
