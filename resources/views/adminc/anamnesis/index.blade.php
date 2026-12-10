@props(['person'])
@php
    use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;
    use App\Services\Anamnesis\GvlFormSharedOnPersonService;

    $builder = app(AnamnesisFormsOverviewBuilder::class);
    $crossDossierLinks = app(GvlFormSharedOnPersonService::class)->crossDossierLinksForPerson((int) $person->id);
    $chains = $builder->chainsForPerson($person);
    $returnUrlAnamnese = strtok(url()->current(), '#') . '#anamnese';
    $overviews = $chains->map(fn (array $chain) => $builder->buildForPerson($chain['entity'], $person, $chain['entity_type']));
    // Alleen het laatst bijgewerkte dossier: van oude dossiers is oud zijn normaal.
    $latest = $chains->take(1)->map(fn (array $chain) => [
        'name'      => $chain['lead']?->name ?? $person->name,
        'anamnesis' => $chain['effective_anamnesis'],
        'forms'     => $overviews->first()['active_forms'],
    ]);
@endphp

<div class="flex w-full flex-col gap-4 rounded-lg">

    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="flex items-center justify-between gap-4">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Anamnese</h3>
            @if ($chains->isNotEmpty())
                <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $chains->count() }} {{ $chains->count() === 1 ? 'dossier' : 'dossiers' }}
                </span>
            @endif
        </div>
    </div>

    <x-adminc::anamnesis.age-warning :dossiers="$latest" />

    @if ($crossDossierLinks !== [])
        <div class="rounded-md border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
            @foreach ($crossDossierLinks as $link)
                <p class="{{ $loop->index > 0 ? 'mt-1' : '' }}">
                    {{ $link['type_label'] }} (formulier #{{ $link['gvl_form_id'] }}) staat in meerdere dossiers:
                    @foreach ($link['placements'] as $placement)
                        @if ($loop->index > 0), @endif
                        @if (! empty($placement['url']))
                            <a href="{{ $placement['url'] }}" class="font-medium underline hover:no-underline" v-pre>{{ $placement['label'] }}</a>
                        @else
                            <span v-pre>{{ $placement['label'] }}</span>
                        @endif
                    @endforeach
                    — dat is één invulling door de patiënt.
                </p>
            @endforeach
        </div>
    @endif

    @if ($chains->isNotEmpty())
        <div class="divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white dark:divide-gray-700 dark:border-gray-800 dark:bg-gray-900">
            {{-- Eén persoon, dus de regel draagt de naam van het dossier. --}}
            @foreach ($chains as $index => $chain)
                <x-adminc::anamnesis.person-panel
                    :entity="$chain['entity']"
                    :entityType="$chain['entity_type']"
                    :person="$person"
                    :title="match (true) {
                        $chain['lead'] !== null => 'Lead: '.$chain['lead']->name,
                        $chain['entity_type'] === 'sales' => 'Sales: '.($chain['entity']->name ?? '#'.$chain['entity']->id),
                        default => 'Order: '.($chain['entity']->title ?? $chain['entity']->name ?? '#'.$chain['entity']->id),
                    }.($chain['entity']->created_at ? ' · '.$chain['entity']->created_at->format('d-m-Y') : '')"
                    :titleUrl="match (true) {
                        $chain['lead'] !== null => route('admin.leads.view', $chain['lead']->id),
                        $chain['entity_type'] === 'sales' => route('admin.sales-leads.view', $chain['entity']->id),
                        default => route('admin.orders.view', $chain['entity']->id),
                    }"
                    :anamnesis="$chain['effective_anamnesis']"
                    :overview="$overviews[$index]"
                    :open="$chains->count() === 1"
                    :returnUrl="$returnUrlAnamnese"
                    :diagnosisSalesLead="$chain['hernia_sales_lead']"
                />
            @endforeach
        </div>
    @else
        <div class="rounded-lg border border-neutral-border bg-neutral-muted p-6 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
            Geen anamneses gevonden voor deze persoon.
        </div>
    @endif
</div>