{{-- Zorgverzekeraar and policy number of a person; shared by the person edit and the lead-to-person sync screen. --}}
    <!-- Zorgverzekeraar and policy number -->
    <div class="grid grid-cols-2 items-end gap-4">
        <x-adminc::components.field
            type="select"
            name="health_insurer_id"
            label="Zorgverzekeraar"
            value="{{ old('health_insurer_id', $entity?->health_insurer_id ?? '') }}"
        >
            <option value="">Geen zorgverzekeraar</option>

            @foreach (App\Models\HealthInsurer::selectable($entity?->health_insurer_id) as $insurer)
                <option value="{{ $insurer->id }}">{{ $insurer->name }}{{ $insurer->is_active ? '' : ' (niet meer actief)' }}</option>
            @endforeach
        </x-adminc::components.field>

        <x-adminc::components.field
            type="text"
            name="insurance_policy_number"
            label="Polisnummer"
            value="{{ old('insurance_policy_number', $entity?->insurance_policy_number ?? '') }}"
            placeholder="fake-text-anti-autocomplete"
        />
    </div>
