<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.settings.patient_message_categories.edit-title')
    </x-slot>

    <x-admin::form :action="route('admin.settings.patient_message_categories.update', $patient_message_category->id)" method="POST">
        @method('PUT')
        @include('adminc.components.validation-errors')
        <div class="flex flex-col gap-4">
            <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
                <div class="flex flex-col gap-2">
                    <x-admin::breadcrumbs name="settings.patient_message_categories.edit" />

                    <div class="text-xl font-bold dark:text-gray-300">
                        @lang('admin::app.settings.patient_message_categories.edit-title')
                    </div>
                </div>

                <div class="flex items-center gap-x-2.5">
                    <button type="submit" class="primary-button">
                        @lang('admin::app.settings.patient_message_categories.save-btn')
                    </button>
                </div>
            </div>

            @include('adminc.patient_message_categories._fields', ['category' => $patient_message_category])
        </div>
    </x-admin::form>
</x-admin::layouts>
