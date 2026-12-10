@php
    $title = trans('admin::app.settings.lost_reasons.'.($reason ? 'edit-title' : 'create-title'));
@endphp

<x-admin::layouts>
    <x-slot:title>
        {{ $title }}
    </x-slot>

    <x-admin::form
        :action="$reason ? route('admin.settings.lost_reasons.update', $reason->id) : route('admin.settings.lost_reasons.store')"
        method="POST"
    >
        @if ($reason)
            @method('PUT')
        @endif

        @include('adminc.components.validation-errors')

        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                <div class="flex flex-col gap-2">
                    <x-admin::breadcrumbs :name="$reason ? 'settings.lost_reasons.edit' : 'settings.lost_reasons.create'" />

                    <div class="text-xl font-bold dark:text-gray-300">
                        {{ $title }}
                    </div>
                </div>

                <button type="submit" class="primary-button">
                    @lang('admin::app.settings.lost_reasons.save-btn')
                </button>
            </div>

            <div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                <x-adminc::components.field
                    type="text"
                    name="label"
                    value="{{ old('label', $reason?->label) }}"
                    rules="required|max:100"
                    :label="trans('admin::app.settings.lost_reasons.label')"
                    :placeholder="trans('admin::app.settings.lost_reasons.label')"
                />

                <p class="text-sm text-gray-600 dark:text-gray-400">
                    @lang('admin::app.settings.lost_reasons.label-hint')
                </p>

                @if ($reason)
                    <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">
                        @lang('admin::app.settings.lost_reasons.code'): <code v-pre>{{ $reason->code }}</code>
                    </p>
                @endif
            </div>
        </div>
    </x-admin::form>
</x-admin::layouts>
