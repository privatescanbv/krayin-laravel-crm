<x-admin::layouts>
    <x-slot:title>
        @lang('admin::app.layouts.audit_log')
    </x-slot>

    <div class="mb-5 grid gap-1.5">
        <x-admin::breadcrumbs name="settings.audit_log" />

        <p class="text-2xl font-semibold dark:text-white">@lang('admin::app.layouts.audit_log')</p>

        <p class="text-gray-600 dark:text-gray-300">
            Alle systeemregels: wijzigingen per entiteit en de afgeschermde audits (verzekering, verliesredenen).
            Bij verzekeringsgegevens staat alleen welk veld is gewijzigd; de waarden staan in de historie bij de persoon of order.
            Het openen van dit logboek wordt ook vastgelegd.
        </p>
    </div>

    <x-admin::datagrid :src="route('admin.settings.audit_log.index')" />
</x-admin::layouts>
