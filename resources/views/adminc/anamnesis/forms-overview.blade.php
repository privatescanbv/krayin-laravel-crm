@props([
    'entity',
    'entityType',
    'person',
    'effectiveAnamnesis' => null,
    'personHasPortalAccount' => false,
    'showDiagnosisAttach' => false,
    'salesLead' => null,
    'returnUrl' => null,
    'overview' => null,
    'reuseCandidates' => null,
])
@php
    use App\Enums\FormType;
    use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;
    use App\Services\Anamnesis\AnamnesisGvlFormReuseService;
    use App\Services\Anamnesis\GvlFormService;

    $builder = app(AnamnesisFormsOverviewBuilder::class);
    $overview ??= $builder->buildForPerson($entity, $person, $entityType);
    $contextType = $overview['context']['type'];
    $activeForms = $overview['active_forms'];
    $inactiveForms = $overview['inactive_forms'];
    $formCount = $overview['form_count'];
    $duplicateWarnings = $overview['duplicate_warnings'];

    $returnUrl = $returnUrl ?: strtok(url()->current(), '#') . '#anamnese';
    $defaultFormType = $effectiveAnamnesis
        ? FormType::defaultForAnamnesis($effectiveAnamnesis)->value
        : FormType::PrivateScan->value;

    $levelLabels = ['lead' => 'Lead', 'sales' => 'Sales', 'order' => 'Order'];
    $overviewId = 'forms-overview-' . $person->id . '-' . $entityType . '-' . $entity->id;

    $attachAnamnesisId = $effectiveAnamnesis?->id;
    $activeTypeValues = collect($activeForms)->merge($inactiveForms)->pluck('type_value');

    $missingDiagnosisTypes = $showDiagnosisAttach && $salesLead
        ? collect(FormType::diagnosisCases())->filter(fn (FormType $t) => ! $activeTypeValues->contains($t->value))
        : collect();

    $gvlFormService = app(GvlFormService::class);

    // Alleen typen die nog mogen staan in de keuzelijst; de rest krijgt een reden.
    $gvlOptions = $attachAnamnesisId && $personHasPortalAccount
        ? $gvlFormService->typeOptions($effectiveAnamnesis, FormType::manualCases())
        : ['allowed' => [], 'blocked' => []];

    $diagnosisOptions = ['allowed' => [], 'blocked' => []];
    if ($showDiagnosisAttach && $salesLead && $personHasPortalAccount && $missingDiagnosisTypes->isNotEmpty()) {
        $salesTargetAnamnesis = \App\Models\Anamnesis::query()
            ->where('sales_id', $salesLead->id)
            ->where('person_id', $person->id)
            ->first() ?? new \App\Models\Anamnesis([
                'sales_id' => $salesLead->id,
                'person_id' => $person->id,
            ]);
        $diagnosisOptions = $gvlFormService->typeOptions($salesTargetAnamnesis, $missingDiagnosisTypes);
    }

    $reuseTargetLabel = match ($entityType) {
        'order' => 'deze order',
        'sales' => 'deze sale',
        default => 'deze lead',
    };
    $reuseCandidates ??= $effectiveAnamnesis
        ? app(AnamnesisGvlFormReuseService::class)->candidatesForAnamnesis($effectiveAnamnesis)
        : [];

    $allowedValues = collect($gvlOptions['allowed'])->merge($diagnosisOptions['allowed'])->map->value;

    // Een regel per formuliertype: wat er is, en anders wat je kunt doen.
    $rows = collect(FormType::manualCases())->merge($missingDiagnosisTypes)
        ->map(function (FormType $type) use ($activeForms, $reuseCandidates, $allowedValues, $diagnosisOptions, $effectiveAnamnesis, $gvlFormService, $reuseTargetLabel, $attachAnamnesisId, $personHasPortalAccount) {
            $form = collect($activeForms)->firstWhere('type_value', $type->value);
            $row = ['type' => $type, 'form' => $form, 'notes' => [], 'actions' => []];
            $attach = ['action' => 'attach', 'label' => $type->isDiagnosisForm() ? 'Klaarzetten' : 'Nieuwe vragenlijst'];

            if ($form === null && $effectiveAnamnesis && $type->isGvlForm()) {
                if ($open = $gvlFormService->openElsewhere($effectiveAnamnesis, $type)) {
                    $isNew = in_array($open->gvl_form_status?->value, [null, 'new'], true);
                    $label = $gvlFormService->entityLabel($open->anamnesis);
                    $url = $gvlFormService->entityUrl($open->anamnesis);
                    $builder = app(\App\Services\Anamnesis\AnamnesisFormsOverviewBuilder::class);
                    $status = $open->gvl_form_status?->value ?? 'new';
                    $row['status'] = [
                        'label'      => $builder->statusLabel($status),
                        'color'      => $builder->statusColor($status),
                        'created_at' => $open->created_at?->format('d-m-Y H:i'),
                    ];
                    $row['notes'][] = [
                        'before' => $isNew ? 'Staat klaar bij' : 'Wordt ingevuld bij',
                        'label'  => $label,
                        'url'    => $url,
                        'after'  => ($isNew ? ', nog niet ingevuld.' : '.').($url ? '' : ' De patiënt ziet hem nog wel.'),
                    ];
                    if ($isNew && $personHasPortalAccount) {
                        $row['actions'][] = [
                            'action'  => 'move',
                            'label'   => 'Verplaats hierheen',
                            'title'   => "Van deze vragenlijst kan er per patiënt maar één open staan. Hoort die bij {$reuseTargetLabel}, bijvoorbeeld omdat {$label} niet doorgaat, verplaats hem dan: de patiënt vult hem in voor {$reuseTargetLabel}.",
                            'url'     => route('admin.anamnesis.gvl-form.move', $attachAnamnesisId),
                            'source'  => $open->id,
                            'confirm' => "{$type->label()} van {$label} naar {$reuseTargetLabel} verplaatsen? Daar verdwijnt het formulier.",
                        ];
                    }
                    // Verwijderde lead/sales/order: het lege formulier mag daar niet blijven staan.
                    if ($isNew && $url === null) {
                        $row['actions'][] = [
                            'action'  => 'detach',
                            'label'   => 'Verwijderen',
                            'title'   => 'Haalt deze vragenlijst ook uit het patiëntportaal.',
                            'url'     => route('admin.anamnesis.gvl-form.detach', [$open->anamnesis_id, $open->id]),
                            'source'  => $open->id,
                            'confirm' => "{$type->label()} van {$label} verwijderen? De patiënt ziet de vragenlijst dan niet meer.",
                        ];
                    }
                }

                if ($candidate = collect($reuseCandidates)->firstWhere('type_value', $type->value)) {
                    $row['notes'][] = [
                        'before' => "Op {$candidate['completed_on']} ingevuld bij",
                        'label'  => $candidate['source_label'],
                        'url'    => $candidate['source_url'],
                        'after'  => '.',
                    ];
                    $row['actions'][] = [
                        'action'  => 'reuse',
                        'label'   => 'Gebruik ook hier',
                        'title'   => "Neemt de voltooide vragenlijst van {$candidate['source_label']} ook over op {$reuseTargetLabel}. Doe dit als die antwoorden hier nog gelden; de patiënt hoeft niets opnieuw in te vullen.",
                        'url'     => route('admin.anamnesis.gvl-form.reuse', $attachAnamnesisId),
                        'source'  => $candidate['id'],
                        'confirm' => $candidate['age_warning'],
                    ];
                }
            }

            if ($allowedValues->contains($type->value)) {
                $row['actions'][] = $attach;
            } elseif ($form === null && $row['notes'] === [] && isset($diagnosisOptions['blocked'][$type->value])) {
                $row['notes'][] = ['before' => $diagnosisOptions['blocked'][$type->value], 'label' => null, 'url' => null, 'after' => ''];
            }

            return $row;
        });

    $otherForms = collect($activeForms)->whereNotIn('type_value', $rows->map(fn (array $row) => $row['type']->value));

    $diagnosisAttachConfig = [];
    foreach ($diagnosisOptions['allowed'] as $formType) {
        $diagnosisAttachConfig[$formType->value] = ['label' => $formType->label()];
    }
