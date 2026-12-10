@props(['history'])

@php
    $counts = $history['counts'];
    $hasAnything = $counts['forms'] > 0 || $counts['anamneses'] > 0;
@endphp

<div class="flex w-full flex-col gap-4 rounded-lg">
    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Anamnese</h3>
            @if ($hasAnything)
                <span class="text-sm text-gray-500 dark:text-gray-400">
                    {{ $counts['open'] }} open
                    · {{ $counts['forms'] }} {{ $counts['forms'] === 1 ? 'formulier' : 'formulieren' }}
                    · {{ $counts['anamneses'] }} {{ $counts['anamneses'] === 1 ? 'anamnese' : 'anamneses' }}
                </span>
            @endif
        </div>
        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
            Overzicht voor deze patiënt. Bewerken en koppelen gebeurt op de lead, sales of order.
        </p>
    </div>

    @unless ($hasAnything)
        <div class="rounded-lg border border-neutral-border bg-neutral-muted p-6 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
            Geen formulieren of anamneses voor deze persoon.
        </div>
    @else
        @if ($history['open_forms'] !== [])
            <section class="overflow-hidden rounded-lg border border-amber-200 bg-white dark:border-amber-800 dark:bg-gray-900">
                <header class="border-b border-amber-100 px-4 py-2.5 dark:border-amber-900/40">
                    <h4 class="text-sm font-semibold text-amber-900 dark:text-amber-200">Open in portaal</h4>
                </header>
                <div class="divide-y divide-amber-100 dark:divide-amber-900/40">
                    @foreach ($history['open_forms'] as $form)
                        <x-adminc::anamnesis.partials.person-history-form-row :form="$form" :emphasizeOpen="true" />
                    @endforeach
                </div>
            </section>
        @endif

        <section class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <header class="border-b border-gray-100 px-4 py-2.5 dark:border-gray-800">
                <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Formulieren</h4>
                <p class="text-xs text-gray-500 dark:text-gray-400">Chronologisch · nieuwste van elk type bovenaan gemarkeerd</p>
            </header>
            @if ($history['forms'] === [])
                <p class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">Geen portaalformulieren gekoppeld.</p>
            @else
                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($history['forms'] as $form)
                        <x-adminc::anamnesis.partials.person-history-form-row :form="$form" />
                    @endforeach
                </div>
            @endif
        </section>

        <section class="overflow-hidden rounded-lg border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
            <header class="border-b border-gray-100 px-4 py-2.5 dark:border-gray-800">
                <h4 class="text-sm font-semibold text-gray-900 dark:text-white">Anamneses</h4>
                <p class="text-xs text-gray-500 dark:text-gray-400">Chronologisch · inclusief order, sales en lead</p>
            </header>
            @if ($history['anamneses'] === [])
                <p class="px-4 py-3 text-sm text-gray-500 dark:text-gray-400">Geen anamneses gevonden.</p>
            @else
                <div class="divide-y divide-gray-100 dark:divide-gray-800">
                    @foreach ($history['anamneses'] as $anamnesis)
                        <x-adminc::anamnesis.partials.person-history-anamnesis-row :anamnesis="$anamnesis" />
                    @endforeach
                </div>
            @endif
        </section>
    @endunless
</div>
