@props([
    'amount' => null,
])

{{-- Empty = onbekend, 0 = geen vergoeding. Eén wrapper zodat veld en uitleg in een grid één cel vormen. --}}
<div>
    <x-adminc::components.field
        type="text"
        name="insurance_reimbursement"
        label="Vergoeding zorgverzekeraar (€)"
        value="{{ old('insurance_reimbursement', App\Support\Insurance\ReimbursementAmount::forInput($amount)) }}"
        placeholder="Onbekend"
        inputmode="decimal"
        autocomplete="off"
    />
    <p class="-mt-2 text-xs text-gray-500 dark:text-gray-400">Laat leeg als de vergoeding nog onbekend is. Vul 0 in als er geen vergoeding is.</p>
</div>
