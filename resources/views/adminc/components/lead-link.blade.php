@props([
    'leadId',
    'fragment' => '',
    'deletedClass' => 'text-gray-500 italic dark:text-gray-400',
])
@php
    use App\Support\LeadReference;

    $ref = LeadReference::presentation((int) $leadId, $fragment);
@endphp

@if ($ref['url'])
    <a href="{{ $ref['url'] }}" {{ $attributes }}>{{ $slot->isEmpty() ? $ref['name'] : $slot }}</a>
@else
    <span {{ $attributes->merge(['class' => trim($attributes->get('class').' '.$deletedClass)]) }}>
        {{ $slot->isEmpty() ? $ref['name'] : $slot }}
    </span>
@endif