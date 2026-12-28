<?php

namespace App\Mcp;

use App\Models\Common\McpRequest;
use Illuminate\Database\Eloquent\Model;

/**
 * The JSON-RPC response to one message (null for notifications) and what the request log records about it.
 */
class Outcome
{
    public function __construct(
        public ?array $response,
        public string $status = McpRequest::STATUS_SUCCESS,
        public ?string $reason = null,
        public ?string $message = null,
        public ?string $tool = null,
        public ?array $arguments = null,
        public ?Model $subject = null,
    ) {
    }

    public static function result($id, array $result, string $message = null): static
    {
        return new static(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result ?: new \stdClass()], McpRequest::STATUS_SUCCESS, null, $message);
    }

    public static function error($id, int $code, string $message, string $reason, string $status = McpRequest::STATUS_REJECTED): static
    {
        return new static(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]], $status, $reason, $message);
    }
}
