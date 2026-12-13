@props([
    'entries',
    'title' => 'Historie zorgverzekering',
])

<div class="rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900" data-testid="insurance-history">
    <div class="border-b border-gray-200 px-4 py-3 dark:border-gray-800">
        <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ $title }}</h3>
    </div>

    @if ($entries->isEmpty())
        <p class="p-4 text-sm text-gray-500 dark:text-gray-400">Nog geen wijzigingen vastgelegd.</p>
    @else
        <table class="w-full text-left text-sm dark:text-gray-300">
            <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-400">
                <tr>
                    <th class="p-3">Wanneer</th>
                    <th class="p-3">Wie</th>
                    <th class="p-3">Gegeven</th>
                    <th class="p-3">Oud</th>
                    <th class="p-3">Nieuw</th>
                </tr>
            </thead>

            <tbody>
                @foreach ($entries as $entry)
                    <tr class="border-b dark:border-gray-800">
                        <td class="p-3 whitespace-nowrap">{{ $entry['occurred_at']->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</td>
                        <td class="p-3 [overflow-wrap:anywhere]" v-pre>{{ $entry['actor'] }}</td>
                        <td class="p-3">{{ $entry['field'] }}</td>
                        <td class="p-3 [overflow-wrap:anywhere]" v-pre>{{ $entry['old'] }}</td>
                        <td class="p-3 [overflow-wrap:anywhere]" v-pre>{{ $entry['new'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
