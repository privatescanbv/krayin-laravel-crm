<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.settings.lost_reasons.title')
    </x-slot>

    <div class="flex flex-col gap-4">
        <div class="flex items-center justify-between rounded-lg border bg-white px-4 py-2 text-sm dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300">
            <div class="flex flex-col gap-2">
                <x-admin::breadcrumbs name="settings.lost_reasons" />

                <div class="text-xl font-bold dark:text-gray-300">
                    @lang('admin::app.settings.lost_reasons.title')
                </div>
            </div>

            <a href="{{ route('admin.settings.lost_reasons.create') }}" class="primary-button">
                @lang('admin::app.settings.lost_reasons.create-btn')
            </a>
        </div>

        <div class="box-shadow rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900">
            <table class="w-full text-left text-sm dark:text-gray-300">
                <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-400">
                    <tr>
                        <th class="p-4">@lang('admin::app.settings.lost_reasons.label')</th>
                        <th class="p-4">@lang('admin::app.settings.lost_reasons.code')</th>
                        <th class="p-4 text-right">@lang('admin::app.settings.lost_reasons.actions')</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach ($reasons as $reason)
                        <tr class="border-b hover:bg-gray-50 dark:border-gray-800 dark:hover:bg-gray-950">
                            <td class="p-4 font-medium [overflow-wrap:anywhere]" v-pre>{{ $reason->label }}</td>
                            <td class="p-4"><code v-pre>{{ $reason->code }}</code></td>
                            <td class="p-4 text-right">
                                <a
                                    href="{{ route('admin.settings.lost_reasons.edit', $reason->id) }}"
                                    class="icon-edit cursor-pointer rounded-md p-1.5 text-2xl hover:bg-gray-200 dark:hover:bg-gray-800"
                                    title="@lang('admin::app.settings.lost_reasons.edit')"
                                    aria-label="@lang('admin::app.settings.lost_reasons.edit')"
                                ></a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="box-shadow rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900">
            <p class="px-4 pt-4 text-base font-semibold dark:text-gray-300">
                @lang('admin::app.settings.lost_reasons.history.title')
            </p>

            <table class="w-full text-left text-sm dark:text-gray-300">
                <thead class="border-b text-gray-600 dark:border-gray-800 dark:text-gray-400">
                    <tr>
                        <th class="p-4">@lang('admin::app.settings.lost_reasons.history.when')</th>
                        <th class="p-4">@lang('admin::app.settings.lost_reasons.history.who')</th>
                        <th class="p-4">@lang('admin::app.settings.lost_reasons.history.what')</th>
                        <th class="p-4">@lang('admin::app.settings.lost_reasons.history.old')</th>
                        <th class="p-4">@lang('admin::app.settings.lost_reasons.history.new')</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($history as $entry)
                        <tr class="border-b dark:border-gray-800">
                            <td class="p-4">{{ $entry->created_at->timezone('Europe/Amsterdam')->format('d-m-Y H:i') }}</td>
                            <td class="p-4 [overflow-wrap:anywhere]" v-pre>{{ $actors->get($entry->additional['actor']['id'] ?? null)?->name ?? '#'.($entry->additional['actor']['id'] ?? '?') }}</td>
                            <td class="p-4">{{ $entry->title }}</td>
                            <td class="p-4 [overflow-wrap:anywhere]" v-pre>{{ $entry->additional['old']['label'] ?? '' }}</td>
                            <td class="p-4 [overflow-wrap:anywhere]" v-pre>{{ $entry->additional['new']['label'] ?? '' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td class="p-4 text-gray-500" colspan="5">@lang('admin::app.settings.lost_reasons.history.empty')</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>

            <div class="p-4">{{ $history->links() }}</div>
        </div>
    </div>
</x-admin::layouts>
