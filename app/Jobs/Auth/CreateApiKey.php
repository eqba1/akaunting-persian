<?php

namespace App\Jobs\Auth;

use App\Abstracts\Job;
use App\Interfaces\Job\HasOwner;
use App\Interfaces\Job\HasSource;
use App\Interfaces\Job\ShouldCreate;
use App\Models\Auth\ApiKey;

class CreateApiKey extends Job implements HasOwner, HasSource, ShouldCreate
{
    /**
     * The plaintext secret, available only on the request that created it.
     */
    public string $secret = '';

    public function handle(): ApiKey
    {
        $company_id = (int) ($this->request->get('company_id') ?: company_id());

        $minted = ApiKey::mint($company_id);

        // Kept on the job so the controller can show it once. It is never
        // stored, so this is the only moment it can be read back.
        $this->secret = $minted['secret'];

        \DB::transaction(function () use ($company_id, $minted) {
            $this->model = ApiKey::create([
                'company_id' => $company_id,
                'user_id'    => $this->request->get('user_id'),
                'name'       => $this->request->get('name'),
                'prefix'     => $minted['prefix'],
                'token'      => $minted['token'],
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

        return in_array($scope, [ApiKey::MCP_READ, ApiKey::MCP_WRITE], true) ? $scope : null;
    }
}
