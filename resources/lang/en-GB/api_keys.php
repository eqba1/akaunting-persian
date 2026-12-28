<?php

return [
    'documentation' => 'API documentation',

    'api_keys'                  => 'API Key|API Keys',
    'description'               => 'Create keys that let other applications use the API for this company.',

    'name'                      => 'Name',
    'user'                      => 'Acts as',
    'prefix'                    => 'Key',
    'last_used'                 => 'Last Used',
    'never_used'                => 'Never used',
    'expires_at'                => 'Expires',
    'never_expires'             => 'Never',
    'expired'                   => 'Expired',

    'mcp_scope'                 => 'MCP access',
    'mcp_scopes' => [
        'none'                  => 'Not allowed',
        'read'                  => 'Read only',
        'write'                 => 'Read and write',
    ],
    'mcp_scope_help'            => 'What AI clients using this key may do over MCP. Read only lets them look things up; read and write also lets them create customers, invoices, payments and postal labels. Deleting and cancelling are never possible.',

    'new_key'                   => 'New API Key',
    'copy'                      => 'Copy',
    'copied'                    => 'Copied!',

    'secret' => [
        'title'                 => 'Your new API key',
        'warning'               => 'Copy it now. For your security it is stored encrypted and cannot be shown again.',
    ],

    'form_description' => [
        'general'               => 'The key acts as the selected user and can only reach this company. Leave the expiry empty for a key that never expires.',
    ],

    'usage' => [
        'title'                 => 'Using the key',
        'description'           => 'Send the key on every request, as either header:',
    ],

    'error' => [
        'user_not_in_company'   => 'The selected user does not belong to this company.',
    ],

];
