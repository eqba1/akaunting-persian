<?php

namespace App\Http\Controllers\Settings;

use App\Abstracts\Http\Controller;
use App\Http\Requests\Auth\ApiKey as Request;
use App\Jobs\Auth\CreateApiKey;
use App\Jobs\Auth\DeleteApiKey;
use App\Jobs\Auth\UpdateApiKey;
use App\Models\Auth\ApiKey;

class ApiKeys extends Controller
{
    /**
     * Session key holding a freshly minted secret, so it survives the redirect
     * to the index and can be shown exactly once.
     */
    public const NEW_SECRET_KEY = 'api_key_secret';

    public function index()
    {
        $api_keys = ApiKey::with('user')->collect('name');

        return $this->response('settings.api_keys.index', compact('api_keys'));
    }

    public function show()
    {
        return redirect()->route('api-keys.index');
    }

    public function create()
    {
        $users = $this->getCompanyUsers();

        return view('settings.api_keys.create', compact('users'));
    }

    public function store(Request $request)
    {
        $job = new CreateApiKey($request);

        $response = $this->ajaxDispatch($job);

        if ($response['success']) {
            $response['redirect'] = route('api-keys.index');

            // The plaintext secret exists only here. Flash it so the index can
            // show it once; it is never recoverable afterwards.
            session()->flash(static::NEW_SECRET_KEY, $job->secret);

            flash(trans('messages.success.added', ['type' => trans_choice('api_keys.api_keys', 1)]))->success();
        } else {
            $response['redirect'] = route('api-keys.create');

            flash($response['message'])->error()->important();
        }

        return response()->json($response);
    }

    public function edit(ApiKey $api_key)
    {
        $users = $this->getCompanyUsers();

        return view('settings.api_keys.edit', compact('api_key', 'users'));
    }

    public function update(ApiKey $api_key, Request $request)
    {
        $response = $this->ajaxDispatch(new UpdateApiKey($api_key, $request));

        if ($response['success']) {
            $response['redirect'] = route('api-keys.index');

            flash(trans('messages.success.updated', ['type' => $api_key->name]))->success();
        } else {
            $response['redirect'] = route('api-keys.edit', $api_key->id);

            flash($response['message'])->error()->important();
        }

        return response()->json($response);
    }

    public function enable(ApiKey $api_key)
    {
        $response = $this->ajaxDispatch(new UpdateApiKey($api_key, request()->merge([
            'name' => $api_key->name,
            'user_id' => $api_key->user_id,
            'expires_at' => $api_key->expires_at,
            'enabled' => 1,
        ])));

        if ($response['success']) {
            $response['message'] = trans('messages.success.enabled', ['type' => $api_key->name]);
        }

        return response()->json($response);
    }

    public function disable(ApiKey $api_key)
    {
        $response = $this->ajaxDispatch(new UpdateApiKey($api_key, request()->merge([
            'name' => $api_key->name,
            'user_id' => $api_key->user_id,
            'expires_at' => $api_key->expires_at,
            'enabled' => 0,
        ])));

        if ($response['success']) {
            $response['message'] = trans('messages.success.disabled', ['type' => $api_key->name]);
        }

        return response()->json($response);
    }

    public function destroy(ApiKey $api_key)
    {
        $response = $this->ajaxDispatch(new DeleteApiKey($api_key));

        $response['redirect'] = route('api-keys.index');

        if ($response['success']) {
            flash(trans('messages.success.deleted', ['type' => $api_key->name]))->success();
        } else {
            flash($response['message'])->error()->important();
        }

        return response()->json($response);
    }

    /**
     * Users who may back a key for the current company.
     */
    protected function getCompanyUsers(): array
    {
        return company()->users()
            ->wherePivot('company_id', company_id())
            ->get()
            ->mapWithKeys(function ($user) {
                // A user created by the CLI installer can have no name, which
                // would leave the select showing only "(not defined)".
                return [$user->id => $user->name ?: $user->email];
            })
            ->toArray();
    }
}
