@props([
    'anamneses',
    'persons',
    'lead',
])
@php
    $returnUrlAnamnese = strtok(url()->current(), '#') . '#anamnese';

    $builder = app(\App\Services\Anamnesis\AnamnesisFormsOverviewBuilder::class);
    $overviews = $persons->mapWithKeys(fn ($person) => [$person->id => $builder->buildForPerson($lead, $person, 'lead')]);
    $openFormCount = $overviews->sum(fn (array $overview) => collect($overview['active_forms'])->where('status', '!=', 'completed')->count());
@endphp
<div class="flex w-full flex-col gap-4 rounded-lg">

    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="flex items-center justify-between gap-4">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Anamnese</h3>
            @if ($persons->count() > 0)
                <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $persons->count() }} {{ $persons->count() === 1 ? 'persoon' : 'personen' }}
                    · {{ $openFormCount }} {{ $openFormCount === 1 ? 'formulier' : 'formulieren' }} open
                </span>
            @endif
        </div>
    </div>

    <x-adminc::anamnesis.age-warning :dossiers="$persons->map(fn ($person) => [
        'name'      => $person->name,
        'anamnesis' => $anamneses->firstWhere('person_id', $person->id),
        'forms'     => $overviews[$person->id]['active_forms'],
    ])" />

    @if ($persons->count() > 0)
        <div class="divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white dark:divide-gray-700 dark:border-gray-800 dark:bg-gray-900">
            @foreach ($persons as $person)
                <x-adminc::anamnesis.person-panel
                    :entity="$lead"
                    entityType="lead"
                    :person="$person"
                    :anamnesis="$anamneses->firstWhere('person_id', $person->id)"
                    :overview="$overviews[$person->id]"
                    :open="$persons->count() === 1"
                    :returnUrl="$returnUrlAnamnese"
                />
            @endforeach
        </div>
    @else
        <div class="rounded-lg border border-neutral-border bg-neutral-muted p-6 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
            Geen personen met anamneses gekoppeld aan deze entiteit.
        </div>
    @endif
</div>