@endphp

<div
    id="{{ $overviewId }}"
    class="forms-overview space-y-2"
    data-context="{{ $contextType }}"
    @if ($diagnosisAttachConfig !== [])
        data-diagnosis-attach-url="{{ route('admin.anamnesis.diagnosis-form.attach') }}"
        data-diagnosis-sales-id="{{ $salesLead->id }}"
        data-diagnosis-person-id="{{ $person->id }}"
        data-diagnosis-return-url="{{ $returnUrl }}"
        data-diagnosis-config='@json($diagnosisAttachConfig)'
    @endif
>
    <h4 class="text-sm font-semibold text-gray-900 dark:text-white">
        Vragenlijsten{{ $formCount > 0 ? " ({$formCount})" : '' }}
    </h4>

    @if (! empty($duplicateWarnings))
        <div class="rounded-md border border-amber-200 bg-amber-50 px-2.5 py-1.5 text-xs text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
            @foreach ($duplicateWarnings as $warning)
                <p>
                    {{ $warning['type_label'] }} staat ook open op
                    {{ collect($warning['levels'])->map(fn ($l) => $levelLabels[$l] ?? $l)->join(', ') }}.
                </p>
            @endforeach
        </div>
    @endif

    @unless ($personHasPortalAccount)
        <p class="text-xs text-amber-600 dark:text-amber-500">
            Maak eerst een patiëntportaal account aan om formulieren te koppelen.
        </p>
    @endunless

    <div class="space-y-1">
        @foreach ($rows as $row)
            @if ($row['form'])
                @include('adminc.anamnesis.partials.forms-overview-row', ['form' => $row['form'], 'effectiveAnamnesisId' => $attachAnamnesisId, 'actions' => $row['actions']])
            @else
                <div class="forms-overview-row flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border border-gray-200 bg-white px-2.5 py-1.5 text-sm dark:border-gray-700 dark:bg-gray-900">
                    <span class="w-20 shrink-0 font-medium text-gray-800 dark:text-gray-100">{{ $row['type']->label() }}</span>
                    @isset($row['status'])
                        <span class="{{ $row['status']['color'] }} text-xs font-medium">{{ $row['status']['label'] }}</span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">aangemaakt {{ $row['status']['created_at'] ?? '—' }}</span>
                    @endisset
                    <span class="min-w-[12rem] flex-1 text-xs text-gray-600 dark:text-gray-400">
                        @forelse ($row['notes'] as $note)
                            <span class="block">
                                {{ $note['before'] }}
                                @if ($note['url'])
                                    <a href="{{ $note['url'] }}" class="font-medium underline hover:no-underline" v-pre>{{ $note['label'] }}</a>{{ $note['after'] }}
                                @elseif ($note['label'])
                                    <span v-pre>{{ $note['label'] }}</span>{{ $note['after'] }}
                                @endif
                            </span>
                        @empty
                            Nog niet toegevoegd.
                        @endforelse
                    </span>
                    @include('adminc.anamnesis.partials.forms-overview-actions', ['actions' => $row['actions'], 'type' => $row['type']])
                </div>
            @endif
        @endforeach

        @foreach ($otherForms as $form)
            @include('adminc.anamnesis.partials.forms-overview-row', ['form' => $form, 'effectiveAnamnesisId' => $attachAnamnesisId])
        @endforeach
    </div>

        @if ($inactiveForms !== [])
            <details class="group">
                <summary class="cursor-pointer list-none text-xs font-medium text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200">
                    <span class="inline-flex items-center gap-1">
                        <span class="icon-down-arrow text-[10px] transition-transform group-open:rotate-180"></span>
                        Oudere formulieren ({{ count($inactiveForms) }})
                    </span>
                </summary>
                <div class="mt-1 space-y-1 overflow-x-auto">
                    @foreach ($inactiveForms as $form)
                        @include('adminc.anamnesis.partials.forms-overview-row', ['form' => $form, 'muted' => true, 'effectiveAnamnesisId' => $attachAnamnesisId])
                    @endforeach
                </div>
            </details>
        @endif
