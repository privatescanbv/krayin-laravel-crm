{{-- "Document opvragen" (ticket PatientPortaal 15): a task published to one person of this sale. --}}
<div>
    <button
        type="button"
        class="flex h-[74px] w-[84px] flex-col items-center justify-center gap-1 rounded-lg border border-transparent bg-activity-task-bg text-center text-xs font-medium text-activity-task-text transition-all hover:border-activity-task-border"
        @click="$refs.documentRequestComponent.openModal()"
    >
        <span class="icon-file text-2xl dark:!text-activity-task-text"></span>

        Document opvragen
    </button>

    <v-document-request
        ref="documentRequestComponent"
        store-url="{{ route('admin.sales-leads.document-requests.store', $salesLead->id) }}"
    ></v-document-request>
</div>

@pushOnce('scripts')
    <script type="text/x-template" id="v-document-request-template">
        <Teleport to="body">
            <x-admin::form
                v-slot="{ meta, errors, handleSubmit }"
                as="div"
                ref="modalForm"
            >
                <form @submit="handleSubmit($event, save)">
                    <x-admin::modal
                        ref="documentRequestModal"
                        position="center"
                    >
                        <x-slot:header>
                            <h3 class="text-base font-semibold dark:text-white">
                                Document opvragen
                            </h3>
                        </x-slot>

                        <x-slot:content>
                            <p class="mb-4 text-sm text-gray-600 dark:text-gray-300">
                                De persoon ziet het verzoek in het patiëntportaal tot het document is geüpload of de taak is afgerond.
                            </p>

                            <x-adminc::components.field
                                type="select"
                                name="person_id"
                                label="Persoon"
                                rules="required"
                            >
                                <option value="">Kies een persoon</option>
                                @foreach ($salesLead->persons as $person)
                                    <option value="{{ $person->id }}" v-pre>{{ $person->name }}</option>
                                @endforeach
                            </x-adminc::components.field>

                            <x-adminc::components.field
                                type="select"
                                name="document_type_id"
                                label="Documenttype"
                                rules="required"
                            >
                                <option value="">Kies een documenttype</option>
                                @foreach (\App\Models\DocumentType::assignable()->ordered()->get() as $documentType)
                                    <option value="{{ $documentType->id }}" v-pre>{{ $documentType->name }}</option>
                                @endforeach
                            </x-adminc::components.field>

                            <x-adminc::components.field
                                type="date"
                                name="due_date"
                                label="Uiterlijk aanleveren op"
                                rules="required"
                                class="!mb-0"
                            />
                        </x-slot>

                        <x-slot:footer>
                            <x-admin::button
                                class="primary-button"
                                title="Opvragen"
                                ::loading="isStoring"
                                ::disabled="isStoring"
                            />
                        </x-slot>
                    </x-admin::modal>
                </form>
            </x-admin::form>
        </Teleport>
    </script>

    <script type="module">
        app.component('v-document-request', {
            template: '#v-document-request-template',

            props: {
                storeUrl: {
                    type: String,
                    required: true,
                },
            },

            data() {
                return {
                    isStoring: false,
                };
            },

            methods: {
                openModal() {
                    this.$refs.documentRequestModal.open();
                },

                save(params, { setErrors, resetForm }) {
                    this.isStoring = true;

                    this.$axios.post(this.storeUrl, {
                        person_id: params.person_id,
                        document_type_id: params.document_type_id,
                        due_date: params.due_date,
                    })
                        .then(response => {
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });

                            this.$emitter.emit('on-activity-added', response.data.data);

                            resetForm();

                            this.$refs.documentRequestModal.close();
                        })
                        .catch(error => {
                            if (error.response?.status === 422) {
                                setErrors(error.response.data.errors);
                            } else {
                                this.$emitter.emit('add-flash', {
                                    type: 'error',
                                    message: error.response?.data?.message || 'Opvragen is niet gelukt. Probeer het opnieuw.',
                                });
                            }
                        })
                        .finally(() => {
                            this.isStoring = false;
                        });
                },
            },
        });
    </script>
@endPushOnce
