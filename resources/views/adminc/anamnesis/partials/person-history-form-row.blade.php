@props(['form', 'emphasizeOpen' => false])
@php
    $isOpen = ! $form['is_completed'];
    $marker = $form['is_completed'] ? '✓' : '○';
@endphp
<div @class([
    'flex flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-2.5 text-sm',
    'bg-amber-50/60 dark:bg-amber-900/10' => $emphasizeOpen && $isOpen,
])>
    <span @class([$form['status_color'], 'shrink-0 font-medium'])>
        {{ $marker }} {{ $form['type_label'] }}
        {{ $form['is_completed'] ? 'voltooid' : strtolower($form['status_label']) }}
        @if ($form['is_completed'] && $form['completed_date'])
            {{ $form['completed_date'] }}
        @elseif ($form['sort_date'])
            · {{ $form['sort_date'] }}
        @endif
    </span>

    @if ($form['dossier_url'])
        <a href="{{ $form['dossier_url'] }}" class="truncate text-xs text-gray-500 hover:underline dark:text-gray-400" v-pre>
            {{ $form['dossier_label'] }}
        </a>
    @else
        <span class="truncate text-xs italic text-amber-800 dark:text-amber-300" v-pre>{{ $form['dossier_label'] }}</span>
    @endif

    @if ($form['is_latest_of_type'])
        <span class="text-xs text-gray-400 dark:text-gray-500">nieuwste van type</span>
    @endif

    @if (! empty($form['gvl_form_id']))
        <span class="text-xs text-gray-400 dark:text-gray-500">#{{ $form['gvl_form_id'] }}</span>
    @endif

    <span class="ml-auto flex shrink-0 items-center gap-2 text-xs">
        @if ($form['open_url'])
            <a href="{{ $form['open_url'] }}" target="_blank" rel="noopener"
               class="text-activity-note-text hover:underline">Formulier</a>
        @endif
        @if ($form['dossier_url'])
            <a href="{{ $form['dossier_url'] }}" class="text-gray-500 hover:underline dark:text-gray-400">
                {{ match ($form['dossier_level']) {
                    'order' => 'Order',
                    'sales' => 'Sales',
                    default => 'Lead',
                } }}
            </a>
        @endif
    </span>
</div>
