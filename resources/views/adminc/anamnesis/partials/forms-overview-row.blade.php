@props(['form', 'muted' => false, 'effectiveAnamnesisId' => null, 'actions' => []])
<div @class([
    'forms-overview-row flex flex-wrap items-center gap-x-3 gap-y-1 rounded-md border px-2.5 py-1.5 text-sm',
    'border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-900' => ! $muted,
    'border-gray-100 bg-gray-50 dark:border-gray-800 dark:bg-gray-900/50' => $muted,
])>
    <span class="w-20 shrink-0 truncate font-medium text-gray-800 dark:text-gray-100" title="{{ $form['type_label'] }}">
        {{ $form['type_label'] }}
    </span>

    <span class="{{ $form['status_color'] }} text-xs font-medium">
        {{ $form['status_label'] }}
    </span>

    {{-- Herkomst alleen tonen als het formulier niet bij de getoonde anamnese hoort. --}}
    @if ($form['anamnesis_id'] !== $effectiveAnamnesisId)
        @if (! empty($form['entity_url']))
            <a href="{{ $form['entity_url'] }}" class="truncate text-xs text-gray-500 hover:underline dark:text-gray-400" title="{{ $form['coupling_label'] }}">
                {{ $form['coupling_label'] }}
            </a>
        @else
            <span class="truncate text-xs italic text-amber-800 dark:text-amber-300" title="{{ $form['coupling_label'] }}">
                {{ $form['coupling_label'] }}
            </span>
        @endif
    @endif

    @if (! empty($form['gvl_form_id']))
        <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400" title="CRM-koppelrij #{{ $form['id'] }}">
            formulier #{{ $form['gvl_form_id'] }}
        </span>
    @endif

    <span class="truncate text-xs text-gray-500 dark:text-gray-400" title="Aangemaakt op {{ $form['created_at'] ?? '—' }}">
        aangemaakt {{ $form['created_at'] ?? '—' }}
    </span>

    @if (! empty($form['shared_with']))
        <span class="w-full basis-full text-xs text-amber-800 dark:text-amber-300">
            Zelfde formulier ook gekoppeld aan
            @foreach ($form['shared_with'] as $placement)
                @if ($loop->index > 0), @endif
                @if (! empty($placement['url']))
                    <a href="{{ $placement['url'] }}" class="font-medium underline hover:no-underline" v-pre>{{ $placement['label'] }}</a>
                @else
                    <span v-pre>{{ $placement['label'] }}</span>
                @endif
            @endforeach
            (één invulling).
        </span>
    @endif

    @if ($form['completed_at'])
        <span class="truncate text-xs text-gray-500 dark:text-gray-400">
            voltooid {{ $form['completed_at'] }}
        </span>
    @endif

    <span class="text-xs">
        @if ($form['open_url'])
            <a href="{{ $form['open_url'] }}" target="_blank" class="text-activity-note-text hover:underline">Bekijken</a>
        @endif
    </span>

    @isset($form['deadline'])
        @include('adminc.anamnesis.partials.form-deadline', ['deadline' => $form['deadline']])
    @endisset

    @include('adminc.anamnesis.partials.forms-overview-actions', ['actions' => $actions, 'type' => $form['type']])

    {{-- Een leeg formulier kan weg; een (deels) ingevuld formulier wordt ingetrokken en blijft bewaard. --}}
    @if ($form['is_withdrawn'] ?? false)
        <span class="ml-auto text-xs text-gray-500 dark:text-gray-400">Ingetrokken {{ $form['withdrawn_at'] }}</span>
    @elseif ($form['status'] === 'new')
        <span class="ml-auto text-xs">
            <button
                type="button"
                class="forms-overview-action text-red-600 hover:underline"
                data-action="detach"
                data-url="{{ $form['detach_url'] }}"
                data-confirm="Weet je zeker dat je dit lege formulier wil verwijderen?"
            >
                Verwijderen
            </button>
        </span>
    @elseif (! empty($form['withdraw_url']))
        <span class="ml-auto text-xs">
            <button
                type="button"
                class="forms-overview-action text-red-600 hover:underline"
                data-action="withdraw"
                data-url="{{ $form['withdraw_url'] }}"
                data-confirm="Het formulier blijft bewaard, maar telt niet meer mee en gaat niet naar de kliniek. Let op: de patiënt ziet het nog wel in het patiëntportaal. Intrekken?"
                title="Telt niet meer mee en gaat niet naar de kliniek. De patiënt ziet het nog in het patiëntportaal."
            >
                Intrekken
            </button>
        </span>
    @endif
</div>
