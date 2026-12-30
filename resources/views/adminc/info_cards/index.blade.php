<x-admin::layouts>
    <x-slot:title>
        Infokaarten
    </x-slot>

    <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-2">
                <x-admin::breadcrumbs name="info_cards" />

                <div class="text-xl font-bold dark:text-gray-300">Infokaarten</div>
            </div>

            @if (bouncer()->hasPermission('info_cards.create'))
                <a href="{{ route('admin.info_cards.create') }}" class="primary-button">Nieuwe infokaart</a>
            @endif
        </div>

        <div class="box-shadow overflow-x-auto rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900">
            <table class="w-full text-left text-sm dark:text-gray-300">
                <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-400">
                    <tr>
                        <th class="p-4">Naam</th>
                        <th class="p-4">Template</th>
                        <th class="p-4">Status per taal</th>
                        <th class="p-4">Laatste publicatie</th>
                        <th class="p-4">Koppelingen</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($cards as $card)
                        @php
                            $lastPublication = $card->variants->pluck('latestVersion')->filter()->sortByDesc('published_at')->first();
                        @endphp
                        <tr class="border-b align-top hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-950" data-info-card="{{ $card->id }}">
                            <td class="p-4 font-medium [overflow-wrap:anywhere]">
                                @if (bouncer()->hasPermission('info_cards.view'))
                                    <a href="{{ route('admin.info_cards.show', $card->id) }}" class="text-brandColor hover:underline" v-pre>{{ $card->name }}</a>
                                @else
                                    <span v-pre>{{ $card->name }}</span>
                                @endif
                            </td>
                            <td class="p-4">{{ $card->template->label() }}</td>
                            <td class="p-4">
                                <ul class="flex flex-col gap-1">
                                    @foreach ($card->variants as $variant)
                                        <li>@include('adminc.info_cards.partials.variant-status', ['variant' => $variant])</li>
                                    @endforeach
                                </ul>
                            </td>
                            <td class="p-4 whitespace-nowrap">
                                {{ $lastPublication?->published_at->timezone(config('app.timezone'))->format('d-m-Y H:i') ?? '–' }}
                            </td>
                            <td class="p-4 [overflow-wrap:anywhere]" v-pre>
                                @php
                                    $links = $card->products->pluck('name')->merge($card->productGroups->map(fn ($group) => 'Groep: '.$group->name));
                                @endphp
                                {{ $links->isEmpty() ? 'Geen koppelingen' : $links->implode(', ') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td class="p-4 text-gray-500" colspan="5">Er zijn nog geen infokaarten.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-admin::layouts>
