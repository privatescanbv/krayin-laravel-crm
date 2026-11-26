@props(['person'])
@php
    use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;

    $builder = app(AnamnesisFormsOverviewBuilder::class);
    $chains = $builder->chainsForPerson($person);
    $returnUrlAnamnese = strtok(url()->current(), '#') . '#anamnese';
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

    @if ($chains->isNotEmpty())
        <div class="divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white dark:divide-gray-700 dark:border-gray-800 dark:bg-gray-900">
            {{-- Eén persoon, dus de regel draagt de naam van het dossier. --}}
            @foreach ($chains as $chain)
                <x-adminc::anamnesis.person-panel
                    :entity="$chain['entity']"
                    :entityType="$chain['entity_type']"
                    :person="$person"
                    :title="match (true) {
                        $chain['lead'] !== null => 'Lead: '.$chain['lead']->name,
                        $chain['entity_type'] === 'sales' => 'Sales: '.($chain['entity']->name ?? '#'.$chain['entity']->id),
                        default => 'Order: '.($chain['entity']->title ?? $chain['entity']->name ?? '#'.$chain['entity']->id),
                    }.($chain['entity']->created_at ? ' · '.$chain['entity']->created_at->format('d-m-Y') : '')"
                    :anamnesis="$chain['effective_anamnesis']"
                    :overview="$builder->buildForPerson($chain['entity'], $person, $chain['entity_type'])"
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
