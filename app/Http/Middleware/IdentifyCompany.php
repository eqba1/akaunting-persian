<?php

namespace App\Http\Middleware;

use App\Traits\Companies;
use App\Traits\Modules;
use App\Traits\Users;
use Closure;
use Illuminate\Auth\AuthenticationException;

class IdentifyCompany
{
    use Companies, Modules, Users;

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @param  string[]  ...$guards
     * @return mixed
     *
     * @throws \Illuminate\Auth\AuthenticationException
     */
    public function handle($request, Closure $next, ...$guards)
    {
        $this->request = $request;

        $this->rejectCompanyMismatchOnApiKey($request);

        $company_id = $this->getCompanyId();

        if (empty($company_id)) {
            if (request_is_mcp($this->request) || $this->request->bearerToken()) {
                throw new AuthenticationException('Unauthenticated.', $guards);
            }

            abort(400, 'Missing company');
        }

        // Check if user can access company
        if ($this->request->isNotSigned($company_id) && $this->isNotUserCompany($company_id)) {
            throw new AuthenticationException('Unauthenticated.', $guards);
        }

        // Set company as current
        $company = company($company_id);

        if (empty($company)) {
            abort(404, 'Company not found');
        }

        $company->makeCurrent();

        // Load company-specific modules (event listeners, providers)
        $this->registerModules();

        // Fix file/folder paths
        config(['filesystems.disks.' . config('filesystems.default') . '.url' => url('/' . $company_id)  . '/uploads']);

        // Fix routes
        if ($this->request->isNotApi()) {
            app('url')->defaults(['company_id' => $company_id]);
            $this->request->route()->forgetParameter('company_id');
        }

        return $next($this->request);
    }

    /**
     * Refuse a request whose API key belongs to a different company.
     *
     * An API key is bound to one company. When the request also names a company
     * explicitly, a mismatch is rejected outright rather than quietly served
     * from the key's own company -- otherwise a client could believe it had
     * written to a company it never touched.
     */
    protected function rejectCompanyMismatchOnApiKey($request): void
    {
        $key_company_id = $request->attributes->get(AuthenticateWithApiKey::COMPANY_ATTRIBUTE);

        if (empty($key_company_id)) {
            return;
        }

        $requested = (int) ($request->query('company_id') ?: $request->header('X-Company'));

        if ($requested === 0 || $requested === (int) $key_company_id) {
            return;
        }

        abort(403, 'API key is not valid for this company.');
    }
}
