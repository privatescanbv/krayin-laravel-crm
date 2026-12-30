{{--
    Info cards linked to an order (ticket #282), tab Algemeen of the order. Shows the linked cards; whoever may edit the
    order (ACL orders.edit) can add or remove them. Only the relation is stored: the patient always gets the latest
    publication in their language.
--}}
@php
    $linkedCards = $order->infoCards()->with('variants.latestVersion')->get();
    $canEditOrder = bouncer()->hasPermission('orders.edit');
    $availableCards = $canEditOrder
        ? \App\Models\InfoCard::query()->published()->whereNotIn('id', $linkedCards->pluck('id'))->orderBy('name')->get(['id', 'name'])
        : collect();
@endphp

<div id="infokaarten" class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
    <h4 class="mb-4 font-semibold text-gray-800 dark:text-white">Infokaarten</h4>

    @if ($linkedCards->isEmpty())
        <p class="text-sm text-gray-500 dark:text-gray-400">Geen infokaarten gekoppeld.</p>
    @else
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
        <form method="POST" action="{{ route('admin.orders.info_cards.store', $order->id) }}" class="mt-4 flex flex-col gap-1">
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
    @endif
</div>
