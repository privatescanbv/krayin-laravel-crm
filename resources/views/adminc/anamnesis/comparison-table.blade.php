@props(['columns', 'rows', 'anamnesisDate' => null])
@php
    $format = fn (mixed $value) => match (true) {
        $value === null => '—',
        is_bool($value) => $value ? 'Ja' : 'Nee',
        default         => (string) $value,
    };
@endphp

<table class="w-full table-fixed text-left text-sm">
    <thead class="border-b border-gray-200 text-xs text-gray-500 dark:border-gray-700 dark:text-gray-400">
        <tr class="align-bottom">
            <th class="!px-0 !py-1 !text-xs font-medium">Onderwerp</th>
            <th class="w-20 !px-0 !py-1 !text-xs font-medium" title="Medewerker{{ $anamnesisDate ? ', gewijzigd op '.$anamnesisDate->format('d-m-Y') : '' }}">
                Anamnese
                <span class="block font-normal">{{ $anamnesisDate?->format('d-m') }}</span>
            </th>
            @foreach ($columns as $column)
                <th class="w-16 !px-0 !py-1 !text-xs font-medium" title="{{ $column['label'] }} voltooid op {{ $column['date'] }}">
                    {{ $column['label'] }}
                    <span class="block font-normal">{{ substr($column['date'], 0, 5) }}</span>
                </th>
            @endforeach
        </tr>
    </thead>
    @foreach ($rows as $row)
        @php
            $notes = collect([['Medewerker', $row['employee_note']]])
                ->concat(collect($row['forms'])->map(fn (array $form, string $type) => [$columns[$type]['label'], $form['note']])->values())
                ->filter(fn (array $note) => $note[1] !== '');
        @endphp
        <tbody @class([
            'border-b border-gray-100 dark:border-gray-800',
            'bg-amber-50 dark:bg-amber-900/20' => $row['differs'],
        ])>
            <tr class="align-top">
                <th scope="row" @class(['!px-0 !py-1 !pr-2 !text-sm break-words font-medium', 'text-amber-800 dark:text-amber-300' => $row['differs']])>
                    {{ $row['differs'] ? '⚠ ' : '' }}{{ $row['label'] }}
                </th>
                <td class="!px-0 !py-1 !text-sm">{{ $format($row['employee']) }}</td>
                @foreach (array_keys($columns) as $type)
                    @php $form = $row['forms'][$type]; @endphp
                    <td class="!px-0 !py-1 !text-sm">
                        @if ($form['value'] !== null && ! $form['counts'])
                            <span class="cursor-help text-gray-400" title="Ruimere of smallere vraag: telt niet mee voor een verschil">({{ $format($form['value']) }})</span>
                        @else
                            {{ $format($form['value']) }}
                        @endif
                    </td>
                @endforeach
            </tr>
            @if ($notes->isNotEmpty())
                <tr>
                    <td colspan="{{ count($columns) + 2 }}" class="!px-0 !pb-1 !pt-0 !pl-3 !text-xs text-gray-600 dark:text-gray-400">
                        @foreach ($notes as [$source, $note])
                            <p class="whitespace-pre-line break-words">{{ $source }}: <span v-pre>{{ $note }}</span></p>
                        @endforeach
                    </td>
                </tr>
            @endif
        </tbody>
    @endforeach
</table>
