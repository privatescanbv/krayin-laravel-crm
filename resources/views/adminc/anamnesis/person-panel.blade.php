@props([
    'entity',
    'entityType',
    'person',
    'overview',
    'returnUrl',
    'anamnesis' => null,
    'open' => false,
    'actions' => null,
    'title' => null,
    'titleUrl' => null,
    'diagnosisSalesLead' => null,
])
@php
    use App\Services\Anamnesis\AnamnesisComparison;
    use App\Services\Anamnesis\AnamnesisGvlFormReuseService;
    use App\Support\LeadReference;
    use Illuminate\Support\Str;

    $findings = $anamnesis?->findings() ?? [];
    // Ingevuld = door de medewerker vastgelegd en bevestigd met een voltooide vragenlijst.
    $isConfirmed = $anamnesis?->isFilledIn() && $anamnesis->isConfirmedByGvl();
    $emptyLabel = match (true) {
        ! $anamnesis  => 'Geen anamnese',
        $isConfirmed  => 'Geen verschillen gevonden.',
        default       => 'Anamnese niet ingevuld',
    };
    $emptyClass = $anamnesis && ! $isConfirmed ? 'text-amber-700 dark:text-amber-400' : 'text-gray-500 dark:text-gray-400';
    $vitals = collect([
        $anamnesis?->height ? $anamnesis->height.' cm' : null,
        $anamnesis?->weight ? $anamnesis->weight.' kg' : null,
    ])->filter()->join(' · ');
    $comment = trim((string) $anamnesis?->comment_clinic);
    $reuseCandidates = $anamnesis
        ? app(AnamnesisGvlFormReuseService::class)->candidatesForAnamnesis($anamnesis)
        : [];
    $olderFormCount = count($overview['inactive_forms']);
    $comparison = app(AnamnesisComparison::class)->forForms($anamnesis, $overview['active_forms']);
    $differences = collect($comparison['rows'])->where('differs', true)->pluck('label');

    $source = $anamnesis?->source_level;
    $sourceEntity = match ($source) {
        'order' => ['name' => $anamnesis->order?->title ?: $anamnesis->order?->name, 'url' => route('admin.orders.view', $anamnesis->order_id).'#anamnese'],
        'sales' => ['name' => $anamnesis->sales?->name, 'url' => route('admin.sales-leads.view', $anamnesis->sales_id).'#anamnese'],
        'lead'  => $anamnesis->lead_id && LeadReference::isViewable((int) $anamnesis->lead_id)
            ? LeadReference::presentation((int) $anamnesis->lead_id, '#anamnese')
            : null,
        default => null,
    };
@endphp

