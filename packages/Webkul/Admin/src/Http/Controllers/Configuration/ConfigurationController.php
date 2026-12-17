<?php

namespace Webkul\Admin\Http\Controllers\Configuration;

use App\Services\Anamnesis\FormDeadline;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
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
     * Seconds a save waits for another save of the configuration to finish.
     */
    private const SAVE_LOCK_WAIT = 5;

    /**
     * Store a newly created resource in storage.
     *
     * Saves are serialized: reading the old deadline settings, the first insert of a setting, the update and the
     * logboek entries (#732) happen for one save at a time and in one transaction. A save that cannot get its turn,
     * or that hits a unique conflict, is refused with a message and changes nothing.
     */
    public function store(ConfigurationForm $request): RedirectResponse
    {
        Event::dispatch('core.configuration.save.before');

        try {
            Cache::lock('core-config:save', 30)->block(self::SAVE_LOCK_WAIT, function () use ($request) {
                DB::transaction(function () use ($request) {
                    $data = $request->configurationData();

                    // Rows of the posted settings stay locked until commit, also for a save on another server.
                    $this->configurationRepository->getModel()->newQuery()
                        ->whereIn('code', array_keys(Arr::dot($data)))
                        ->lockForUpdate()
                        ->get(['id']);

                    $deadlinesBefore = $this->formDeadline->settings();

                    $this->configurationRepository->create($data);

                    $this->formDeadline->logSettingChanges($deadlinesBefore);
                });
            });
        } catch (LockTimeoutException|UniqueConstraintViolationException) {
            $message = 'De instellingen worden op dit moment door iemand anders opgeslagen. Er is niets gewijzigd; probeer het opnieuw.';

            // No input in the session: the page may hold passwords and API keys.
            return redirect()->back()->with('error', $message)->withErrors(['configuration' => $message]);
        }

        Event::dispatch('core.configuration.save.after');

        session()->flash('success', trans('admin::app.configuration.index.save-success'));

        return redirect()->back();
    }

    /**
     * download the file for the specified resource.
     *
     * @return Response
     */
    public function download()
    {
        $path = request()->route()->parameters()['path'];

        $fileName = 'configuration/'.$path;

        $config = $this->configurationRepository->findOneByField('value', $fileName);

        return Storage::download($config['value']);
    }

    /**
     * Display a listing of the resource.
     */
    public function search(): JsonResponse
    {
        $results = $this->configurationRepository->search(
            system_config()->getItems(),
            request()->query('query')
        );

        return new JsonResponse([
            'data' => $results,
        ]);
    }
}
