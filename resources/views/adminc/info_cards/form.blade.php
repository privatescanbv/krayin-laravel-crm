@php
    $title = $card ? 'Infokaart bewerken' : 'Nieuwe infokaart';
    $selectedProducts = collect(old('product_ids', $card?->products->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id)->all();
    $selectedGroups = collect(old('product_group_ids', $card?->productGroups->pluck('id')->all() ?? []))->map(fn ($id) => (int) $id)->all();
    $selectClass = 'w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-600 dark:border-gray-600 dark:bg-gray-800 dark:text-white';
@endphp

<x-admin::layouts>
    <x-slot:title>
        {{ $title }}
    </x-slot>

    <x-admin::form
        :action="$card ? route('admin.info_cards.update', $card->id) : route('admin.info_cards.store')"
        method="POST"
    >
        @if ($card)
            @method('PUT')
        @endif

        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                <div class="flex flex-col gap-2">
                    @if ($card)
                        <x-admin::breadcrumbs name="info_cards.edit" :entity="$card" />
                    @else
                        <x-admin::breadcrumbs name="info_cards.create" />
                    @endif

                    <div class="text-xl font-bold dark:text-gray-300">{{ $title }}</div>
                </div>

                <button type="submit" class="primary-button">Opslaan als concept</button>
            </div>

            @include('adminc.components.validation-errors')

            <div class="box-shadow flex flex-col gap-1 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <x-adminc::components.field
                    type="text"
                    name="name"
                    value="{{ old('name', $card?->name) }}"
                    rules="required|max:255"
                    label="Naam"
                />

                <x-admin::form.control-group>
                    <x-admin::form.control-group.label for="description">Korte omschrijving</x-admin::form.control-group.label>
                    @if ($card?->descriptionIsUnreadable())
                        <p class="mb-1 text-sm font-medium text-red-700 dark:text-red-300">
                            Omschrijving niet leesbaar. Een leeg veld laat de opgeslagen omschrijving staan.
                        </p>
                    @endif
                    <x-admin::form.control-group.control
                        type="textarea"
                        id="description"
                        name="description"
                        rules="max:500"
                        label="Korte omschrijving"
                        :value="$card?->description"
                        rows="3"
                    />
                    <x-admin::form.control-group.error control-name="description" />
                </x-admin::form.control-group>

                <x-adminc::components.field
                    type="select"
                    name="template"
                    value="{{ old('template', $card?->template->value) }}"
                    rules="required"
                    label="Template"
                >
                    <option value="">Kies een template</option>
                    @foreach ($templates as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </x-adminc::components.field>

                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label for="product_ids" class="mb-1.5 block text-xs font-medium text-gray-800 dark:text-white">Producten</label>
                        <select id="product_ids" name="product_ids[]" multiple size="10" class="{{ $selectClass }}">
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected(in_array($product->id, $selectedProducts, true)) v-pre>{{ $product->name }}</option>
                            @endforeach
                        </select>
                        @error('product_ids.*')<p class="mt-1 text-xs italic text-status-expired-text">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="product_group_ids" class="mb-1.5 block text-xs font-medium text-gray-800 dark:text-white">Productgroepen</label>
                        <select id="product_group_ids" name="product_group_ids[]" multiple size="10" class="{{ $selectClass }}">
                            @foreach ($productGroups as $group)
                                <option value="{{ $group['id'] }}" @selected(in_array($group['id'], $selectedGroups, true)) v-pre>{{ $group['name'] }}</option>
                            @endforeach
                        </select>
                        @error('product_group_ids.*')<p class="mt-1 text-xs italic text-status-expired-text">{{ $message }}</p>@enderror
                    </div>
                </div>

                <p class="text-xs text-gray-600 dark:text-gray-400">
                    Houd Ctrl (Windows) of Cmd (Mac) ingedrukt om meerdere te kiezen. Een kaart bij een product gaat voor op een kaart bij de productgroep.
                </p>
            </div>

            @unless ($card)
                <div class="box-shadow flex flex-col gap-1 rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <p class="mb-2 text-base font-semibold dark:text-gray-300">Inhoud</p>

                    <x-adminc::components.field
                        type="select"
                        name="language"
                        value="{{ old('language', 'nl') }}"
                        rules="required"
                        label="Taal"
                    >
                        @foreach ($languages as $language)
                            <option value="{{ $language->value }}">{{ $language->label() }}</option>
                        @endforeach
                    </x-adminc::components.field>

                    @include('adminc.info_cards.partials.content-editor', ['value' => null])
                </div>
            @endunless
        </div>
    </x-admin::form>
</x-admin::layouts>
