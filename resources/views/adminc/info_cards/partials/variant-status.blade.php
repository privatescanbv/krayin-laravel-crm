{{-- Status of one language of an info card: Concept, Gepubliceerd vN, or Gepubliceerd vN + wijziging in concept. --}}
@php
    $latestVersion = $variant->latestVersion;
@endphp
<span class="font-medium">{{ $variant->languageLabel() }}:</span>
@if ($latestVersion === null)
    <span class="inline-flex rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-800 dark:bg-gray-800 dark:text-gray-200">Concept</span>
@else
    <span class="inline-flex rounded-full bg-green-100 px-2 py-0.5 text-xs text-green-800 dark:bg-green-900/40 dark:text-green-200">Gepubliceerd v{{ $latestVersion->version }}</span>
    @if ($variant->has_draft_changes)
        <span class="inline-flex rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900 dark:bg-amber-900/40 dark:text-amber-100">+ wijziging in concept</span>
    @endif
@endif
