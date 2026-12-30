@props(['title'])

{{-- One part of "Gedeelde toegang" on the person page (ticket #795); hidden by the caller when it has no rows. --}}
<div {{ $attributes->merge(['class' => 'rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900']) }}>
    <div class="pb-2 text-sm font-semibold text-gray-900 dark:text-gray-100">
        {{ $title }}
    </div>

    <div class="flex flex-col divide-y divide-gray-100 text-sm dark:divide-gray-800">
        {{ $slot }}
    </div>
</div>
