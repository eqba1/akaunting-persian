<?php

namespace App\Http\Controllers\Mcp;

use App\Mcp\Outcome;
use App\Mcp\RequestLog;
use App\Mcp\Server as McpServer;
use App\Mcp\Settings;
use App\Models\Auth\ApiKey;
use App\Models\Common\McpRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Streamable HTTP transport of the MCP server (POST /mcp).
 *
 * Authentication, rate limiting and company selection happen in the "mcp" middleware group. Here the
 * company and key are checked for MCP access, sessions are kept, each JSON-RPC message is answered by
 * App\Mcp\Server and logged. Responses are plain JSON; no server-initiated stream is offered.
 */
class Server extends Controller
{
    public function __construct(protected McpServer $server)
    {
    }

    public function handle(Request $request): Response|JsonResponse
    {
        $started = microtime(true);
        $key = $request->attributes->get('api_key');

        $body = json_decode((string) $request->getContent(), true);

        if (! is_array($body) || $body === []) {
            return $this->refuse($request, 400, null, McpServer::PARSE_ERROR, 'Parse error: the body must be a JSON-RPC message.', 'invalid_request', $started);
        }

        $messages = array_is_list($body) ? $body : [$body];
        $first = is_array($messages[0] ?? null) ? $messages[0] : [];

        if (! Settings::enabled()) {
            return $this->refuse($request, 403, $first, McpServer::INVALID_REQUEST, 'MCP is turned off for this company. An administrator can turn it on in Settings > MCP.', 'disabled', $started);
        }

        if (! $key instanceof ApiKey || ! $key->allowsMcp()) {
            return $this->refuse($request, 403, $first, McpServer::INVALID_REQUEST, 'This API key is not allowed to use MCP. Give it read or write MCP access in Settings > API Keys.', 'key_not_allowed', $started);
        }

        $version = $request->header('MCP-Protocol-Version');

        if ($version !== null && ! in_array($version, config('mcp.protocol_versions'), true)) {
            return $this->refuse($request, 400, $first, McpServer::INVALID_REQUEST, 'Unsupported MCP-Protocol-Version: ' . $version, 'invalid_request', $started);
        }

        $initializing = collect($messages)->contains(fn ($m) => is_array($m) && ($m['method'] ?? null) === 'initialize');

        if (! $initializing && ($session_id = $request->header('Mcp-Session-Id'))) {
            $session = Cache::get($this->sessionKey($session_id));

            // Unknown, expired or someone else's session: the client must initialize again.
            if (! is_array($session) || $session['api_key_id'] !== $key->id) {
                return $this->refuse($request, 404, $first, McpServer::INVALID_REQUEST, 'Session not found or expired; initialize a new session.', 'session_expired', $started);
            }

            Cache::put($this->sessionKey($session_id), $session, now()->addMinutes((int) config('mcp.session_ttl', 720)));

            $request->attributes->set('mcp_session_id', $session_id);
            $request->attributes->set('mcp_session', $session);
        }

        $responses = [];
        $new_session = null;

        foreach ($messages as $message) {
            $message_started = microtime(true);

            if (! is_array($message)) {
                $outcome = Outcome::error(null, McpServer::INVALID_REQUEST, 'Invalid JSON-RPC message.', 'invalid_request');
                $method = null;
            } else {
                $method = is_string($message['method'] ?? null) ? $message['method'] : null;

                if ($method === 'initialize') {
                    $new_session = $this->startSession($request, $key, $message['params'] ?? []);
                }

                $outcome = $this->server->handle($message, $key);
            }

            RequestLog::write($request, RequestLog::fromOutcome($outcome, $method, 200, $message_started));

            if ($outcome->response !== null) {
                $responses[] = $outcome->response;
            }
        }

        // Only notifications or client responses: accepted, nothing to return.
        if ($responses === []) {
            return response('', 202);
        }

        $response = response()->json(array_is_list($body) ? $responses : $responses[0], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($new_session) {
            $response->headers->set('Mcp-Session-Id', $new_session);
        }

        return $response;
    }

    /** No server-to-client stream is offered; clients fall back to plain request/response. */
    public function stream(): Response
    {
        return response('', 405, ['Allow' => 'POST, DELETE']);
    }

    /** Ends a session at the client's request. */
    public function terminate(Request $request): Response
    {
        $session_id = (string) $request->header('Mcp-Session-Id');
        $session = $session_id !== '' ? Cache::get($this->sessionKey($session_id)) : null;
        $key = $request->attributes->get('api_key');

        if (is_array($session) && $key && $session['api_key_id'] === $key->id) {
            Cache::forget($this->sessionKey($session_id));

            $request->attributes->set('mcp_session_id', $session_id);
            $request->attributes->set('mcp_session', $session);
        }

        RequestLog::write($request, ['method' => 'session/terminate', 'status' => McpRequest::STATUS_SUCCESS, 'http_status' => 204]);

        return response('', 204);
    }

    protected function startSession(Request $request, ApiKey $key, $params): string
    {
        $session_id = Str::uuid()->toString();
        $client = is_array($params['clientInfo'] ?? null) ? $params['clientInfo'] : [];

        $session = [
            'api_key_id' => $key->id,
            'company_id' => $key->company_id,
            'client_name' => mb_substr((string) ($client['title'] ?? ($client['name'] ?? '')), 0, 191) ?: null,
            'client_version' => mb_substr((string) ($client['version'] ?? ''), 0, 64) ?: null,
            'protocol' => $this->server->negotiateVersion($params['protocolVersion'] ?? null),
        ];

        Cache::put($this->sessionKey($session_id), $session, now()->addMinutes((int) config('mcp.session_ttl', 720)));

        $request->attributes->set('mcp_session_id', $session_id);
        $request->attributes->set('mcp_session', $session);

        return $session_id;
    }

    protected function sessionKey(string $session_id): string
    {
        return 'mcp:session:' . hash('sha256', $session_id);
    }

    /** Refuses the whole HTTP request with a JSON-RPC error and logs it. */
    protected function refuse(Request $request, int $status, ?array $message, int $code, string $text, string $reason, float $started): JsonResponse
    {
        $outcome = Outcome::error($message['id'] ?? null, $code, $text, $reason);

        if (($message['method'] ?? null) === 'tools/call') {
            $outcome->tool = is_string($message['params']['name'] ?? null) ? $message['params']['name'] : null;
            $outcome->arguments = is_array($message['params']['arguments'] ?? null) ? $message['params']['arguments'] : null;
        }

        RequestLog::write($request, RequestLog::fromOutcome($outcome, is_string($message['method'] ?? null) ? $message['method'] : null, $status, $started));

        return response()->json($outcome->response, $status, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
