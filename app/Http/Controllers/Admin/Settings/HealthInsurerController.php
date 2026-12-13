<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\HealthInsurers\SaveHealthInsurerAction;
use App\Http\Requests\HealthInsurerRequest;
use App\Models\HealthInsurer;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;

/**
 * Managing the health insurer list needs the separate permission "Zorgverzekeraars beheren"
 * (also enforced here, not only by the route permissions). There is no delete.
 */
class HealthInsurerController extends Controller
{
    public function index(): View
    {
        $this->authorizeManage();

        return view('adminc.health_insurers.index', ['insurers' => HealthInsurer::orderBy('name')->get()]);
    }

    public function create(): View
    {
        $this->authorizeManage();

        return view('adminc.health_insurers.form', ['insurer' => null]);
    }

    public function store(HealthInsurerRequest $request, SaveHealthInsurerAction $action): RedirectResponse
    {
        $action->create($request->validated('name'));

        return redirect()
            ->route('admin.settings.health_insurers.index')
            ->with('success', trans('admin::app.settings.health_insurers.create-success'));
    }

    public function edit(int $id): View
    {
        $this->authorizeManage();

        return view('adminc.health_insurers.form', ['insurer' => HealthInsurer::findOrFail($id)]);
    }

    public function update(HealthInsurerRequest $request, SaveHealthInsurerAction $action, int $id): RedirectResponse
    {
        $action->rename(HealthInsurer::findOrFail($id), $request->validated('name'));

        return redirect()
            ->route('admin.settings.health_insurers.index')
            ->with('success', trans('admin::app.settings.health_insurers.update-success'));
    }

    public function deactivate(SaveHealthInsurerAction $action, int $id): RedirectResponse
    {
        $this->authorizeManage();

        $action->setActive(HealthInsurer::findOrFail($id), false);

        return redirect()
            ->route('admin.settings.health_insurers.index')
            ->with('success', trans('admin::app.settings.health_insurers.deactivate-success'));
    }

    public function activate(SaveHealthInsurerAction $action, int $id): RedirectResponse
    {
        $this->authorizeManage();

        $action->setActive(HealthInsurer::findOrFail($id), true);

        return redirect()
            ->route('admin.settings.health_insurers.index')
            ->with('success', trans('admin::app.settings.health_insurers.activate-success'));
    }

    private function authorizeManage(): void
    {
        abort_unless(bouncer()->hasPermission(HealthInsurerRequest::PERMISSION), 403);
    }
}
