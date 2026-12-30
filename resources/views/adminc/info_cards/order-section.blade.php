{{--
    Info cards of an order (ticket #282), section Infokaarten in the left menu of the order. Until the first confirmation it shows which cards the
    products select automatically; after that the linked cards, which are what the patient sees. Whoever may edit the
    order (ACL orders.edit) can add or remove cards by hand. Only the relation is stored: the patient always gets the latest
    publication in their language. Expects $infoCards of OrderInfoCardService::overview().
--}}
@php
    ['linked' => $linkedCards, 'selected' => $selectedCards, 'warnings' => $warnings] = $infoCards;
    $canEditOrder = bouncer()->hasPermission('orders.edit');
    $availableCards = $canEditOrder
        ? \App\Models\InfoCard::query()->published()->whereNotIn('id', $linkedCards->pluck('id'))->orderBy('name')->get(['id', 'name'])
        : collect();
    $hasSelection = $selectedCards !== [] || $warnings !== [];
@endphp

<div id="infokaarten" class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
    <details class="mb-4">
        <summary class="flex cursor-pointer list-none items-center gap-2">
            <h4 class="font-semibold text-gray-800 dark:text-white">Infokaarten</h4>
            <span class="icon-info text-xl text-gray-500 dark:text-gray-400" aria-hidden="true"></span>
            <span class="sr-only">Uitleg over infokaarten bij een order</span>
        </summary>
        <div class="mt-2 flex flex-col gap-2 rounded-md bg-gray-50 p-3 text-sm text-gray-600 dark:bg-gray-800 dark:text-gray-300">
            <p>Het CRM kiest de infokaarten automatisch op basis van de producten. Bij het bevestigen van de order worden ze gekoppeld en zijn ze beschikbaar voor het patiëntportaal.</p>
            <p>Wordt er later een nieuwe versie van een kaart gepubliceerd, dan geldt die direct ook voor deze order. Opnieuw koppelen is niet nodig.</p>
            <p><a href="{{ route('admin.manual.sales') }}#infokaart-nieuwe-versies" target="_blank" rel="noopener" class="text-brandColor hover:underline">Lees meer over nieuwe versies en bestaande orders</a></p>
        </div>
    </details>

    @if ($hasSelection)
        <div class="mb-4 text-sm text-gray-800 dark:text-gray-300">
            <p class="mb-2 text-gray-600 dark:text-gray-400">Worden bij het bevestigen gekoppeld:</p>
            @include('adminc.info_cards.partials.selection')
        </div>
    @endif

    @if ($linkedCards->isEmpty())
        @unless ($hasSelection)
            <p class="text-sm text-gray-500 dark:text-gray-400">Geen infokaarten gekoppeld.</p>
        @endunless
    @else
        <p class="text-sm text-gray-600 dark:text-gray-400">Gekoppeld aan deze order:</p>
        <ul class="flex flex-col divide-y divide-gray-100 text-sm dark:divide-gray-800">
            @foreach ($linkedCards as $card)
                <li class="flex items-center justify-between gap-4 py-2" data-order-info-card="{{ $card->id }}">
                    <div class="flex flex-col">
                        @if (bouncer()->hasPermission('info_cards.view'))
                            <a href="{{ route('admin.info_cards.show', $card->id) }}" class="font-medium text-brandColor hover:underline" v-pre>{{ $card->name }}</a>
                        @else
                            <span class="font-medium text-gray-800 dark:text-white" v-pre>{{ $card->name }}</span>
                        @endif
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $card->pivot->source === \App\Services\InfoCards\OrderInfoCardService::SOURCE_AUTOMATIC ? 'Automatisch bij orderbevestiging' : 'Handmatig toegevoegd' }}
                            · {{ $card->variants->filter(fn ($variant) => $variant->latestVersion)->map->languageLabel()->implode(', ') ?: 'geen gepubliceerde taal' }}
                        </span>
                    </div>

                    @if ($canEditOrder)
                        <form method="POST" action="{{ route('admin.orders.info_cards.destroy', [$order->id, $card->id]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="secondary-button text-xs">Verwijderen</button>
                        </form>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if ($canEditOrder)
        <details class="mt-4" @if ($errors->has('info_card_id')) open @endif>
        <summary class="cursor-pointer text-sm text-brandColor hover:underline">Handmatig een extra infokaart toevoegen</summary>
        <form method="POST" action="{{ route('admin.orders.info_cards.store', $order->id) }}" class="mt-2 flex flex-col gap-1">
            @csrf
            <label for="order-info-card-id" class="text-xs font-medium text-gray-800 dark:text-white">Infokaart toevoegen</label>
            <div class="flex flex-wrap items-center gap-2">
                <select id="order-info-card-id" name="info_card_id" class="min-w-64 rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-600 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                    <option value="">Kies een gepubliceerde infokaart</option>
                    @foreach ($availableCards as $availableCard)
                        <option value="{{ $availableCard->id }}" @selected((int) old('info_card_id') === $availableCard->id) v-pre>{{ $availableCard->name }}</option>
                    @endforeach
                </select>
                <button type="submit" class="secondary-button">Toevoegen</button>
            </div>
            @error('info_card_id')<p class="text-xs italic text-status-expired-text">{{ $message }}</p>@enderror
        </form>
        </details>
    @endif
</div>
