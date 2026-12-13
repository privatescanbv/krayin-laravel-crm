@php
    $title = trans('admin::app.settings.health_insurers.'.($insurer ? 'edit-title' : 'create-title'));
@endphp

<x-admin::layouts>
    <x-slot:title>
        {{ $title }}
    </x-slot>

    <x-admin::form
        :action="$insurer ? route('admin.settings.health_insurers.update', $insurer->id) : route('admin.settings.health_insurers.store')"
        method="POST"
    >
        @if ($insurer)
            @method('PUT')
        @endif

        @include('adminc.components.validation-errors')

        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                <div class="flex flex-col gap-2">
                    <x-admin::breadcrumbs :name="$insurer ? 'settings.health_insurers.edit' : 'settings.health_insurers.create'" />

                    <div class="text-xl font-bold dark:text-gray-300">
                        {{ $title }}
                    </div>
                </div>

                <button type="submit" class="primary-button">
                    @lang('admin::app.settings.health_insurers.save-btn')
                </button>
            </div>

            <div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <x-adminc::components.field
                    type="text"
                    name="name"
                    value="{{ old('name', $insurer?->name) }}"
                    rules="required|max:100"
                    :label="trans('admin::app.settings.health_insurers.name')"
                    :placeholder="trans('admin::app.settings.health_insurers.name')"
                />

                <p class="text-sm text-gray-600 dark:text-gray-400">
                    @lang('admin::app.settings.health_insurers.name-hint')
                </p>
            </div>
        </div>
    </x-admin::form>
</x-admin::layouts>
