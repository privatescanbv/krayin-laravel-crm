@php
    $card = $variant->infoCard;
@endphp

<x-admin::layouts>
    <x-slot:title>
        Concept bewerken
    </x-slot>

    <x-admin::form :action="route('admin.info_cards.variants.update', [$card->id, $variant->language])" method="POST">
        @method('PUT')

        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                <div class="flex flex-col gap-2">
                    <x-admin::breadcrumbs name="info_cards.show" :entity="$card" />

                    <div class="text-xl font-bold dark:text-gray-300">
                        Concept bewerken: <span v-pre>{{ $card->name }}</span> ({{ $variant->languageLabel() }})
                    </div>
                </div>

                <button type="submit" class="primary-button">Opslaan als concept</button>
            </div>

            @include('adminc.components.validation-errors')

            <div class="box-shadow flex flex-col gap-2 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                @if ($variant->draftIsUnreadable())
                    <p class="rounded-md border border-red-300 bg-red-50 p-3 text-sm font-medium text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
                        Inhoud niet leesbaar. Laat je het veld leeg, dan blijft de opgeslagen inhoud staan.
                    </p>
                @endif

                @if ($variant->latestVersion)
                    <p class="text-sm text-gray-600 dark:text-gray-400">
                        Versie {{ $variant->latestVersion->version }} blijft voor patiënten zichtbaar tot je dit concept publiceert.
                    </p>
                @endif

                @include('adminc.info_cards.partials.content-editor', ['value' => $variant->draft_content])
            </div>
        </div>
    </x-admin::form>
</x-admin::layouts>
