<?php

namespace App\Http\Controllers\Admin\Settings;

use App\Actions\LostReasons\SaveLostReasonAction;
use App\Http\Requests\LostReasonRequest;
use App\Models\LostReason;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Webkul\Activity\Models\Activity;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\User\Models\User;

/**
 * Lost reasons can be viewed, added and renamed by global admins only; there is no delete.
 */
class LostReasonController extends Controller
{
    public function index(): View
    {
        $this->authorizeGlobalAdmin();

        $history = Activity::lostReasonAudit()->latest('id')->paginate(20);

        return view('adminc.lost_reasons.index', [
            'reasons' => LostReason::orderBy('id')->get(),
            'history' => $history,
            // The actor recorded in the audit data, not the (assignable) user of the activity.
            'actors'  => User::findMany($history->getCollection()->pluck('additional.actor.id')->filter()->unique())->keyBy('id'),
        ]);
    }

    public function create(): View
    {
        $this->authorizeGlobalAdmin();

        return view('adminc.lost_reasons.form', ['reason' => null]);
    }

    public function store(LostReasonRequest $request, SaveLostReasonAction $action): RedirectResponse
    {
        $action->create($request->validated('label'));

        return redirect()
            ->route('admin.settings.lost_reasons.index')
            ->with('success', trans('admin::app.settings.lost_reasons.create-success'));
    }

    public function edit(int $id): View
    {
        $this->authorizeGlobalAdmin();

        return view('adminc.lost_reasons.form', ['reason' => LostReason::findOrFail($id)]);
    }

    public function update(LostReasonRequest $request, SaveLostReasonAction $action, int $id): RedirectResponse
    {
        $action->rename(LostReason::findOrFail($id), $request->validated('label'));

        return redirect()
            ->route('admin.settings.lost_reasons.index')
            ->with('success', trans('admin::app.settings.lost_reasons.update-success'));
    }

    private function authorizeGlobalAdmin(): void
    {
        abort_unless((bool) auth()->guard('user')->user()?->isGlobalAdmin(), 403);
    }
}