<details class="group/person" @if ($open) open @endif>
    <summary class="cursor-pointer list-none px-4 py-3 hover:bg-gray-50 dark:hover:bg-gray-800/50">
        <div class="flex flex-wrap items-baseline justify-between gap-x-3">
            <span class="flex items-center gap-2 text-base font-semibold text-gray-900 dark:text-white">
                <span
                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-gray-300 bg-white text-gray-600 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-300"
                    aria-hidden="true">
                    <span class="icon-down-arrow inline-block -rotate-90 text-lg group-open/person:rotate-0"></span>
                </span>
                <span v-pre>{{ $title ?? $person->name }}</span>
                @if ($titleUrl)
                    @php
                        $entityViewLabel = match ($entityType) {
                            'order' => 'order',
                            'sales' => 'sales',
                            default => 'lead',
                        };
                    @endphp
                    <a href="{{ $titleUrl }}" class="icon-eye text-xl text-gray-500 hover:text-activity-note-text dark:text-gray-400"
                       title="Bekijk {{ $entityViewLabel }}" aria-label="Bekijk {{ $entityViewLabel }}"></a>
                @endif
            </span>
            <span class="text-sm text-gray-500 dark:text-gray-400">{{ $vitals }}</span>
        </div>

        {{-- Samenvatting: alleen dichtgeklapt, uitgeklapt staat alles hieronder. --}}
        <div class="mt-1 space-y-1 pl-9 text-sm group-open/person:hidden">
            @if ($findings !== [])
                <div class="flex flex-wrap gap-x-3 font-medium text-red-700 dark:text-red-400">
                    @foreach ($findings as ['label' => $label, 'note' => $note])
                        @if ($note !== '')
                            <span class="underline decoration-dotted underline-offset-2"
                                  v-tooltip='@json($note)'>{{ $label }}</span>
                        @else
                            <span>{{ $label }}</span>
                        @endif
                    @endforeach
                </div>
            @else
                <div class="{{ $emptyClass }}">{{ $emptyLabel }}</div>
            @endif

            @if ($comment !== '')
                <div class="truncate text-gray-500 dark:text-gray-400"
                     v-pre>{{ Str::limit(Str::squish($comment), 160) }}</div>
            @endif

            @if ($differences->isNotEmpty())
                <div class="font-medium text-amber-700 dark:text-amber-400">⚠
                    Verschil: {{ $differences->join(', ') }}</div>
            @endif

            <div class="flex flex-wrap gap-x-4 gap-y-1 text-xs font-medium">
                @forelse ($overview['active_forms'] as $form)
                    @if ($form['status'] === 'completed')
                        <span
                            class="text-green-700 dark:text-green-400">✓ {{ $form['type_label'] }} voltooid {{ Str::substr((string) $form['completed_at'], 0, 10) }}</span>
                    @else
                        <span
                            class="text-amber-700 dark:text-amber-400">○ {{ $form['type_label'] }} {{ Str::lower($form['status_label']) }}</span>
                    @endif
                @empty
                    <span class="text-gray-500 dark:text-gray-400">Geen vragenlijst</span>
                @endforelse
                @if ($olderFormCount > 0)
                    <span class="text-gray-500 dark:text-gray-400">+{{ $olderFormCount }} ouder</span>
                @endif
                @if ($overview['duplicate_warnings'] !== [])
                    <span class="text-amber-700 dark:text-amber-400">⚠ Dubbel formulier</span>
                @endif
                @if ($reuseCandidates !== [])
                    <span class="text-activity-note-text">Formulier over te nemen</span>
                @endif
            </div>
        </div>
    </summary>

    <div class="space-y-4 px-4 pb-4 text-sm xl:pl-[3.25rem] text-gray-700 dark:text-gray-300">
        {{-- Acties rechtsboven, zoals op Algemeen / Checks. --}}
        @if ($anamnesis || $actions)
            <div class="flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-gray-100 pb-3 dark:border-gray-700">
                <p class="text-xs text-gray-500 dark:text-gray-400">
                    @if ($anamnesis)
                        @if ($source === $entityType)
                            {{ $entityType === 'lead' ? 'Van deze lead' : 'Alleen deze '.$entityType }}
                        @elseif ($sourceEntity)
                            Uit {{ $source }}
                            @if (! empty($sourceEntity['url']))
                                <a href="{{ $sourceEntity['url'] }}" class="hover:underline"
                                   v-pre>{{ $sourceEntity['name'] }}</a>
                            @else
                                <span class="italic text-amber-800 dark:text-amber-300" v-pre>{{ $sourceEntity['name'] }}</span>
                            @endif
                        @endif
                        · gewijzigd {{ $anamnesis->updated_at?->format('d-m-Y H:i') ?? '-' }}
                    @endif
                </p>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    @if ($anamnesis)
                        <a href="{{ route('admin.anamnesis.edit', ['id' => $anamnesis->id, 'return_url' => $returnUrl]) }}"
                           class="secondary-button flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text">
                            <span class="icon-edit text-sm" aria-hidden="true"></span>
                            Bewerken
                        </a>
                        <a href="{{ route('admin.leads.sync-anamnesis-to-older-update', ['personId' => $person->id, 'return_url' => $returnUrl]) }}"
                           class="secondary-button border text-xs hover:border-neutral-text hover:text-neutral-text"
                           v-tooltip="'Vergelijk de nieuwste anamnese van deze persoon met oudere anamneses en kies per veld welke waarde je wilt gebruiken. Er verandert niets totdat je opslaat.'">
                            Synchroniseer met oudere Anamneses
                        </a>
                    @endif
                    {{ $actions }}
                </div>
            </div>
        @endif

        @if ($comparison['awaiting'])
            <p class="text-xs text-gray-500 dark:text-gray-400">Antwoorden van een voltooid formulier zijn nog niet
                opgehaald.</p>
        @endif

        @if ($comparison['columns'] !== [])
            @unless ($isConfirmed)
                <p class="{{ $emptyClass }}">Anamnese is niet ingevuld.</p>
            @endunless
            <x-adminc::anamnesis.comparison :comparison="$comparison" :anamnesisDate="$anamnesis?->updated_at"/>
        @elseif ($findings !== [])
            <dl class="space-y-1">
                @foreach ($findings as ['label' => $label, 'note' => $note])
                    <div class="flex flex-wrap gap-x-3">
                        <dt class="w-44 shrink-0 font-medium text-red-700 dark:text-red-400">{{ $label }}</dt>
                        <dd class="min-w-[12rem] flex-1 whitespace-pre-line" v-pre>{{ $note !== '' ? $note : '—' }}</dd>
                    </div>
                @endforeach
            </dl>
        @else
            <p class="{{ $emptyClass }}">{{ $emptyLabel }}</p>
        @endif

        @if ($comment !== '')
            <div>
                <p class="font-medium text-gray-900 dark:text-white">Opmerking voor kliniek</p>
                <p class="whitespace-pre-line break-words" v-pre>{{ $comment }}</p>
            </div>
        @endif

        <x-adminc::anamnesis.forms-overview
            :entity="$entity"
            :entityType="$entityType"
            :person="$person"
            :effectiveAnamnesis="$anamnesis"
            :personHasPortalAccount="!empty($person->keycloak_user_id)"
            :showDiagnosisAttach="$diagnosisSalesLead !== null"
            :salesLead="$diagnosisSalesLead"
            :returnUrl="$returnUrl"
            :overview="$overview"
            :reuseCandidates="$reuseCandidates"
        />
    </div>
</details>
