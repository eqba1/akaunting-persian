<?php

namespace App\Http\Middleware;

use App\Mcp\RequestLog;
use App\Models\Common\McpRequest;
use Closure;
use Illuminate\Http\Request;

/**
 * Outermost middleware of the MCP endpoint.
 *
 * Refuses browser origins that are not allowed (DNS rebinding), adds the WWW-Authenticate challenge to 401
 * responses, and logs every request the controller never saw: bad or missing keys, rate limits, missing
 * permissions, wrong company.
 */
class McpGuard
{
    protected const REASONS = [
        400 => 'invalid_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        429 => 'rate_limited',
    ];

    public function handle(Request $request, Closure $next)
    {
        $started = microtime(true);

        if (! $this->originAllowed($request)) {
            $response = response()->json(['jsonrpc' => '2.0', 'id' => null, 'error' => ['code' => -32600, 'message' => 'Origin not allowed.']], 403);

            $this->log($request, $response->getStatusCode(), $started, 'origin_not_allowed', 'Origin not allowed: ' . $request->header('Origin'));

            return $response;
        }

        $response = $next($request);

        $status = $response->getStatusCode();

        if ($status === 401) {
            $response->headers->set('WWW-Authenticate', 'Bearer realm="' . addslashes((string) config('app.name', 'Akaunting')) . ' MCP", error="invalid_token"');
        }

        if (! $request->attributes->get(RequestLog::LOGGED)) {
            $message = null;

            if ($status >= 400) {
                $body = json_decode((string) $response->getContent(), true);
                $message = is_array($body) ? ($body['message'] ?? ($body['error']['message'] ?? null)) : null;
            }

            $this->log($request, $status, $started, $status < 400 ? null : (static::REASONS[$status] ?? ($status >= 500 ? 'internal_error' : 'rejected')), $message);
        }

        return $response;
    }

    protected function log(Request $request, int $status, float $started, ?string $reason, ?string $message): void
    {
        $body = json_decode((string) $request->getContent(), true);
        $first = is_array($body) && array_is_list($body) ? ($body[0] ?? []) : (is_array($body) ? $body : []);

        RequestLog::write($request, [
            'method' => is_string($first['method'] ?? null) ? $first['method'] : strtoupper($request->method()),
            'tool' => is_string($first['params']['name'] ?? null) && ($first['method'] ?? null) === 'tools/call' ? $first['params']['name'] : null,
            'arguments' => is_array($first['params']['arguments'] ?? null) ? $first['params']['arguments'] : null,
            'status' => $status < 400 ? McpRequest::STATUS_SUCCESS : ($status >= 500 ? McpRequest::STATUS_ERROR : McpRequest::STATUS_REJECTED),
            'reason' => $reason,
            'http_status' => $status,
            'message' => $message,
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ]);
    }

    /** Desktop and server-side clients send no Origin; browsers must come from the app or an allowed origin. */
    protected function originAllowed(Request $request): bool
    {
        $origin = $request->header('Origin');

        if (empty($origin)) {
            return true;
        }

        $allowed = array_merge([rtrim((string) config('app.url'), '/')], config('mcp.allowed_origins', []));

        foreach ($allowed as $candidate) {
            $candidate = rtrim(trim($candidate), '/');

            if ($candidate !== '' && strcasecmp($candidate, rtrim($origin, '/')) === 0) {
                return true;
            }
        }

        return false;
    }
}
