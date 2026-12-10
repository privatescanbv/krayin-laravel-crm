{{-- Knoppen van een vragenlijstregel; de klik wordt afgehandeld in forms-overview. --}}
@foreach ($actions as $action)
    <button
        type="button"
        class="forms-overview-action secondary-button border text-xs hover:border-neutral-text hover:text-neutral-text"
        data-action="{{ $action['action'] }}"
        data-form-type="{{ $type->value }}"
        @isset($action['title']) title="{{ $action['title'] }}" @endisset
        @if ($action['action'] === 'attach')
            @if (! $type->isDiagnosisForm())
                data-url="{{ route('admin.anamnesis.gvl-form.attach', $attachAnamnesisId) }}"
            @endif
        @else
            data-url="{{ $action['url'] }}"
            data-source-id="{{ $action['source'] }}"
            @if ($action['confirm'])
                data-confirm="{{ $action['confirm'] }}"
            @endif
        @endif
    >{{ $action['label'] }}</button>
@endforeach
