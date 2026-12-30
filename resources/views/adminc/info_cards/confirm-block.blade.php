{{--
    Ticket #282, confirm page of an order: which info cards the confirmation adds, where they were found and the
    warnings (missing card, only a draft, missing language). Warnings never block the confirmation.
--}}
<div id="infokaarten" class="rounded-lg border bg-white p-4 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
    <h3 class="mb-2 text-base font-semibold text-gray-900 dark:text-white">Infokaarten</h3>

    @if ($linkedInfoCards !== null)
        <p class="mb-2 text-gray-600 dark:text-gray-400">
            De infokaarten zijn bij de eerste bevestiging vastgelegd. Opnieuw bevestigen voegt niets toe;
            <a href="{{ route('admin.orders.view', $order->id) }}#infokaarten" class="text-brandColor hover:underline">beheer de infokaarten bij de order</a>.
        </p>
        <ul class="list-disc pl-5">
            @forelse ($linkedInfoCards as $card)
                <li v-pre>{{ $card->name }}</li>
            @empty
                <li>Geen infokaarten gekoppeld.</li>
            @endforelse
        </ul>
    @else
        <p class="mb-2 text-gray-600 dark:text-gray-400">Bij het bevestigen worden deze infokaarten aan de order gekoppeld:</p>
        @include('adminc.info_cards.partials.selection', ['selectedCards' => $infoCardSelection->cards(), 'warnings' => $infoCardSelection->warnings()])
    @endif

    <p>
        Algemene voorwaarden: <a href="{{ \App\Support\GeneralTermsLink::url() }}" target="_blank" rel="noopener" class="text-brandColor hover:underline">{{ \App\Support\GeneralTermsLink::url() }}</a>
        (de bevestigingsmail bevat deze link altijd).
    </p>
</div>
