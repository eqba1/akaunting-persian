<?php

namespace App\Jobs\Auth;

use App\Abstracts\Job;
use App\Interfaces\Job\ShouldUpdate;
use App\Models\Auth\ApiKey;

class UpdateApiKey extends Job implements ShouldUpdate
{
    public function handle(): ApiKey
    {
        \DB::transaction(function () {
            // The secret and the company it belongs to are fixed for the life
            // of the key. Rotating either means issuing a new key, so that a
            // credential in the wild never changes what it can reach.
            $this->model->update([
                'name'       => $this->request->get('name'),
                'user_id'    => $this->request->get('user_id'),
                'expires_at' => $this->request->get('expires_at') ?: null,
                'mcp_scope'  => $this->mcpScope(),
                'enabled'    => $this->request->get('enabled', 1),
            ]);
        });

        return $this->model;
    }

    /** "none" (or nothing) means the key may not use MCP. */
    protected function mcpScope(): ?string
    {
        $scope = $this->request->get('mcp_scope');

        return in_array($scope, [ApiKey::MCP_READ, ApiKey::MCP_WRITE], true) ? $scope : ($this->request->has('mcp_scope') ? null : $this->model->mcp_scope);
    }
}
