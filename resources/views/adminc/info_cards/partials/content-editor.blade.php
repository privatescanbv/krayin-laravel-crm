{{-- Rich text content of one language of an info card. Never filled from old input: content is not kept in the session. --}}
<x-admin::form.control-group class="!mb-0">
    <x-admin::form.control-group.label for="content">Inhoud</x-admin::form.control-group.label>
    <x-admin::form.control-group.control
        type="textarea"
        id="content"
        name="content"
        :tinymce="true"
        :value="$value"
        label="Inhoud"
    />
    <x-admin::form.control-group.error control-name="content" />
    <p class="mt-1 text-xs text-gray-600 dark:text-gray-400">
        Opslaan maakt een concept. Patiënten zien alleen een gepubliceerde versie.
    </p>
</x-admin::form.control-group>
