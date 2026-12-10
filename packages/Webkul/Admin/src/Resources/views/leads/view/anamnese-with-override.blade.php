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
                                    <button type="submit"
                                            class="secondary-button flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text"
                                            onclick="return confirm('Weet u zeker dat u de order-specifieke anamnese wilt verwijderen en wilt terugvallen op de Sales/Lead anamnese?')"
                                    >
                                        <span class="icon-undo text-sm"></span>
                                        Terugzetten
                                    </button>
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
                                            onclick="return confirm('Er wordt een nieuwe anamnese aangemaakt specifiek voor deze order. De bestaande anamnese van de Sales/Lead blijft ongewijzigd. Zet daarna onder Formulieren de nieuwe vragenlijst uit.')"
                                            v-tooltip="'Maakt een aparte anamnese voor deze order, met een kopie van de gegevens. De oude en haar formulieren blijven bij de lead of sales. Kies daarna Koppel formulier; staat er nog een open vragenlijst van dat type, dan kan dat pas als die is ingevuld of (nog leeg) verwijderd.'"
                                    >
                                        Overschrijven voor Order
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
                                    <button type="submit"
                                            class="secondary-button flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text"
                                            onclick="return confirm('Weet u zeker dat u de sales-specifieke anamnese wilt verwijderen en wilt terugvallen op de Lead anamnese?')"
                                    >
                                        <span class="icon-undo text-sm"></span>
                                        Terugzetten
                                    </button>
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
                                            onclick="return confirm('Er wordt een nieuwe anamnese aangemaakt specifiek voor deze sales. De bestaande anamnese van de Lead blijft ongewijzigd.')"
                                    >
                                        Overschrijven voor Sales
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
