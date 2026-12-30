{{--
    The automatic selection of an order that is not confirmed yet (ticket #282): the cards, where they were found and the
    warnings. Used on the confirm page and on the order. Expects $selectedCards and $warnings of InfoCardSelection.
--}}
<ul class="mb-2 list-disc pl-5">
    @forelse ($selectedCards as $selected)
        <li data-selected-info-card="{{ $selected['card']->id }}">
            @if (bouncer()->hasPermission('info_cards.view'))
                <a href="{{ route('admin.info_cards.show', $selected['card']->id) }}" class="font-medium text-brandColor hover:underline" v-pre>{{ $selected['card']->name }}</a>
            @else
                <span class="font-medium" v-pre>{{ $selected['card']->name }}</span>
            @endif
            <span class="ml-1 text-gray-500 dark:text-gray-400" v-pre>(gevonden via {{ implode(', ', $selected['found_via']) }})</span>
        </li>
    @empty
        <li>Geen infokaarten.</li>
    @endforelse
</ul>

@if ($warnings !== [])
    <div class="mb-2 rounded-md border border-amber-300 bg-amber-50 p-3 text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100" role="status">
        <p class="mb-1 font-semibold">Let op (de bevestiging gaat gewoon door):</p>
        <ul class="list-disc pl-5">
            @foreach ($warnings as $warning)
                <li data-warning="{{ $warning['type'] }}" v-pre>{{ $warning['message'] }}</li>
            @endforeach
        </ul>
    </div>
@endif
