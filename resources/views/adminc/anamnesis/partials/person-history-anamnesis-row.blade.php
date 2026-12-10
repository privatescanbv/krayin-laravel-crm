@props(['anamnesis'])
<div class="flex flex-wrap items-start gap-x-3 gap-y-1 px-4 py-3 text-sm">
    <div class="min-w-0 flex-1 space-y-1">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
            <span class="font-medium text-gray-900 dark:text-white">
                {{ $anamnesis['level_label'] }}
            </span>
            @if ($anamnesis['dossier_url'])
                <a href="{{ $anamnesis['dossier_url'] }}" class="truncate text-gray-700 hover:underline dark:text-gray-200" v-pre>
                    {{ $anamnesis['dossier_label'] }}
                </a>
            @else
                <span class="truncate italic text-amber-800 dark:text-amber-300" v-pre>{{ $anamnesis['dossier_label'] }}</span>
            @endif
            @if ($anamnesis['updated_date'])
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $anamnesis['updated_date'] }}</span>
            @endif
            @if ($anamnesis['vitals_label'] !== '')
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ $anamnesis['vitals_label'] }}</span>
            @endif
        </div>

        @if ($anamnesis['finding_labels'] !== [])
            <div class="flex flex-wrap gap-x-3 font-medium text-red-700 dark:text-red-400">
                @foreach ($anamnesis['finding_labels'] as $label)
                    <span>{{ $label }}</span>
                @endforeach
            </div>
        @else
            <p @class([
                'text-amber-700 dark:text-amber-400' => ! $anamnesis['is_confirmed'],
                'text-gray-500 dark:text-gray-400' => $anamnesis['is_confirmed'],
            ])>{{ $anamnesis['empty_label'] }}</p>
        @endif

        @if ($anamnesis['comment'] !== '')
            <p class="truncate text-gray-500 dark:text-gray-400" v-pre>{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($anamnesis['comment']), 160) }}</p>
        @endif
    </div>

    @if ($anamnesis['dossier_url'])
        <a href="{{ $anamnesis['dossier_url'] }}"
           class="shrink-0 text-xs text-gray-500 hover:underline dark:text-gray-400">
            {{ $anamnesis['level_label'] }}
        </a>
    @endif
</div>
