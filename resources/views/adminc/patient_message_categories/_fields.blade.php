<div class="box-shadow rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
    <x-adminc::components.field
        type="text"
        name="name"
        value="{{ old('name', $category?->name) }}"
        rules="required|min:1|max:100"
        :label="trans('admin::app.settings.patient_message_categories.name')"
        :placeholder="trans('admin::app.settings.patient_message_categories.name')"
    />

    <x-adminc::components.field
        type="number"
        name="sort_order"
        value="{{ old('sort_order', $category?->sort_order ?? 0) }}"
        :label="trans('admin::app.settings.patient_message_categories.sort_order')"
    />

    <x-adminc::components.field
        type="switch"
        name="is_active"
        value="1"
        :checked="(bool) old('is_active', $category?->is_active ?? true)"
        :label="trans('admin::app.settings.patient_message_categories.is_active')"
    />
</div>
