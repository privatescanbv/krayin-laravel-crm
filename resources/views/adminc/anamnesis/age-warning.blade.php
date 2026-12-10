{{-- Waarschuwing bovenaan de anamnese als gegevens ouder zijn dan config anamnesis.max_age_months. --}}
@props(['dossiers'])
@php
    use App\Services\Anamnesis\AnamnesisAge;

    $outdated = collect($dossiers)
        ->map(fn (array $dossier) => [
            'name'  => $dossier['name'],
            'items' => AnamnesisAge::outdatedItems($dossier['anamnesis'], $dossier['forms']),
        ])
        ->filter(fn (array $dossier) => $dossier['items'] !== []);
@endphp

@if ($outdated->isNotEmpty())
    <div role="status"
         class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/20 dark:text-amber-200">
        <p class="font-semibold">⚠ Ouder dan {{ AnamnesisAge::months() }} maanden</p>
        <ul class="mt-1 space-y-0.5">
            @foreach ($outdated as $dossier)
                <li><span v-pre>{{ $dossier['name'] }}</span>: {{ implode(', ', $dossier['items']) }}</li>
            @endforeach
        </ul>
        <p class="mt-1 text-xs">Beoordeel zelf of deze gegevens nog bruikbaar zijn.</p>
    </div>
@endif
