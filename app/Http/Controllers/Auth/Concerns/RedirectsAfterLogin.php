<?php

namespace App\Http\Controllers\Auth\Concerns;

use Illuminate\Support\Str;

trait RedirectsAfterLogin
{
    /** Where a fully authenticated user goes: customers to their portal, staff to their landing page. */
    protected function loginRedirectUrl($user, $company): string
    {
        if ($user->isCustomer()) {
            $path = session('url.intended', '');

            // Path must start with company id and 'portal' prefix
            if (! Str::startsWith($path, $company->id . '/portal')) {
                $path = route('portal.dashboard', ['company_id' => $company->id]);
            }

            return url($path);
        }

        $url = route($user->landing_page, ['company_id' => $company->id]);

        return redirect()->intended($url)->getTargetUrl();
    }

    protected function firstEnabledCompany($user)
    {
        return $user->withoutEvents(fn () => $user->companies()->enabled()->first());
    }
}
