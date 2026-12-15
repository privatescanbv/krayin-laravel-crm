@props(['comparison', 'anamnesisDate' => null])
@php
    $rows = collect($comparison['rows']);
    // Eerst de verschillen, dan wat aandacht vraagt; de rest achter "Toon alle vragen".
    $shown = $rows->where('differs', true)->concat($rows->where('differs', false)->where('notable', true));
    $rest = $rows->where('differs', false)->where('notable', false);
@endphp

<div class="space-y-2">
    @if ($shown->isNotEmpty())
        <x-adminc::anamnesis.comparison-table :columns="$comparison['columns']" :rows="$shown" :anamnesisDate="$anamnesisDate" />
    @endif

    @if ($rest->isNotEmpty())
        <details open class="group">
            <summary class="cursor-pointer list-none text-xs font-medium text-activity-note-text hover:underline">
                <span class="group-open:hidden">Toon alle vragen ({{ $rest->count() }} overige)</span>
                <span class="hidden group-open:inline">Verberg overige vragen ({{ $rest->count() }})</span>
            </summary>
            <div class="mt-2">
                <x-adminc::anamnesis.comparison-table :columns="$comparison['columns']" :rows="$rest" :anamnesisDate="$anamnesisDate" />
            </div>
        </details>
    @endif
</div>
