@props([
    'url' => null,
    'label',
    'deleted' => false,
    'deletedClass' => 'text-gray-500 italic dark:text-gray-400',
])

@if ($url && ! $deleted)
    <a href="{{ $url }}" {{ $attributes }}>{{ $label }}</a>
@else
    <span {{ $attributes->merge(['class' => trim($attributes->get('class').' '.$deletedClass)]) }}>{{ $label }}</span>
@endif