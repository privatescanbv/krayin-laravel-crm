@props([
    'entity',
    'entityType',
    'persons',
])
@php
    $anamnesisPerPerson = $entity->resolveAnamnesisPerPerson();
    $isOrder = $entityType === 'order';
    $isSales = $entityType === 'sales';
    $returnUrlAnamnese = strtok(url()->current(), '#') . '#anamnese';

    $months = \App\Services\Anamnesis\AnamnesisAge::months();
    $copyTooltip = fn (string $level, string $source) => "Maakt een kopie van de anamnese voor deze {$level}; die van de {$source} blijft ongewijzigd. Doe dit alleen als je andere antwoorden wilt vastleggen, of als de vorige ouder is dan {$months} maanden en je het opnieuw wilt vastleggen. Anders niet nodig: de bestaande geldt hier al.";
    $builder = app(\App\Services\Anamnesis\AnamnesisFormsOverviewBuilder::class);
    $overviews = $persons->mapWithKeys(fn ($person) => [$person->id => $builder->buildForPerson($entity, $person, $entityType)]);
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
        'anamnesis' => $anamnesisPerPerson->get($person->id)['anamnesis'] ?? null,
        'forms'     => $overviews[$person->id]['active_forms'],
    ])" />

    @if ($persons->count() > 0)
        <div class="divide-y divide-gray-200 rounded-lg border border-gray-200 bg-white dark:divide-gray-700 dark:border-gray-800 dark:bg-gray-900">
        @foreach ($persons as $person)
            @php
                $row = $anamnesisPerPerson->get($person->id, [
                    'person' => $person,
                    'anamnesis' => null,
                    'source' => 'lead',
                    'has_override' => false,
                ]);
                $personAnamnesis = $row['anamnesis'];
                $hasOverride = $row['has_override'];
                $revertBlocked = $hasOverride ? $personAnamnesis?->revertBlockReason() : null;
            @endphp

            <x-adminc::anamnesis.person-panel
                :entity="$entity"
                :entityType="$entityType"
                :person="$person"
                :anamnesis="$personAnamnesis"
                :overview="$overviews[$person->id]"
                :open="$persons->count() === 1"
                :returnUrl="$returnUrlAnamnese"
                :diagnosisSalesLead="$isSales && $entity->getDepartment()?->isHernia() ? $entity : null"
            >
                <x-slot:actions>
                        @if ($isOrder)
                            @if ($hasOverride)
                                <form method="POST" action="{{ route('admin.anamnesis.revert-override') }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="order_id" value="{{ $entity->id }}">
                                    <input type="hidden" name="person_id" value="{{ $person->id }}">
                                    <input type="hidden" name="return_url" value="{{ $returnUrlAnamnese }}">
                                    <span class="inline-flex items-center gap-2" title="{{ $revertBlocked }}">
                                    <button type="submit" @disabled($revertBlocked)
                                            class="secondary-button disabled:cursor-not-allowed disabled:opacity-50 flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text"
                                            onclick="return confirm('Weet u zeker dat u de order-specifieke anamnese wilt verwijderen en wilt terugvallen op de Sales/Lead anamnese?')"
                                    >
                                        <span class="icon-undo text-sm"></span>
                                        Terugzetten
                                    </button>
                                        @if ($revertBlocked)
                                            <span class="text-xs text-amber-700 dark:text-amber-400">{{ $revertBlocked }}</span>
                                        @endif
                                    </span>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.anamnesis.override') }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="order_id" value="{{ $entity->id }}">
                                    <input type="hidden" name="person_id" value="{{ $person->id }}">
                                    <input type="hidden" name="return_url" value="{{ $returnUrlAnamnese }}">
                                    @if ($personAnamnesis)
                                        <input type="hidden" name="source_anamnesis_id" value="{{ $personAnamnesis->id }}">
                                    @endif
                                    <button type="submit"
                                            class="secondary-button flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text"
                                            onclick="return confirm('Er wordt een kopie van de anamnese gemaakt voor deze order. Die van de sales of lead blijft ongewijzigd. Alleen doen bij andere antwoorden of een te oude anamnese. Zet daarna onder Vragenlijsten de nieuwe vragenlijst uit.')"
                                            v-tooltip="'{{ $copyTooltip('order', 'sales of lead') }} Kies daarna Nieuwe vragenlijst; staat er nog een lege klaar, dan kun je die verplaatsen.'"
                                    >
                                        Overnemen voor Order
                                    </button>
                                </form>
                            @endif
                        @elseif ($isSales)
                            @if ($hasOverride)
                                <form method="POST" action="{{ route('admin.anamnesis.revert-override') }}" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="sales_id" value="{{ $entity->id }}">
                                    <input type="hidden" name="person_id" value="{{ $person->id }}">
                                    <input type="hidden" name="return_url" value="{{ $returnUrlAnamnese }}">
                                    <span class="inline-flex items-center gap-2" title="{{ $revertBlocked }}">
                                    <button type="submit" @disabled($revertBlocked)
                                            class="secondary-button disabled:cursor-not-allowed disabled:opacity-50 flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text"
                                            onclick="return confirm('Weet u zeker dat u de sales-specifieke anamnese wilt verwijderen en wilt terugvallen op de Lead anamnese?')"
                                    >
                                        <span class="icon-undo text-sm"></span>
                                        Terugzetten
                                    </button>
                                        @if ($revertBlocked)
                                            <span class="text-xs text-amber-700 dark:text-amber-400">{{ $revertBlocked }}</span>
                                        @endif
                                    </span>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.anamnesis.override') }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="sales_id" value="{{ $entity->id }}">
                                    <input type="hidden" name="person_id" value="{{ $person->id }}">
                                    <input type="hidden" name="return_url" value="{{ $returnUrlAnamnese }}">
                                    @if ($personAnamnesis)
                                        <input type="hidden" name="source_anamnesis_id" value="{{ $personAnamnesis->id }}">
                                    @endif
                                    <button type="submit"
                                            class="secondary-button flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text"
                                            onclick="return confirm('Er wordt een kopie van de anamnese gemaakt voor deze sales. Die van de lead blijft ongewijzigd. Alleen doen bij andere antwoorden of een te oude anamnese.')"
                                            v-tooltip="'{{ $copyTooltip('sales', 'lead') }}'"
                                    >
                                        Overnemen voor Sales
                                    </button>
                                </form>
                            @endif
                        @endif
                </x-slot:actions>
            </x-adminc::anamnesis.person-panel>
        @endforeach
        </div>
    @else
        <div class="rounded-lg border border-neutral-border bg-neutral-muted p-6 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
            Geen personen gekoppeld aan deze entiteit.
        </div>
    @endif
</div>
