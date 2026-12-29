<?php

namespace App\Http\Controllers\Admin;

use App\Enums\FormType;
use App\Exceptions\GvlFormNotAllowedException;
use App\Helpers\Comparable;
use App\Http\Controllers\Concerns\HandlesReturnUrl;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateGvlFormDeadlineRequest;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Department;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;
use App\Services\Anamnesis\AnamnesisGvlFormReuseService;
use App\Services\Anamnesis\AnamnesisOrderResolver;
use App\Services\Anamnesis\FormDeadline;
use App\Services\Anamnesis\GvlFormService;
use App\Services\FormService;
use App\Support\LeadReference;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use InvalidArgumentException;
use Webkul\Contact\Models\Person;

class AnamnesisController extends Controller
{
    use Comparable, HandlesReturnUrl;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(
        protected FormService $formService,
        protected AnamnesisOrderResolver $anamnesisOrderResolver,
        protected AnamnesisFormsOverviewBuilder $formsOverviewBuilder,
        protected AnamnesisGvlFormReuseService $gvlFormReuseService,
        protected GvlFormService $gvlForms,
    ) {}

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id): View
    {
        $anamnesis = Anamnesis::with(['lead', 'sales', 'order', 'person', 'gvlForms'])->findOrFail($id);

        return view('admin::anamnesis.edit', ['anamnesis' => $anamnesis]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $anamnesis = Anamnesis::findOrFail($id);

        $data = $request->validate([
            'name'                      => 'nullable|string|max:255',
            'description'               => 'nullable|string',
            'comment_clinic'            => 'nullable|string',
            'height'                    => 'nullable|integer',
            'weight'                    => 'nullable|integer',
            'metals'                    => 'required|in:0,1',
            'metals_notes'              => 'required_if:metals,1|nullable|string',
            'medications'               => 'required|in:0,1',
            'medications_notes'         => 'required_if:medications,1|nullable|string',
            'glaucoma'                  => 'required|in:0,1',
            'glaucoma_notes'            => 'required_if:glaucoma,1|nullable|string',
            'claustrophobia'            => 'required|in:0,1',
            'dormicum'                  => 'required|in:0,1',
            'dormicum_notes'            => 'required_if:dormicum,1|nullable|string',
            'heart_surgery'             => 'required|in:0,1',
            'heart_surgery_notes'       => 'required_if:heart_surgery,1|nullable|string',
            'implant'                   => 'required|in:0,1',
            'implant_notes'             => 'required_if:implant,1|nullable|string',
            'surgeries'                 => 'required|in:0,1',
            'surgeries_notes'           => 'required_if:surgeries,1|nullable|string',
            'hereditary_heart'          => 'required|in:0,1',
            'hereditary_heart_notes'    => 'required_if:hereditary_heart,1|nullable|string',
            'hereditary_vascular'       => 'required|in:0,1',
            'hereditary_vascular_notes' => 'required_if:hereditary_vascular,1|nullable|string',
            'hereditary_tumors'         => 'required|in:0,1',
            'hereditary_tumors_notes'   => 'required_if:hereditary_tumors,1|nullable|string',
            'allergies'                 => 'required|in:0,1',
            'allergies_notes'           => 'required_if:allergies,1|nullable|string',
            'back_problems'             => 'required|in:0,1',
            'back_problems_notes'       => 'required_if:back_problems,0|nullable|string',
            'heart_problems'            => 'required|in:0,1',
            'heart_problems_notes'      => 'required_if:heart_problems,1|nullable|string',
            'smoking'                   => 'required|in:0,1',
            'smoking_notes'             => 'required_if:smoking,1|nullable|string',
            'diabetes'                  => 'required|in:0,1',
            'diabetes_notes'            => 'required_if:diabetes,1|nullable|string',
            'infectious_disease'        => 'required|in:0,1',
            'infectious_disease_notes'  => 'required_if:infectious_disease,1|nullable|string',
            'digestive_problems'        => 'required|in:0,1',
            'digestive_problems_notes'  => 'required_if:digestive_problems,1|nullable|string',
            'heart_attack_risk'         => 'nullable|string',
            'active'                    => 'required|in:0,1',
        ], [
            'metals.required'                       => 'Selecteer een antwoord voor Metalen.',
            'metals_notes.required_if'              => 'Vul een toelichting in bij Metalen.',
            'medications.required'                  => 'Selecteer een antwoord voor Medicijnen.',
            'medications_notes.required_if'         => 'Vul een toelichting in bij Medicijnen.',
            'glaucoma.required'                     => 'Selecteer een antwoord voor Glaucoom.',
            'glaucoma_notes.required_if'            => 'Vul een toelichting in bij Glaucoom.',
            'claustrophobia.required'               => 'Selecteer een antwoord voor Claustrofobie.',
            'dormicum.required'                     => 'Selecteer een antwoord voor Dormicum.',
            'dormicum_notes.required_if'            => 'Vul in welk rustgevend middel gewenst is.',
            'heart_surgery.required'                => 'Selecteer een antwoord voor Hart operatie.',
            'heart_surgery_notes.required_if'       => 'Vul een toelichting in bij Hart operatie.',
            'implant.required'                      => 'Selecteer een antwoord voor Implantaat.',
            'implant_notes.required_if'             => 'Vul een toelichting in bij Implantaat.',
            'surgeries.required'                    => 'Selecteer een antwoord voor Operaties.',
            'surgeries_notes.required_if'           => 'Vul een toelichting in bij Operaties.',
            'hereditary_heart.required'             => 'Selecteer een antwoord voor Hart erfelijk.',
            'hereditary_heart_notes.required_if'    => 'Vul een toelichting in bij Hart erfelijk.',
            'hereditary_vascular.required'          => 'Selecteer een antwoord voor Vaat erfelijk.',
            'hereditary_vascular_notes.required_if' => 'Vul een toelichting in bij Vaat erfelijk.',
            'hereditary_tumors.required'            => 'Selecteer een antwoord voor Tumoren erfelijk.',
            'hereditary_tumors_notes.required_if'   => 'Vul een toelichting in bij Tumoren erfelijk.',
            'allergies.required'                    => 'Selecteer een antwoord voor Allergie.',
            'allergies_notes.required_if'           => 'Vul een toelichting in bij Allergie.',
            'back_problems.required'                => 'Selecteer een antwoord voor Rugklachten.',
            'back_problems_notes.required_if'       => 'Vul een toelichting in bij Rugklachten.',
            'heart_problems.required'               => 'Selecteer een antwoord voor Hartproblemen.',
            'heart_problems_notes.required_if'      => 'Vul een toelichting in bij Hartproblemen.',
            'smoking.required'                      => 'Selecteer een antwoord voor Roken.',
            'smoking_notes.required_if'             => 'Vul een toelichting in bij Roken.',
            'diabetes.required'                     => 'Selecteer een antwoord voor Diabetes.',
            'diabetes_notes.required_if'            => 'Vul een toelichting in bij Diabetes.',
            'infectious_disease.required'           => 'Selecteer een antwoord voor Infectieziekte.',
            'infectious_disease_notes.required_if'  => 'Vul een toelichting in bij Infectieziekte.',
            'digestive_problems.required'           => 'Selecteer een antwoord voor Spijsverteringsklachten.',
            'digestive_problems_notes.required_if'  => 'Vul een toelichting in bij Spijsverteringsklachten.',
            'active.required'                       => 'Selecteer een antwoord voor Actief.',
        ]);

        $anamnesis->update($data);

        $entityUrl = $this->entityViewUrlForAnamnesis($anamnesis);
        $resolvedReturnUrl = $this->resolveReturnUrl();

        $target = $resolvedReturnUrl ?: $entityUrl;

        return ($target ? redirect($target) : redirect()->back())->with('success', 'Anamnese is aangepast.');
    }

    public function attachGvlForm(Request $request, string $id): JsonResponse
    {
        $anamnesis = Anamnesis::with('person', 'lead', 'order', 'sales')->findOrFail($id);

        if (! $anamnesis->person) {
            return response()->json(['message' => 'Anamnesis heeft geen gekoppelde persoon.'], 422);
        }

        try {
            $form = $this->gvlForms->attach($anamnesis, $this->resolveFormType($anamnesis, $request->input('form_type')));

            return response()->json([
                'message'            => 'GVL formulier is gekoppeld.',
                'gvl_form_link'      => $form->gvl_form_link,
                'gvl_form_record_id' => $form->id,
            ]);
        } catch (GvlFormNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            Log::error('AnamnesisController@attachGvlForm failed', [
                'anamnesis_id' => $id,
                'error'        => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'GVL formulier koppelen is mislukt: '.$e->getMessage(),
            ], 500);
        }
    }

    public function reuseGvlForm(Request $request, string $id): JsonResponse
    {
        $anamnesis = Anamnesis::with('person')->findOrFail($id);

        $data = $request->validate([
            'source_gvl_form_record_id' => 'required|integer|exists:anamnesis_gvl_forms,id',
        ]);

        try {
            $cloned = $this->gvlFormReuseService->reuseOnto($anamnesis, (int) $data['source_gvl_form_record_id']);

            return response()->json([
                'message'            => 'GVL formulier is overgenomen.',
                'gvl_form_record_id' => $cloned->id,
            ]);
        } catch (InvalidArgumentException|GvlFormNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            Log::error('AnamnesisController@reuseGvlForm failed', [
                'anamnesis_id' => $id,
                'error'        => $e->getMessage(),
            ]);

            return response()->json([
                'message' => 'GVL formulier overnemen is mislukt: '.$e->getMessage(),
            ], 500);
        }
    }

    public function moveGvlForm(Request $request, string $id): JsonResponse
    {
        $anamnesis = Anamnesis::findOrFail($id);

        $data = $request->validate([
            'source_gvl_form_record_id' => 'required|integer|exists:anamnesis_gvl_forms,id',
        ]);

        try {
            $this->gvlForms->moveNewForm(
                AnamnesisGvlForm::with('anamnesis')->findOrFail($data['source_gvl_form_record_id']),
                $anamnesis,
            );
        } catch (GvlFormNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Formulier is verplaatst.']);
    }

    /**
     * Set up a Herniapoli diagnose form (lage rugpijn / nekpijn) in the patient portal
     * from a Sale, for an existing patient — no new lead. Reuses the GVL machinery.
     */
    public function attachDiagnosisFormForSales(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'sales_id'  => 'required|integer|exists:salesleads,id',
            'person_id' => 'required|integer|exists:persons,id',
            'form_type' => 'required|string|in:'.implode(',', array_map(
                fn (FormType $t) => $t->value,
                FormType::diagnosisCases()
            )),
        ]);

        $salesId = (int) $data['sales_id'];
        $personId = (int) $data['person_id'];

        if (! SalesLead::isHerniaPoli($salesId)) {
            abort(403, 'Diagnoseformulier klaarzetten kan alleen bij een Herniapoli-Sale.');
        }

        $salesLead = SalesLead::with('persons')->findOrFail($salesId);

        if (! $salesLead->persons->contains('id', $personId)) {
            return $this->redirectWithReturnUrl('admin.sales-leads.view', [$salesId], 'error', 'Persoon hoort niet bij deze Sale.');
        }

        $person = Person::find($personId);
        if (empty($person?->keycloak_user_id)) {
            return $this->redirectWithReturnUrl('admin.sales-leads.view', [$salesId], 'error', 'Patiënt heeft geen patiëntportaal account. Maak dat eerst aan.');
        }

        $anamnesis = Anamnesis::firstOrCreate(
            [
                'sales_id'  => $salesId,
                'person_id' => $personId,
            ],
            [
                'id'         => (string) Str::uuid(),
                'name'       => 'Anamnese voor '.$person->name,
                'created_by' => auth()->id() ?? $salesLead->user_id ?? 1,
                'updated_by' => auth()->id() ?? $salesLead->user_id ?? 1,
            ]
        );

        $anamnesis->load('person');

        try {
            $this->gvlForms->attach($anamnesis, FormType::from($data['form_type']));
        } catch (GvlFormNotAllowedException $e) {
            return $this->redirectWithReturnUrl('admin.sales-leads.view', [$salesId], 'warning', $e->getMessage());
        } catch (Exception $e) {
            Log::error('AnamnesisController@attachDiagnosisFormForSales failed', [
                'sales_id'  => $salesId,
                'person_id' => $personId,
                'form_type' => $data['form_type'],
                'error'     => $e->getMessage(),
            ]);

            return $this->redirectWithReturnUrl('admin.sales-leads.view', [$salesId], 'error', 'Diagnoseformulier klaarzetten is mislukt: '.$e->getMessage());
        }

        return $this->redirectWithReturnUrl('admin.sales-leads.view', [$salesId], 'success', 'Diagnoseformulier is klaargezet in het patiëntenportaal.');
    }

    /**
     * Detach a Herniapoli diagnose form (plain form POST from the Sale anamnese block).
     */
    public function detachDiagnosisForm(Request $request): RedirectResponse
    {
        $request->validate([
            'gvl_form_record_id' => 'required|integer|exists:anamnesis_gvl_forms,id',
        ]);

        $gvlForm = AnamnesisGvlForm::with('anamnesis')->findOrFail($request->integer('gvl_form_record_id'));
        $salesId = $gvlForm->anamnesis?->sales_id;

        if (! $gvlForm->gvl_form_type?->isDiagnosisForm() || ! $salesId) {
            abort(404);
        }

        $response = $this->detachResponse($gvlForm);

        return $response->getStatusCode() === 200
            ? $this->redirectWithReturnUrl('admin.sales-leads.view', [$salesId], 'success', 'Diagnoseformulier is verwijderd.')
            : $this->redirectWithReturnUrl('admin.sales-leads.view', [$salesId], 'error', $response->getData(true)['message'] ?? 'Verwijderen is mislukt.');
    }

    public function detachGvlForm(Request $request, string $id, int $gvlFormRecordId): JsonResponse
    {
        $gvlForm = AnamnesisGvlForm::findOrFail($gvlFormRecordId);

        if ($gvlForm->anamnesis_id !== $id) {
            return response()->json(['message' => 'Formulier behoort niet tot deze anamnesis.'], 403);
        }

        return $this->detachResponse($gvlForm);
    }

    /**
     * Trekt een (deels) ingevuld formulier in; de antwoorden blijven bewaard.
     */
    public function withdrawGvlForm(string $id, int $gvlFormRecordId): JsonResponse
    {
        $gvlForm = AnamnesisGvlForm::findOrFail($gvlFormRecordId);

        if ($gvlForm->anamnesis_id !== $id) {
            return response()->json(['message' => 'Formulier behoort niet tot deze anamnesis.'], 403);
        }

        try {
            $this->gvlForms->withdraw($gvlForm);
        } catch (GvlFormNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            Log::error('AnamnesisController@withdrawGvlForm failed', [
                'gvl_form_record_id' => $gvlForm->id,
                'error'              => $e->getMessage(),
            ]);

            return response()->json(['message' => $e->getMessage()], 502);
        }

        return response()->json(['message' => 'Formulier is ingetrokken.']);
    }

    /**
     * Wijzigt of wist "Invullen vóór" van een open formulier. Een gekozen datum eindigt om 23:59 lokale tijd.
     */
    public function updateGvlFormDeadline(UpdateGvlFormDeadlineRequest $request, FormDeadline $deadlines, string $id, int $gvlFormRecordId): JsonResponse
    {
        $gvlForm = AnamnesisGvlForm::where('anamnesis_id', $id)->findOrFail($gvlFormRecordId);
        $date = $request->validated('deadline');

        try {
            $gvlForm = $this->gvlForms->updateDeadline($gvlForm, $id, $date === null ? null : $deadlines->endOfLocalDay($date));
        } catch (GvlFormNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['deadline' => [$e->getMessage()]]], 422);
        }

        return response()->json([
            'message' => $gvlForm->deadline_at ? 'Uiterste invuldatum is opgeslagen.' : 'Uiterste invuldatum is gewist.',
            'data'    => [
                'deadline'   => $gvlForm->deadline_at?->format('Y-m-d'),
                'is_expired' => $deadlines->isExpired($gvlForm),
            ],
        ]);
    }

    public function cleanUpForLead(string $personId, string $leadId): void
    {
        $anamnesis = Anamnesis::where('person_id', $personId)
            ->where('lead_id', $leadId)
            ->first();

        if (! $anamnesis) {
            return;
        }

        // Alleen lege formulieren verdwijnen; wat de patient (deels) invulde blijft staan.
        try {
            $this->gvlForms->releaseNewForms($anamnesis, 'lead of sales verloren');
        } catch (Exception $e) {
            Log::warning('AnamnesisController@cleanUpForLead: leeg formulier niet verwijderd', [
                'anamnesis_id' => $anamnesis->id,
                'error'        => $e->getMessage(),
            ]);
        }
    }

    public function getGvlFormStatus(string $anamnesisId, int $gvlFormRecordId): JsonResponse
    {
        $gvlForm = AnamnesisGvlForm::findOrFail($gvlFormRecordId);

        if ($gvlForm->anamnesis_id !== $anamnesisId) {
            return response()->json(['message' => 'Formulier behoort niet tot deze anamnesis.'], 403);
        }

        return response()->json([
            'data' => [
                'status' => $gvlForm->gvl_form_status?->value,
            ],
        ]);
    }

    public function syncLatestWithOlder(string $personId)
    {
        $lastAnamnesis = $this->lastAnamnesisByPersonId($personId);
        if (is_null($lastAnamnesis)) {
            abort(404, 'Geen anamnese gevonden voor deze persoon.');
        }
        $olderAnamnises = Anamnesis::where('id', '!=', $lastAnamnesis->id)
            ->where('person_id', $personId)
            ->where('deleted', 0)
            ->orderBy('created_at', 'desc')
            ->with('lead')
            ->get();

        $matchBreakdown = $this->buildAnamnesisMatchBreakdown($lastAnamnesis, $olderAnamnises);

        $bestMatch = collect($matchBreakdown)->sortByDesc('percentage')->first();

        $anamnesis = $lastAnamnesis;
        $person = $lastAnamnesis->person;
        $entityUrl = $this->entityViewUrlForAnamnesis($lastAnamnesis);

        return view(
            'adminc::leads.sync-anamnesis',
            [
                'anamnesis'       => $anamnesis,
                'matchBreakdown'  => $matchBreakdown,
                'bestMatch'       => $bestMatch,
                'entityUrl'       => $entityUrl,
                'olderAnamnises'  => $olderAnamnises,
                'person'          => $person,
            ]
        );
    }

    /**
     * @throws Exception if no anamnesis found for person
     */
    public function storeSyncLatestWithOlder(Request $request, string $personId)
    {
        $anamnesis = $this->lastAnamnesisByPersonId($personId);
        if (is_null($anamnesis)) {
            throw new Exception('Geen anamnese gevonden voor deze persoon.'.$personId);
        }
        $data = $request->validate([
            'choice'   => 'required|array',
            'choice.*' => 'required|string', // 'current' or anamnesis id
        ]);

        $updates = [];
        // Get all referenced older anamneses in one query
        $referencedIds = array_unique(array_filter(array_values($data['choice']), fn ($v) => $v !== 'current'));

        if (! empty($referencedIds)) {
            $olderAnamnises = Anamnesis::whereIn('id', $referencedIds)->get()->keyBy('id');

            foreach ($data['choice'] as $field => $choice) {
                if ($choice === 'current') {
                    continue;
                }

                if (isset($olderAnamnises[$choice])) {
                    $olderAnamnesis = $olderAnamnises[$choice];
                    // Verify the field exists on the model to avoid errors
                    if (array_key_exists($field, $olderAnamnesis->getAttributes())) {
                        $updates[$field] = $olderAnamnesis->$field;
                    }
                }
            }
        }

        if (! empty($updates)) {
            $anamnesis->update($updates);
            session()->flash('success', 'Anamnesis is bijgewerkt met gegevens van oudere anamnese(s).');
        } else {
            session()->flash('info', 'Geen wijzigingen doorgevoerd.');
        }

        $entityUrl = $this->entityViewUrlForAnamnesis($anamnesis);

        if ($request->wantsJson()) {
            $resolvedReturnUrl = $this->resolveReturnUrl();

            return response()->json([
                'message'      => 'Anamnesis succesvol bijgewerkt.',
                'redirect_url' => $resolvedReturnUrl ?: $entityUrl,
            ]);
        }

        $resolvedReturnUrl = $this->resolveReturnUrl();

        $target = $resolvedReturnUrl ?: $entityUrl;

        return ($target ? redirect($target) : redirect()->back())
            ->with('success', 'Anamnesis succesvol bijgewerkt.');
    }

    /**
     * Create an override anamnesis at the order or sales level.
     * Copies data from the source (inherited) anamnesis if provided.
     */
    public function override(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_id'             => 'nullable|integer|exists:orders,id',
            'sales_id'             => 'nullable|integer|exists:salesleads,id',
            'person_id'            => 'required|integer|exists:persons,id',
            'source_anamnesis_id'  => 'nullable|string|exists:anamnesis,id',
        ]);

        if (empty($data['order_id']) && empty($data['sales_id'])) {
            return back()->with('error', 'Order ID of Sales ID is verplicht.');
        }

        $personId = (int) $data['person_id'];

        $lookupKey = ! empty($data['order_id'])
            ? ['order_id' => (int) $data['order_id'], 'person_id' => $personId]
            : ['sales_id' => (int) $data['sales_id'], 'person_id' => $personId];

        $existing = Anamnesis::where($lookupKey)->first();
        if ($existing) {
            return back()->with('warning', 'Er bestaat al een anamnese op dit niveau voor deze persoon.');
        }

        $copyFields = [];
        if (! empty($data['source_anamnesis_id'])) {
            $source = Anamnesis::find($data['source_anamnesis_id']);
            if ($source) {
                $excludeFields = ['id', 'lead_id', 'sales_id', 'order_id', 'person_id', 'created_at', 'updated_at', 'created_by', 'updated_by', 'gvl_form_id', 'gvl_form_status', 'gvl_form_type'];
                $copyFields = collect($source->attributesToArray())
                    ->except($excludeFields)
                    ->toArray();
            }
        }

        $createData = array_merge($copyFields, $lookupKey, [
            'id'         => (string) Str::uuid(),
            'name'       => 'Anamnese (kopie) voor '.Person::findOrFail($personId)->name,
            'created_by' => auth()->id() ?? 1,
            'updated_by' => auth()->id() ?? 1,
        ]);

        Anamnesis::create($createData);

        return $this->redirectWithReturnUrl('admin.leads.view', [], 'success', 'Anamnese overgenomen.');
    }

    /**
     * Revert (delete) an override anamnesis at the order or sales level.
     * Falls back to the inherited anamnesis from the parent level.
     */
    public function revertOverride(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'order_id'  => 'nullable|integer|exists:orders,id',
            'sales_id'  => 'nullable|integer|exists:salesleads,id',
            'person_id' => 'required|integer|exists:persons,id',
        ]);

        if (empty($data['order_id']) && empty($data['sales_id'])) {
            return back()->with('error', 'Order ID of Sales ID is verplicht.');
        }

        $personId = (int) $data['person_id'];

        $lookupKey = ! empty($data['order_id'])
            ? ['order_id' => (int) $data['order_id'], 'person_id' => $personId]
            : ['sales_id' => (int) $data['sales_id'], 'person_id' => $personId];

        $anamnesis = Anamnesis::where($lookupKey)->first();

        if (! $anamnesis) {
            return $this->redirectWithReturnUrl('admin.leads.view', [], 'warning', 'Geen eigen anamnese gevonden om terug te zetten.');
        }

        if ($reason = $anamnesis->revertBlockReason()) {
            return $this->redirectWithReturnUrl('admin.leads.view', [], 'warning', $reason);
        }

        $anamnesis->delete();

        return $this->redirectWithReturnUrl('admin.leads.view', [], 'success', 'Eigen anamnese verwijderd. De anamnese van het bovenliggende niveau wordt nu weer gebruikt.');
    }

    public function mapFormTypeFromDepartment(?Department $department): string
    {
        return $department && $department->isHernia() ? FormType::HerniaNarcoseForm->value : FormType::PrivateScan->value;
    }

    private function resolveFormType(Anamnesis $anamnesis, ?string $override): FormType
    {
        return ($override ? FormType::tryFrom($override) : null)
            ?? FormType::from($this->mapFormTypeFromDepartment($this->anamnesisOrderResolver->resolveFormDepartment($anamnesis)));
    }

    private function detachResponse(AnamnesisGvlForm $gvlForm): JsonResponse
    {
        try {
            $this->gvlForms->detach($gvlForm);

            return response()->json(['message' => 'Formulier is verwijderd.']);
        } catch (GvlFormNotAllowedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Exception $e) {
            Log::error('AnamnesisController@detachGvlForm failed', [
                'gvl_form_record_id' => $gvlForm->id,
                'error'              => $e->getMessage(),
            ]);

            // De status van de Forms-app doorgeven als die er een gaf.
            $status = $e->getCode();

            return response()->json([
                'message' => $status ? $e->getMessage() : 'GVL formulier verwijderen is mislukt: '.$e->getMessage(),
            ], is_int($status) && $status >= 400 && $status < 600 ? $status : 500);
        }
    }

    private function entityViewUrlForAnamnesis(Anamnesis $anamnesis): ?string
    {
        if ($anamnesis->order_id) {
            return route('admin.orders.view', $anamnesis->order_id).'#anamnese';
        }

        if ($anamnesis->sales_id) {
            return route('admin.sales-leads.view', $anamnesis->sales_id).'#anamnese';
        }

        if ($anamnesis->lead_id) {
            return LeadReference::viewUrl((int) $anamnesis->lead_id, '#anamnese');
        }

        return null;
    }

    // todo move to repro
    private function lastAnamnesisByPersonId(string $personId): ?Anamnesis
    {
        return Anamnesis::with(['lead', 'person'])
            ->where('person_id', $personId)
            ->orderBy('created_at', 'desc')
            ->first();

    }

    /**
     * Vergelijk huidige Anamnesis met meerdere oudere Anamneses.
     *
     * @return array<string, array{
     *     percentage: float,
     *     total_fields: int,
     *     matching_fields: int,
     *     field_differences: array<string, array{
     *         label: string,
     *         new_value: null|string,
     *         old_value: null|string,
     *         type: string
     *     }>
     * }>
     */
    private function buildAnamnesisMatchBreakdown(Anamnesis $anamnesis, Collection $olderAnamnese): array
    {
        $comparableFields = Anamnesis::getFieldsToCompare();
        $results = [];

        foreach ($olderAnamnese as $oldAnamnesis) {
            $totalFields = 0;
            $matchingFields = 0;
            $fieldDifferences = [];

            foreach ($comparableFields as $field => $labelKey) {
                $label = __($labelKey);
                $newValue = $anamnesis->$field ?? '';
                $oldValue = $oldAnamnesis->$field ?? null;

                $totalFields++;
                $isMatch = $this->valuesMatch($newValue, $oldValue, $field, 'anamnesis');

                if ($isMatch) {
                    $matchingFields++;
                } else {
                    $fieldDifferences[$field] = [
                        'label'     => $label,
                        'new_value' => $this->formatValueForDisplay($newValue, $field),
                        'old_value' => $this->formatValueForDisplay($oldValue, $field),
                        'type'      => $this->getFieldType($field, $oldValue, $newValue),
                    ];
                }
            }
            $percentage = $totalFields > 0 ? ($matchingFields / $totalFields) * 100 : 0;
            $resultKey = $oldAnamnesis->id;

            $results[$resultKey] = [
                'percentage'        => round($percentage, 1),
                'total_fields'      => $totalFields,
                'matching_fields'   => $matchingFields,
                'field_differences' => $fieldDifferences,
            ];
        }

        return $results;
    }

    /**
     * Check if two values match for comparison.
     */
    private function valuesMatch($leadValue, $personValue, $field, string $perspective = 'generic'): bool
    {
        // Handle regular string fields
        $leadNormalized = self::normalizeValue($leadValue);
        $personNormalized = self::normalizeValue($personValue);

        return $leadNormalized === $personNormalized;
    }
}
