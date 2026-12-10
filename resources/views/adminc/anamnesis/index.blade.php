@props(['person'])
@php
    $history = app(\App\Services\Anamnesis\PersonAnamnesisHistoryBuilder::class)->forPerson($person);
@endphp

<x-adminc::anamnesis.person-history :history="$history" />
