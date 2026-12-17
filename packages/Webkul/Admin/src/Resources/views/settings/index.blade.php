<x-admin::layouts>
    <!-- Title of the page. -->
    <x-slot:title>
        @lang('admin::app.settings.title')
    </x-slot>

    <x-admin::breadcrumbs name="settings" />

    <!-- Heading of the page -->
    <div class="mb-7 flex items-center justify-between">
        <p class="py-3 text-xl font-bold text-gray-800 dark:text-white">
            @lang('admin::app.settings.title')
        </p>
    </div>

    <!-- Page Content -->
    <div class="grid gap-y-8">
        @foreach (menu()->getAdminMenuByKey('settings')->getChildren() as $setting)
            @include('admin::settings.partials.group', [
                'name'  => $setting->getName(),
                'info'  => $setting->getInfo(),
                'tiles' => collect($setting->getChildren())->map(fn ($child) => [
                    'url'  => $child->getUrl(),
                    'icon' => $child->getIcon(),
                    'name' => $child->getName(),
                    'info' => $child->getInfo(),
                ]),
            ])
        @endforeach

        {{-- Former "Configuratie" page (core_config): same page, own permission. --}}
        @if (bouncer()->hasPermission('configuration'))
            @foreach (system_config()->getItems() as $item)
                @include('admin::settings.partials.group', [
                    'name'  => $item->getName(),
                    'info'  => $item->getInfo(),
                    'tiles' => collect($item->getChildren())->map(fn ($child, $key) => [
                        'url'  => $child->route ? $child->getUrl() : route('admin.configuration.index', $item->getKey().'/'.$key),
                        'icon' => $child->getIcon(),
                        'name' => $child->getName(),
                        'info' => $child->getInfo(),
                    ]),
                ])
            @endforeach
        @endif
    </div>
</x-admin::layouts>
