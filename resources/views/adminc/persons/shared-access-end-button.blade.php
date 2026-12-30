@props(['action', 'label', 'title'])

{{-- "Intrekken" or "Annuleren" on "Gedeelde toegang" (ticket #795): asks for confirmation, then posts the form. --}}
<v-shared-access-end-button
    action="{{ $action }}"
    label="{{ $label }}"
    title="{{ $title }}"
    message="{{ \App\Http\Controllers\Admin\Contacts\PersonSharedAccessController::CONFIRMATION }}"
></v-shared-access-end-button>

@pushOnce('scripts', 'shared-access-end-button')
    <script type="text/x-template" id="v-shared-access-end-button-template">
        <form :action="action" method="POST" ref="form" class="shrink-0">
            <input type="hidden" name="_token" value="{{ csrf_token() }}">

            <button
                type="button"
                class="secondary-button border border-red-100 text-status-expired-text hover:border-error hover:bg-red-50 dark:border-red-700 dark:text-red-300 dark:hover:bg-red-950"
                :disabled="isSubmitting"
                @click="confirm"
            >
                @{{ label }}
            </button>
        </form>
    </script>

    <script type="module">
        app.component('v-shared-access-end-button', {
            template: '#v-shared-access-end-button-template',

            props: {
                action: { type: String, required: true },
                label: { type: String, required: true },
                title: { type: String, required: true },
                message: { type: String, required: true },
            },

            data() {
                return { isSubmitting: false };
            },

            methods: {
                confirm() {
                    this.$emitter.emit('open-confirm-modal', {
                        title: this.title,
                        message: this.message,
                        options: {
                            btnDisagree: 'Terug',
                            btnAgree: this.label,
                        },
                        agree: () => {
                            this.isSubmitting = true;
                            this.$refs.form.submit();
                        },
                    });
                },
            },
        });
    </script>
@endPushOnce
