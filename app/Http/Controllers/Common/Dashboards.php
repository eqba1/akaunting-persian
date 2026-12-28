<?php

namespace App\Http\Controllers\Common;

use App\Abstracts\Http\Controller;
use App\Http\Requests\Common\Dashboard as Request;
use App\Jobs\Common\CreateDashboard;
use App\Jobs\Common\DeleteDashboard;
use App\Jobs\Common\UpdateDashboard;
use App\Models\Common\Dashboard;
use App\Models\Common\Widget;
use App\Traits\DateTime;
use App\Utilities\DateRange;
use App\Traits\Users;
use App\Utilities\Widgets;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class Dashboards extends Controller
{
    use DateTime, Users;

    /**
     * Instantiate a new controller instance.
     */
    public function __construct()
    {
        // Add CRUD permission check
        $this->middleware('permission:create-common-dashboards')->only('create', 'store', 'duplicate', 'import');
        $this->middleware('permission:read-common-dashboards')->only('index', 'show', 'switch');
        $this->middleware('permission:update-common-dashboards')->only('edit', 'export', 'update', 'enable', 'disable', 'share');
        $this->middleware('permission:delete-common-dashboards')->only('destroy');
    }

    /**
     * Display a listing of the resource.
     *
     * @return Response
     */
    public function index()
    {
        // Eager load users relationship to prevent N+1 queries in dashboard index view
        $dashboards = user()->dashboards()->with('users')->collect();

        return $this->response('common.dashboards.index', compact('dashboards'));
    }

    /**
     * Show the form for viewing the specified resource.
     *
     * @return Response
     */
    public function show($dashboard_id = null)
    {
        [$range_state, $range_start, $range_end] = DateRange::fromRequest(request());

        // A range is applied whole or not at all; never let a broken one reach the widgets.
        if ($range_state === DateRange::STATE_INVALID) {
            flash(trans('date_range.invalid'))->warning()->important();

            return redirect()->to(request()->url());
        }

        $dashboard_id = $dashboard_id ?? session('dashboard_id');

        try {
            $dashboard = Dashboard::findOrFail($dashboard_id);
        } catch (ModelNotFoundException $e) {
            $dashboard = user()->dashboards()->enabled()->first();
        }

        if (empty($dashboard)) {
            $dashboard = $this->dispatch(new CreateDashboard([
                'company_id' => company_id(),
                'name' => trans_choice('general.dashboards', 1),
                'default_widgets' => 'core',
            ]));
        }

        session(['dashboard_id' => $dashboard->id]);

        $widgets = Widget::where('dashboard_id', $dashboard->id)->orderBy('sort', 'asc')->get()->filter(function ($widget) {
            return Widgets::canShow($widget->class);
        });

        $user_dashboards = user()->dashboards()->enabled()->get();

        $date_picker_shortcuts = $this->getDatePickerShortcuts();

        $financial_year = $date_picker_shortcuts[trans('general.date_range.this_year')];

        $date_range = [
            'start' => $range_start ?? $financial_year['start'],
            'end' => $range_end ?? $financial_year['end'],
            'is_default' => $range_state === DateRange::STATE_DEFAULT,
        ];

        // Widgets read the effective range from the request.
        request()->merge(['start_date' => $date_range['start'], 'end_date' => $date_range['end']]);

        return view('common.dashboards.show', compact('dashboard', 'widgets', 'user_dashboards', 'date_picker_shortcuts', 'date_range'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return Response
     */
    public function create()
    {
        $users = company()->users()->get()->reject(function ($user) {
            if ($user->cannot('read-admin-panel')) {
                return true;
            }
        })->sortBy('name');

        return view('common.dashboards.create', compact('users'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  $request
     * @return Response
     */
    public function store(Request $request)
    {
        $response = $this->ajaxDispatch(new CreateDashboard($request));

        if ($response['success']) {
            $response['redirect'] = route('dashboards.index');

            $message = trans('messages.success.created', ['type' => trans_choice('general.dashboards', 1)]);

            flash($message)->success();
        } else {
            $response['redirect'] = route('dashboards.create');

            $message = $response['message'];

            flash($message)->error()->important();
        }

        return response()->json($response);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  Dashboard  $dashboard
     *
     * @return Response
     */
    public function edit(Dashboard $dashboard)
    {
        if ($this->isNotUserDashboard($dashboard->id)) {
            return redirect()->route('dashboards.index');
        }

        $dashboard->load('users');

        $users = company()->users()->get()->reject(function ($user) {
            if ($user->cannot('read-admin-panel')) {
                return true;
            }
        })->sortBy('name');

        return view('common.dashboards.edit', compact('dashboard', 'users'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  Dashboard  $dashboard
     * @param  $request
     * @return Response
     */
    public function update(Dashboard $dashboard, Request $request)
    {
        $response = $this->ajaxDispatch(new UpdateDashboard($dashboard, $request));

        if ($response['success']) {
            $response['redirect'] = route('dashboards.index');

            $message = trans('messages.success.updated', ['type' => trans_choice('general.dashboards', 1)]);

            flash($message)->success();
        } else {
            $response['redirect'] = route('dashboards.edit', $dashboard->id);

            $message = $response['message'];

            flash($message)->error()->important();
        }

        return response()->json($response);
    }

    /**
     * Enable the specified resource.
     *
     * @param  Dashboard $dashboard
     *
     * @return Response
     */
    public function enable(Dashboard $dashboard)
    {
        $response = $this->ajaxDispatch(new UpdateDashboard($dashboard, request()->merge(['enabled' => 1])));

        if ($response['success']) {
            $response['message'] = trans('messages.success.enabled', ['type' => trans_choice('general.dashboards', 1)]);
        }

        return response()->json($response);
    }

    /**
     * Disable the specified resource.
     *
     * @param  Dashboard $dashboard
     *
     * @return Response
     */
    public function disable(Dashboard $dashboard)
    {
        $response = $this->ajaxDispatch(new UpdateDashboard($dashboard, request()->merge(['enabled' => 0])));

        if ($response['success']) {
            $response['message'] = trans('messages.success.disabled', ['type' => trans_choice('general.dashboards', 1)]);
        }

        return response()->json($response);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  Dashboard $dashboard
     *
     * @return Response
     */
    public function destroy(Dashboard $dashboard)
    {
        $response = $this->ajaxDispatch(new DeleteDashboard($dashboard));

        $response['redirect'] = route('dashboards.index');

        if ($response['success']) {
            $message = trans('messages.success.deleted', ['type' => $dashboard->name]);

            flash($message)->success();

            session(['dashboard_id' => user()->dashboards()->enabled()->pluck('id')->first()]);
        } else {
            $message = $response['message'];

            flash($message)->error()->important();
        }

        return response()->json($response);
    }

    /**
     * Change the active dashboard.
     *
     * @param  Dashboard  $dashboard
     *
     * @return Response
     */
    public function switch(Dashboard $dashboard)
    {
        if ($this->isUserDashboard($dashboard->id)) {
            session(['dashboard_id' => $dashboard->id]);
        }

        return redirect()->route('dashboard');
    }
}
