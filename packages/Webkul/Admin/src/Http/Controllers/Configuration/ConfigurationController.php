<?php

namespace Webkul\Admin\Http\Controllers\Configuration;

use App\Services\Anamnesis\FormDeadline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Http\Requests\ConfigurationForm;
use Webkul\Core\Repositories\CoreConfigRepository as ConfigurationRepository;

class ConfigurationController extends Controller
{
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected ConfigurationRepository $configurationRepository,
        protected FormDeadline $formDeadline,
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(): View|RedirectResponse
    {
        if (
            request()->route('slug')
            && request()->route('slug2')
        ) {
            abort_unless(system_config()->getActiveConfigurationItem(), 404);

            return view('admin::configuration.edit');
        }

        // The configuration overview is part of the settings page.
        return redirect()->route('admin.settings.index');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(ConfigurationForm $request): RedirectResponse
    {
        Event::dispatch('core.configuration.save.before');

        // Saving and the logboek entries for changed form deadlines (#732) succeed or fail together.
        DB::transaction(function () use ($request) {
            $deadlinesBefore = $this->formDeadline->settings();

            $this->configurationRepository->create($request->all());

            $this->formDeadline->logSettingChanges($deadlinesBefore);
        });

        Event::dispatch('core.configuration.save.after');

        session()->flash('success', trans('admin::app.configuration.index.save-success'));

        return redirect()->back();
    }

}
