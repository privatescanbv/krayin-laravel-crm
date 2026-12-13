<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.settings.health_insurers.title')
    </x-slot>

    <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-2">
                <x-admin::breadcrumbs name="settings.health_insurers" />

                <div class="text-xl font-bold dark:text-gray-300">
                    @lang('admin::app.settings.health_insurers.title')
                </div>
            </div>

            <a href="{{ route('admin.settings.health_insurers.create') }}" class="primary-button">
                @lang('admin::app.settings.health_insurers.create-btn')
            </a>
        </div>

        <div class="box-shadow rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900">
            <table class="w-full text-left text-sm dark:text-gray-300">
                <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-400">
                    <tr>
                        <th class="p-4">@lang('admin::app.settings.health_insurers.name')</th>
                        <th class="p-4">@lang('admin::app.settings.health_insurers.status')</th>
                        <th class="p-4 text-right">@lang('admin::app.settings.health_insurers.actions')</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($insurers as $insurer)
                        <tr class="border-b hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-950">
                            <td class="p-4 font-medium [overflow-wrap:anywhere]" v-pre>{{ $insurer->name }}</td>
                            <td class="p-4">
                                @lang($insurer->is_active ? 'admin::app.settings.health_insurers.active' : 'admin::app.settings.health_insurers.inactive')
                            </td>
                            <td class="flex items-center justify-end gap-2 p-4">
                                <a
                                    href="{{ route('admin.settings.health_insurers.edit', $insurer->id) }}"
                                    class="icon-edit cursor-pointer rounded-md p-1.5 text-2xl hover:bg-gray-200 dark:hover:bg-gray-800"
                                    title="@lang('admin::app.settings.health_insurers.edit')"
                                    aria-label="@lang('admin::app.settings.health_insurers.edit')"
                                ></a>

                                <form method="POST" action="{{ route($insurer->is_active ? 'admin.settings.health_insurers.deactivate' : 'admin.settings.health_insurers.activate', $insurer->id) }}">
                                    @csrf
                                    <button type="submit" class="secondary-button">
                                        @lang($insurer->is_active ? 'admin::app.settings.health_insurers.deactivate' : 'admin::app.settings.health_insurers.activate')
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-admin::layouts>
