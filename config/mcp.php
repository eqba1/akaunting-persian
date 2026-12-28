<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Model Context Protocol server
    |--------------------------------------------------------------------------
    |
    | The MCP endpoint (POST /mcp) lets AI clients work with a company through
    | tools. Each company turns it on in Settings > MCP, and each API key gets
    | its own access level ("read" or "write"); keys without one are refused.
    |
    */

    // Protocol revisions this server speaks, newest first. The newest is offered
    // when a client asks for one that is not listed.
    'protocol_versions' => ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'],

    // How long an MCP session id stays valid without use, in minutes.
    'session_ttl' => env('MCP_SESSION_TTL', 720),

    // Lifetime of the signed PDF links returned by the tools, in minutes.
    'link_ttl' => env('MCP_LINK_TTL', 60),

    // Requests per minute for one API key.
    'throttle' => env('MCP_THROTTLE', 60),

    // How long a replayed write (same idempotency_key) returns the first result, in minutes.
    'idempotency_ttl' => env('MCP_IDEMPOTENCY_TTL', 1440),

    // Request log rows older than this many days are deleted by `model:prune`.
    'log_retention_days' => env('MCP_LOG_RETENTION_DAYS', 90),

    // Largest arguments/response excerpt stored per log row, in bytes.
    'log_max_bytes' => 8192,

    // Browser origins allowed to call the endpoint besides APP_URL. Requests without
    // an Origin header (every desktop and server-side client) are not affected.
    'allowed_origins' => array_filter(explode(',', (string) env('MCP_ALLOWED_ORIGINS', ''))),

];
