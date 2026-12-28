<?php

namespace App\Mcp;

use App\Http\Middleware\AuthenticateWithApiKey;
use App\Models\Auth\ApiKey;
use App\Models\Common\McpRequest;
use Illuminate\Http\Request;

/**
 * Writes the MCP request log: one row per JSON-RPC message, accepted or refused.
 */
class RequestLog
{
    /** Marks a request whose messages are already logged, so McpGuard does not log it again. */
    public const LOGGED = 'mcp_logged';

    protected const SECRET_KEYS = '/pass(word)?|secret|token|api[_-]?key|authorization/i';

    public static function write(Request $request, array $fields): ?McpRequest
    {
        $request->attributes->set(static::LOGGED, true);

        $key = static::apiKey($request);
        $session = $request->attributes->get('mcp_session', []);

        try {
            return McpRequest::create(array_merge([
                'company_id' => $key?->company_id,
                'api_key_id' => $key?->id,
                // Only a verified key tells who the user is.
                'user_id' => $request->attributes->get('api_key')?->user_id,
                'session_id' => $request->attributes->get('mcp_session_id') ?: static::limit($request->header('Mcp-Session-Id'), 64),
                'client_name' => static::limit($session['client_name'] ?? null, 191),
                'client_version' => static::limit($session['client_version'] ?? null, 64),
                'ip' => $request->ip(),
                'user_agent' => static::limit($request->userAgent(), 191),
                'created_from' => 'core::mcp',
            ], static::prepare($fields)));
        } catch (\Throwable $e) {
            // The log must never break the request it describes.
            report($e);

            return null;
        }
    }

    /** Log row fields from a server outcome. */
    public static function fromOutcome(Outcome $outcome, ?string $method, int $http_status, float $started): array
    {
        $response = $outcome->response;
        $result = is_array($response['result'] ?? null) ? $response['result'] : null;

        // Tool results keep their structured data; other methods (initialize, lists) their whole result.
        if ($result !== null && $outcome->tool) {
            $result = $result['structuredContent'] ?? null;
        }

        return [
            'method' => $method,
            'tool' => $outcome->tool,
            'arguments' => $outcome->arguments,
            'status' => $outcome->status,
            'reason' => $outcome->reason,
            'http_status' => $http_status,
            'message' => $outcome->message,
            'response' => $result ?? ($response['error'] ?? null),
            'subject_type' => $outcome->subject ? get_class($outcome->subject) : null,
            'subject_id' => $outcome->subject?->getKey(),
            'duration_ms' => (int) round((microtime(true) - $started) * 1000),
        ];
    }

    /**
     * The key the request carries: the verified one, else the one its prefix names (a wrong secret, a disabled
     * or expired key), so refused attempts show up in that company's log.
     */
    public static function apiKey(Request $request): ?ApiKey
    {
        if ($key = $request->attributes->get('api_key')) {
            return $key;
        }

        $secret = AuthenticateWithApiKey::secretFrom($request);
        $prefix = $secret ? ApiKey::prefixFor($secret) : null;

        if (! $prefix) {
            return null;
        }

        return ApiKey::withoutGlobalScopes()->where('prefix', $prefix)->first();
    }

    protected static function prepare(array $fields): array
    {
        foreach (['arguments', 'response'] as $column) {
            if (array_key_exists($column, $fields) && $fields[$column] !== null && ! is_string($fields[$column])) {
                $fields[$column] = static::encode(static::redact($fields[$column]));
            }
        }

        foreach (['message' => 2000, 'method' => 64, 'tool' => 64, 'reason' => 32] as $column => $length) {
            if (isset($fields[$column])) {
                $fields[$column] = static::limit((string) $fields[$column], $length);
            }
        }

        return $fields;
    }

    protected static function redact($value)
    {
        if (is_object($value)) {
            $value = json_decode(json_encode($value), true);
        }

        if (! is_array($value)) {
            return $value;
        }

        foreach ($value as $key => $item) {
            $value[$key] = is_string($key) && preg_match(static::SECRET_KEYS, $key) ? '[redacted]' : static::redact($item);
        }

        return $value;
    }

    protected static function encode($value): string
    {
        $json = (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $max = (int) config('mcp.log_max_bytes', 8192);

        return strlen($json) > $max ? mb_strcut($json, 0, $max) . '…[truncated]' : $json;
    }

    protected static function limit(?string $value, int $length): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $length);
    }
}
