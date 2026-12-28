<?php

namespace App\Mcp;

use Illuminate\Database\Eloquent\Model;

/**
 * What a tool returns: the structured data for the client, a one-line summary for the request log
 * and, when the call created or changed a record, that record.
 */
class ToolResult
{
    public function __construct(
        public readonly array $data,
        public readonly string $summary = '',
        public readonly ?Model $subject = null,
    ) {
    }
}
