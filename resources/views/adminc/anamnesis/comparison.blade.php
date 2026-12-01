@props(['comparison'])
@php
    $rows = collect($comparison['rows']);
    // Eerst de verschillen, dan wat aandacht vraagt; de rest achter "Toon alle vragen".
    $shown = $rows->where('differs', true)->concat($rows->where('differs', false)->where('notable', true));
    $rest = $rows->where('differs', false)->where('notable', false);
@endphp

<div class="space-y-2">
    <x-adminc::anamnesis.comparison-table :columns="$comparison['columns']" :rows="$shown" />

    @if ($rest->isNotEmpty())
        <details>
            <summary class="cursor-pointer list-none text-xs font-medium text-activity-note-text hover:underline">
                Toon alle vragen ({{ $rest->count() }} overige)
            </summary>
            <div class="mt-2">
                <x-adminc::anamnesis.comparison-table :columns="$comparison['columns']" :rows="$rest" />
            </div>
        </details>
    @endif
</div>
