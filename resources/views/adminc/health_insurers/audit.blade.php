<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.layouts.insurance_audit')
    </x-slot>

    <div class="flex flex-col gap-4">
        <div class="rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <x-admin::breadcrumbs name="settings.insurance_audit" />

            <div class="mt-2 text-xl font-bold dark:text-gray-300">
                @lang('admin::app.layouts.insurance_audit')
            </div>

            <p class="mt-1 text-gray-600 dark:text-gray-400">
                Bij polisnummer en vergoeding staat alleen welk veld is gewijzigd. De waarden staan in de historie bij de persoon of order. Het bekijken van dit overzicht wordt ook vastgelegd.
            </p>
        </div>

        <div class="box-shadow rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900">
            <table class="w-full text-left text-sm dark:text-gray-300">
                <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-400">
                    <tr>
                        <th class="p-3">Wanneer (UTC)</th>
                        <th class="p-3">Wie</th>
                        <th class="p-3">Kanaal</th>
                        <th class="p-3">Actie</th>
                        <th class="p-3">Onderdeel</th>
                        <th class="p-3">Velden</th>
                        <th class="p-3">Details</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($entries as $entry)
                        <tr class="border-b dark:border-gray-800">
                            <td class="p-3 whitespace-nowrap">{{ \Carbon\CarbonImmutable::parse($entry->occurred_at, 'UTC')->format('d-m-Y H:i:s') }}</td>
                            <td class="p-3" v-pre>{{ $actors->get($entry->actor_id)?->name ?? $entry->actor }}</td>
                            <td class="p-3">{{ $entry->channel }}</td>
                            <td class="p-3">{{ $entry->action }}</td>
                            <td class="p-3" v-pre>{{ $entry->subject_type }}{{ $entry->subject_id ? ' #'.$entry->subject_id : '' }}</td>
                            <td class="p-3" v-pre>{{ implode(', ', $entry->changedFields()) }}</td>
                            <td class="p-3 [overflow-wrap:anywhere]" v-pre>{{ collect($entry->detailsArray())->map(fn ($value, $key) => $key.': '.(is_bool($value) ? ($value ? 'ja' : 'nee') : $value))->implode('; ') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="p-4 text-gray-500" colspan="7">Nog geen regels.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div class="p-4">{{ $entries->links() }}</div>
        </div>
    </div>
</x-admin::layouts>
