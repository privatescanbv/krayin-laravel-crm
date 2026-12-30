@php
    $timezone = config('app.timezone');
    $formatTime = fn ($time) => $time?->timezone($timezone)->format('d-m-Y H:i') ?? '–';
    $canEdit = bouncer()->hasPermission('info_cards.edit');
    $canPublish = bouncer()->hasPermission('info_cards.publish');
    $publishLanguage = session('publish_language');
@endphp

<x-admin::layouts>
    <x-slot:title>
        Infokaart
    </x-slot>

    <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-2">
                <x-admin::breadcrumbs name="info_cards.show" :entity="$card" />

                <div class="text-xl font-bold [overflow-wrap:anywhere] dark:text-gray-300" v-pre>{{ $card->name }}</div>
            </div>

            @if ($canEdit)
                <a href="{{ route('admin.info_cards.edit', $card->id) }}" class="secondary-button">Gegevens en koppelingen bewerken</a>
            @endif
        </div>

        <div class="box-shadow grid grid-cols-1 gap-4 rounded-lg border bg-white p-4 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300 md:grid-cols-2">
            <div class="flex flex-col gap-3">
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Korte omschrijving</p>
                    @if ($card->descriptionIsUnreadable())
                        <p class="font-medium text-red-700 dark:text-red-300">Omschrijving niet leesbaar</p>
                    @else
                        <p class="[overflow-wrap:anywhere]" v-pre>{{ $card->description ?: '–' }}</p>
                    @endif
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Template</p>
                    <p>{{ $card->template->label() }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Gekoppelde producten</p>
                    <p class="[overflow-wrap:anywhere]" v-pre>{{ $card->products->pluck('name')->implode(', ') ?: '–' }}</p>
                </div>
                <div>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Gekoppelde productgroepen</p>
                    <p class="[overflow-wrap:anywhere]" v-pre>{{ $card->productGroups->pluck('name')->implode(', ') ?: '–' }}</p>
                </div>
            </div>

            <dl class="grid grid-cols-[auto_1fr] content-start gap-x-4 gap-y-2">
                <dt class="text-gray-500 dark:text-gray-400">Aangemaakt</dt>
                <dd v-pre>{{ $formatTime($card->created_at) }} door {{ $card->creator?->name ?? 'onbekend' }}</dd>
                <dt class="text-gray-500 dark:text-gray-400">Gewijzigd</dt>
                <dd v-pre>{{ $formatTime($card->updated_at) }} door {{ $card->updater?->name ?? 'onbekend' }}</dd>
            </dl>
        </div>

        @foreach ($card->variants as $variant)
            @php
                $latest = $variant->latestVersion;
                $nextVersion = ($latest?->version ?? 0) + 1;
                $showPublishErrors = $publishLanguage === $variant->language;
            @endphp

            <section id="taal-{{ $variant->language }}" class="box-shadow flex flex-col gap-4 rounded-lg border bg-white p-4 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300" data-language="{{ $variant->language }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-semibold">
                        @include('adminc.info_cards.partials.variant-status', ['variant' => $variant])
                    </h2>

                    <div class="flex flex-wrap gap-2">
                        @if ($canEdit)
                            <a href="{{ route('admin.info_cards.variants.edit', [$card->id, $variant->language]) }}" class="secondary-button">Concept bewerken</a>
                        @endif
                        <a href="{{ route('admin.info_cards.preview', [$card->id, $variant->language, 'concept' => 1]) }}" target="_blank" rel="noopener" class="secondary-button">Voorbeeld concept</a>
                        @if ($latest)
                            <a href="{{ route('admin.info_cards.preview', [$card->id, $variant->language]) }}" target="_blank" rel="noopener" class="secondary-button">Voorbeeld gepubliceerd</a>
                            <a href="{{ route('admin.info_cards.pdf', [$card->id, $variant->language]) }}" target="_blank" rel="noopener" class="secondary-button">Pdf</a>
                        @endif
                    </div>
                </div>

                <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
                    <dt class="text-gray-500 dark:text-gray-400">Concept gewijzigd</dt>
                    <dd v-pre>{{ $formatTime($variant->updated_at) }} door {{ $variant->updater?->name ?? 'onbekend' }}</dd>
                    <dt class="text-gray-500 dark:text-gray-400">Laatst gepubliceerd</dt>
                    <dd v-pre>
                        @if ($latest)
                            Versie {{ $latest->version }} op {{ $formatTime($latest->published_at) }} door {{ $latest->published_by_name ?? 'onbekend' }}
                            ({{ $latest->is_relevant_change ? 'inhoudelijk relevant' : 'redactionele wijziging' }})
                        @else
                            Nog niet gepubliceerd
                        @endif
                    </dd>
                </dl>

                @if ($variant->draftIsUnreadable())
                    <p class="rounded-md border border-red-300 bg-red-50 p-3 font-medium text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
                        Inhoud niet leesbaar. Publiceren, voorbeeld en pdf van dit concept zijn niet mogelijk.
                    </p>
                @endif

                @if ($canPublish)
                    <form method="POST" action="{{ route('admin.info_cards.publish', [$card->id, $variant->language]) }}" class="flex flex-col gap-2 rounded-md border border-gray-200 p-3 dark:border-gray-800">
                        @csrf

                        @if ($latest)
                            <fieldset>
                                <legend class="mb-1 font-medium">Is deze wijziging inhoudelijk relevant voor de patiënt?</legend>
                                <label class="mr-4 inline-flex items-center gap-1">
                                    <input type="radio" name="is_relevant_change" value="1"> Ja, de patiënt moet dit opnieuw lezen
                                </label>
                                <label class="inline-flex items-center gap-1">
                                    <input type="radio" name="is_relevant_change" value="0"> Nee, alleen redactioneel
                                </label>
                            </fieldset>
                            @if ($showPublishErrors)
                                @error('is_relevant_change')<p class="text-xs italic text-status-expired-text">{{ $message }}</p>@enderror
                            @endif
                        @endif

                        @if ($showPublishErrors)
                            @error('content')<p class="text-xs italic text-status-expired-text">{{ $message }}</p>@enderror
                        @endif

                        <div>
                            <button type="submit" class="primary-button">Publiceer concept als versie {{ $nextVersion }}</button>
                        </div>
                    </form>
                @endif

                <div>
                    <p class="mb-2 font-medium">Gepubliceerde versies</p>
                    @if ($variant->versions->isEmpty())
                        <p class="text-gray-500">Nog geen versies.</p>
                    @else
                        <table class="w-full text-left">
                            <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-400">
                                <tr>
                                    <th class="py-2 pr-4">Versie</th>
                                    <th class="py-2 pr-4">Gepubliceerd op</th>
                                    <th class="py-2 pr-4">Door</th>
                                    <th class="py-2 pr-4">Wijziging</th>
                                    <th class="py-2"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($variant->versions as $version)
                                    <tr class="border-b dark:border-gray-800">
                                        <td class="py-2 pr-4">v{{ $version->version }}</td>
                                        <td class="py-2 pr-4">{{ $formatTime($version->published_at) }}</td>
                                        <td class="py-2 pr-4" v-pre>{{ $version->published_by_name ?? 'onbekend' }}</td>
                                        <td class="py-2 pr-4">{{ $version->is_relevant_change ? 'Inhoudelijk relevant' : 'Redactioneel' }}</td>
                                        <td class="py-2 text-right">
                                            <a href="{{ route('admin.info_cards.version', [$card->id, $version->id]) }}" target="_blank" rel="noopener" class="text-brandColor hover:underline">Bekijk versie {{ $version->version }}</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </section>
        @endforeach

        @if ($canEdit && $missingLanguages !== [])
            <div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <x-admin::form :action="route('admin.info_cards.variants.store', $card->id)" method="POST">
                    <p class="mb-2 text-base font-semibold dark:text-gray-300">Taal toevoegen</p>

                    <x-adminc::components.field
                        type="select"
                        name="language"
                        value="{{ old('language', $missingLanguages[0]->value) }}"
                        rules="required"
                        label="Taal"
                    >
                        @foreach ($missingLanguages as $language)
                            <option value="{{ $language->value }}">{{ $language->label() }}</option>
                        @endforeach
                    </x-adminc::components.field>

                    @include('adminc.info_cards.partials.content-editor', ['value' => null])

                    <button type="submit" class="primary-button mt-4">Taal toevoegen als concept</button>
                </x-admin::form>
            </div>
        @endif
    </div>
</x-admin::layouts>
