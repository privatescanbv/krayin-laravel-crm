@props(['person', 'conversations'])

@php
    $categories = \App\Models\PatientMessageCategory::query()->active()->get();
    $sales = $person->sales_leads->load('department', 'lead.department');
@endphp

<div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
    <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Patiëntberichten</h3>
    <p class="text-sm text-gray-500 dark:text-gray-400">Gesprekken via het patiëntportaal, met onderwerp, categorie en sales.</p>
</div>

<div class="rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900">
    @if ($conversations->isEmpty())
        <p class="p-4 text-sm text-gray-500 dark:text-gray-300">Nog geen gesprekken met deze persoon.</p>
    @else
        <table class="w-full text-left text-sm">
            <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-300">
                <tr>
                    <th class="px-4 py-2 font-medium">Onderwerp</th>
                    <th class="px-4 py-2 font-medium">Categorie</th>
                    <th class="px-4 py-2 font-medium">Sales</th>
                    <th class="px-4 py-2 font-medium">Status</th>
                    <th class="px-4 py-2 font-medium">Laatste bericht</th>
                    <th class="px-4 py-2 font-medium">Ongelezen</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($conversations as $conversation)
                    <tr class="border-b last:border-0 dark:border-gray-800 dark:text-gray-300">
                        <td class="px-4 py-2">
                            <a href="{{ route('admin.activities.view', $conversation->id) }}" class="text-brandColor hover:underline">
                                {{ $conversation->title }}
                            </a>
                        </td>
                        <td class="px-4 py-2">{{ $conversation->patientMessageCategory?->name ?? 'Geen' }}</td>
                        <td class="px-4 py-2">
                            @if ($conversation->salesLead)
                                <a href="{{ route('admin.sales-leads.view', $conversation->salesLead->id) }}" class="text-brandColor hover:underline">
                                    {{ $conversation->salesLead->name }}
                                </a>
                            @else
                                Geen
                            @endif
                        </td>
                        <td class="px-4 py-2">{{ $conversation->is_done ? 'Afgehandeld' : 'Open' }}</td>
                        <td class="px-4 py-2">{{ $conversation->last_message_at?->format('d-m-Y H:i') ?? 'Geen berichten' }}</td>
                        <td class="px-4 py-2">{{ $conversation->unread_count ?: '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>

@if (bouncer()->hasPermission('activities.create'))
    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <h4 class="mb-3 font-semibold text-gray-900 dark:text-white">Nieuw gesprek</h4>

        <x-admin::form :action="route('admin.contacts.persons.activities.store', $person->id)" method="POST">
            <x-adminc::components.field
                type="text"
                name="subject"
                value="{{ old('subject') }}"
                rules="required|max:150"
                label="Onderwerp"
            />

            <x-adminc::components.field type="select" name="category" rules="required" label="Categorie" value="{{ old('category') }}">
                <option value="">Kies een categorie</option>
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected(old('category') == $category->id)>{{ $category->name }}</option>
                @endforeach
            </x-adminc::components.field>

            <x-adminc::components.field type="select" name="sale_id" label="Sales (optioneel)" value="{{ old('sale_id') }}">
                <option value="">Geen sales</option>
                @foreach ($sales as $sale)
                    <option value="{{ $sale->id }}" @selected(old('sale_id') == $sale->id)>
                        {{ $sale->name }}{{ $sale->getDepartment() ? ' ('.$sale->getDepartment()->name.')' : '' }}
                    </option>
                @endforeach
            </x-adminc::components.field>

            <x-adminc::components.field
                type="textarea"
                name="body"
                value="{{ old('body') }}"
                label="Eerste bericht (optioneel)"
            />

            <button type="submit" class="primary-button">Gesprek starten</button>
        </x-admin::form>
    </div>
@endif
