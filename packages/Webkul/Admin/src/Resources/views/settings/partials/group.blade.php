{{-- One settings group: title, info and a card per child. $tiles: list of ['url', 'icon', 'name', 'info']. --}}
<div>
    <div class="grid gap-1">
        <p class="font-semibold text-gray-600 dark:text-gray-300">
            {{ $name }}
        </p>

        <p class="text-gray-600 dark:text-gray-300">
            {{ $info }}
        </p>
    </div>

    <div class="box-shadow max-1580:grid-cols-3 mt-2 grid grid-cols-4 flex-wrap justify-between gap-x-12 gap-y-6 rounded bg-white p-4 dark:bg-gray-900 max-xl:grid-cols-2 max-lg:gap-y-4 max-sm:grid-cols-1">
        @foreach ($tiles as $tile)
            <a
                class="flex max-w-[360px] items-center gap-2 rounded-lg p-2 transition-all hover:bg-neutral-bg dark:hover:bg-gray-950"
                href="{{ $tile['url'] }}"
            >
                @if ($tile['icon'])
                    <div class="rounded-lg bg-neutral-bg p-3 dark:bg-gray-800">
                        <i class="{{ $tile['icon'] }} text-3xl"></i>
                    </div>
                @endif

                <div class="grid">
                    <p class="mb-1.5 text-base font-semibold text-gray-800 dark:text-white">
                        {{ $tile['name'] }}
                    </p>

                    <p class="text-xs text-gray-600 dark:text-gray-300">
                        {{ $tile['info'] }}
                    </p>
                </div>
            </a>
        @endforeach
    </div>
</div>