</div>

@pushOnce('scripts', 'forms-overview')
<script type="module">
    const flash = (type, msg) => {
        const emitter = window.app?.config?.globalProperties?.$emitter || window.app?.$emitter;
        emitter?.emit('add-flash', { type, message: msg });
    };

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';

    const parseJsonDataset = (value) => {
        if (! value) return {};
        try {
            return JSON.parse(value);
        } catch {
            return {};
        }
    };

    const isDiagnosisFormType = (overview, formType) => formType in parseJsonDataset(overview.dataset.diagnosisConfig);

    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.forms-overview-action');
        if (! btn || btn.disabled) return;

        const { action } = btn.dataset;
        const overview = btn.closest('.forms-overview');
        const { formType } = btn.dataset;

        btn.disabled = true;
        const originalText = btn.textContent;
        btn.textContent = 'Bezig...';

        const resetButton = () => {
            btn.disabled = false;
            btn.textContent = originalText;
        };

        const doGvlAttach = async (url) => {
            const payload = {};
            if (formType) {
                payload.form_type = formType;
            }

            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': csrf(),
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });

            const data = await res.json().catch(() => ({}));

            if (res.ok) {
                flash('success', data.message || 'Formulier gekoppeld.');
                setTimeout(() => location.reload(), 400);
                return true;
            }

            flash('error', data.message || 'Actie mislukt');
            return false;
        };

        const doDiagnosisAttach = async () => {
            const config = parseJsonDataset(overview.dataset.diagnosisConfig)[formType] ?? {};

            if (! window.confirm(`Er wordt een ${config.label ?? 'diagnoseformulier'} klaargezet in het patiëntenportaal voor deze patiënt.`)) {
                return false;
            }

            const body = new FormData();
            body.append('_token', csrf());
            body.append('sales_id', overview.dataset.diagnosisSalesId);
            body.append('person_id', overview.dataset.diagnosisPersonId);
            body.append('form_type', formType);
            body.append('return_url', overview.dataset.diagnosisReturnUrl);

            const res = await fetch(overview.dataset.diagnosisAttachUrl, {
                method: 'POST',
                body,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (res.ok || res.redirected) {
                location.reload();
                return true;
            }

            flash('error', 'Diagnoseformulier klaarzetten is mislukt');
            return false;
        };

        try {
            if (action === 'attach') {
                let ok = false;

                if (isDiagnosisFormType(overview, formType)) {
                    ok = await doDiagnosisAttach();
                } else {
                    ok = await doGvlAttach(btn.dataset.url);
                }

                if (! ok) {
                    resetButton();
                }
                return;
            }

            if (action === 'reuse' || action === 'move') {
                const confirmMsg = btn.dataset.confirm;
                if (confirmMsg && ! window.confirm(confirmMsg)) {
                    resetButton();
                    return;
                }

                const res = await fetch(btn.dataset.url, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf(),
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        source_gvl_form_record_id: Number(btn.dataset.sourceId),
                    }),
                });

                const data = await res.json().catch(() => ({}));

                if (res.ok) {
                    flash('success', data.message || 'Formulier gekoppeld.');
                    setTimeout(() => location.reload(), 400);
                    return;
                }

                flash('error', data.message || 'Actie mislukt');
                resetButton();
                return;
            }

            if (action === 'detach' || action === 'withdraw') {
                const confirmMsg = btn.dataset.confirm;
                if (confirmMsg && ! window.confirm(confirmMsg)) {
                    resetButton();
                    return;
                }

                const res = await fetch(btn.dataset.url, {
                    method: action === 'detach' ? 'DELETE' : 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf(),
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                const data = await res.json().catch(() => ({}));

                if (res.ok) {
                    flash('success', data.message || (action === 'detach' ? 'Formulier verwijderd.' : 'Formulier ingetrokken.'));
                    setTimeout(() => location.reload(), 400);
                    return;
                }

                flash('error', data.message || 'Actie mislukt');
            }
        } catch (err) {
            flash('error', err.message || 'Er is een fout opgetreden.');
        }

        resetButton();
    });
</script>
@endPushOnce
