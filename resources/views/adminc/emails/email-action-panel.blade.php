@php
    use App\Services\Mail\EmailLinkAuditLog;
    use App\Services\Mail\EmailLlmLinkingService;
    use Webkul\Email\Enums\EmailFolderEnum;
    use Webkul\Email\Models\Folder;
    // Prepare email data with accessors for Vue component (thread root — entity linking)
    $emailData = $email->getAttributes();
    $emailData['sender_email'] = $email->sender_email;
    $emailData['has_relationships'] = $email->has_relationships;
    $emailData['llm_metadata'] = $email->llm_metadata;

    $processedFolderName = EmailFolderEnum::PROCESSED->value;
    $openedEmail = $selectedEmail ?? $email;
    $openedEmailFolder = $openedEmail->folder_id ? Folder::find($openedEmail->folder_id) : null;
    $openedEmailIsProcessed = $openedEmailFolder && $openedEmailFolder->name === $processedFolderName;
    $defaultLlmPrompt = config('ai_prompts.email_sender_extraction');

    $linkingService = app(EmailLlmLinkingService::class);
    $initialSuggestions = $linkingService->suggestionsForEmailView($email);
    $linkedToSales = $email->sales_lead_id && $email->has_relationships;
    $suggestionsHeading = $linkedToSales && $initialSuggestions !== []
        ? 'Actieve orders voor deze sales'
        : null;
    $hasCachedLlmExtraction = $linkingService->hasUsableCachedExtraction($email);
    $technicalOutputUsers = config('services.llm.email_linking.technical_output_users', []);
    $adminEmail = strtolower((string) (auth()->guard('user')->user()?->email ?? ''));
    $showLlmTechnicalOutput = config('services.llm.email_linking.technical_output_enabled')
        || ($adminEmail !== '' && in_array($adminEmail, $technicalOutputUsers, true));
    $initialLlmMetadata = is_array($email->llm_metadata) ? $email->llm_metadata : null;

    $linkHistory = app(EmailLinkAuditLog::class)->forEmail($email);
@endphp

@pushOnce('scripts')
@include('adminc.emails.email-suggestions')
@include('adminc.emails.entity-linker')
@include('adminc.emails.email-llm-linking')
<script
    type="text/x-template"
    id="v-action-email-template"
>
    {!! view_render_event('admin.mail.view.action_mail.before', ['email' => $email]) !!}

    <div class="flex flex-col gap-6">
        <!-- When a relationship exists: show all linked entities -->
        <template v-if="hasRelationships">
            <div class="flex flex-col gap-2">
                <label class="font-semibold text-gray-800 dark:text-gray-300">
                    Gekoppeld aan
                </label>
                <div
                    v-for="link in linkedEntities"
                    :key="link.type + '-' + link.id"
                    class="flex items-center justify-between rounded-md border p-3 dark:border-gray-700 dark:bg-gray-800"
                >
                    <a
                        v-if="link.url"
                        :href="link.url"
                        class="group flex items-center gap-3 flex-1"
                    >
                        <span class="icon-link text-gray-600 dark:text-gray-300"></span>
                        <div class="text-sm">
                            <div class="font-medium text-brandColor group-hover:underline">
                                @{{ link.label }}
                            </div>
                            <div class="text-gray-500 dark:text-gray-400">
                                @{{ link.subtitle }}
                            </div>
                        </div>
                    </a>
                    <button
                        type="button"
                        @click="unlinkSingle(link.type)"
                        class="flex items-center gap-2 rounded-md border border-red-300 bg-red-50 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-100 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300 dark:hover:bg-red-900/50"
                    >
                        <span class="icon-trash"></span>
                        Ontkoppel
                    </button>
                </div>
            </div>
            <v-email-llm-linking
                v-if="hasRelationships"
                :email-id="{{ $email->id }}"
                :default-prompt='@json($defaultLlmPrompt)'
                :initial-suggestions='@json($initialSuggestions)'
                :suggestions-heading='@json($suggestionsHeading)'
                :has-cached-llm-extraction="@json($hasCachedLlmExtraction)"
                :initial-llm-metadata='@json($initialLlmMetadata)'
                :show-technical-output="@json($showLlmTechnicalOutput)"
                run-route="{{ route('admin.mail.llm_sender_extraction', $email->id) }}"
                apply-suggestion-route="{{ route('admin.mail.apply_suggestion', $email->id) }}"
            ></v-email-llm-linking>
        </template>

        <!-- When no relationship exists: show Panel 1 (suggestions) -->
        <template v-if="!hasRelationships">
            <div class="flex flex-col gap-2">
                <label class="font-semibold text-gray-800 dark:text-gray-300 flex items-center gap-2">
                    <span>Suggesties op basis van afzender</span>
                    <i
                        class="icon-info text-gray-500 hover:text-gray-700 dark:text-gray-400 dark:hover:text-gray-200 cursor-help text-sm"
                        title="Klik op een suggestie om deze te koppelen aan de mail"
                        aria-label="Uitleg: Klik op een suggestie om deze te koppelen aan de mail"
                    ></i>
                </label>
                <div class="flex flex-col gap-2">
                    <div
                        v-if="showNoSuggestionsMessage"
                        class="text-sm text-gray-500 dark:text-gray-400"
                    >
                        Geen suggesties gevonden
                    </div>
                    <v-email-suggestions
                        :email="email"
                        @loaded="senderSuggestionCount = $event"
                        @link-entity="linkEntity"
                    ></v-email-suggestions>
                    <v-email-llm-linking
                        :email-id="{{ $email->id }}"
                        :default-prompt='@json($defaultLlmPrompt)'
                        :initial-suggestions='@json($initialSuggestions)'
                        :suggestions-heading='@json($suggestionsHeading)'
                        :has-cached-llm-extraction="@json($hasCachedLlmExtraction)"
                        :initial-llm-metadata='@json($initialLlmMetadata)'
                        :show-technical-output="@json($showLlmTechnicalOutput)"
                        run-route="{{ route('admin.mail.llm_sender_extraction', $email->id) }}"
                        apply-suggestion-route="{{ route('admin.mail.apply_suggestion', $email->id) }}"
                        @suggestions-changed="aiSuggestionCount = $event"
                    ></v-email-llm-linking>
                </div>
                @if (bouncer()->hasPermission('leads.create'))
                    <button
                        type="button"
                        @click="createLeadFromEmail"
                        class="primary-button mt-1"
                    >

                        Maak Lead
                    </button>
                @endif
            </div>
        </template>

        <!-- Panel 3: Manual entity selector — always visible -->
        <div class="flex flex-col gap-2">
            <label class="font-semibold text-gray-800 dark:text-gray-300">
                Koppel handmatig
            </label>
            <v-entity-linker
                :email="email"
                :lead-search-route="'{{ route('admin.leads.search') }}'"
                :sales-lead-search-route="'{{ bouncer()->hasPermission('sales-leads') ? route('admin.sales-leads.search') : '' }}'"
                :order-search-route="'{{ route('admin.orders.search') }}'"
                @link-entity="linkEntity"
                @unlink-entity="unlinkEntity"
                @create-lead="createLeadFromSearch"
                :unlinking="unlinking"
            ></v-entity-linker>
        </div>
    </div>

    <!-- Mark as Processed (based on the opened email in the URL, not only the thread root) -->
    <div v-if="!openedEmailIsProcessed" class="border-t pt-4 dark:border-gray-700">
        <button
            type="button"
            :disabled="markingProcessed"
            @click="markProcessed"
            class="flex w-full items-center justify-center gap-2 rounded-md border border-green-300 bg-green-50 px-4 py-2 text-sm font-medium text-green-700 hover:bg-green-100 disabled:opacity-50 dark:border-green-800 dark:bg-green-900/30 dark:text-green-300 dark:hover:bg-green-900/50"
        >
            <span class="icon-done-all text-base"></span>
            @{{ markingProcessed ? 'Bezig...' : 'Markeer als verwerkt' }}
        </button>
    </div>

    <!-- Audit: creation/last-modified metadata (à la leads/view.blade.php's footer) plus
         the mail's system-activity logboek — only manual link/unlink actions are logged
         (EmailObserver), so an empty logboek means every link here was auto-linked.
         Collapsed by default and deliberately tiny — diagnostic detail, not everyday UI. -->
    <details class="border-t pt-3 text-xs text-gray-400 dark:border-gray-700 dark:text-gray-500">
        <summary class="cursor-pointer select-none hover:text-gray-600 dark:hover:text-gray-300">
            Logboek
        </summary>
        <div class="mt-2 flex flex-col gap-1">
            <div class="flex justify-between">
                <span>Aangemaakt:</span>
                <span>{{ $email->created_at?->format('d-m-Y H:i') }}</span>
            </div>
            <div class="flex justify-between">
                <span>Laatst gewijzigd:</span>
                <span>{{ $email->updated_at?->format('d-m-Y H:i') }}</span>
            </div>
        </div>

        <div class="mt-2 border-t pt-2 dark:border-gray-700">
            <div class="mb-1">Systeemactiviteiten ({{ $linkHistory->count() }})</div>
            <ul class="flex flex-col gap-1">
                @forelse ($linkHistory as $entry)
                    <li class="flex justify-between gap-2 text-xs text-gray-400 dark:text-gray-500">
                        <span>{{ $entry->created_at?->format('d-m-Y H:i') }} {{ $entry->user?->name ?? 'Onbekend' }}</span>
                        <span class="truncate text-right" title="{{ $entry->title }}">{{ $entry->title }}</span>
                    </li>
                @empty
                    <li class="text-xs text-gray-400 dark:text-gray-500">Geen handmatige koppelacties — automatisch gekoppeld.</li>
                @endforelse
            </ul>
        </div>
    </details>

    {!! view_render_event('admin.mail.view.action_mail.after', ['email' => $email]) !!}
</script>

<!-- Email Action Vue Component -->
<script type="module">
    app.component('v-action-email', {
        template: '#v-action-email-template',

        data() {
            return {
                link: 'contact',

                email: @json($emailData),

                unlinking: {
                    lead: false,
                    contact: false,
                    sales_lead: false,
                    clinic: false,
                },

                tagTextColor: {
                    '#FEE2E2': '#DC2626',
                    '#FFEDD5': '#EA580C',
                    '#FEF3C7': '#D97706',
                    '#FEF9C3': '#CA8A04',
                    '#ECFCCB': '#65A30D',
                    '#DCFCE7': '#16A34A',
                },

                senderSuggestionCount: null,
                aiSuggestionCount: {{ count($initialSuggestions) }},
                markingProcessed: false,
                openedEmailIsProcessed: @json($openedEmailIsProcessed),
                markProcessedRoute: '{{ route('admin.mail.mark_processed', $openedEmail->id) }}',
            };
        },

        computed: {
            showNoSuggestionsMessage() {
                return this.senderSuggestionCount === 0 && this.aiSuggestionCount === 0;
            },

            hasRelationships() {
                if (this.email && Object.prototype.hasOwnProperty.call(this.email, 'has_relationships')) {
                    return !!this.email.has_relationships;
                }
                return !!(this.email?.person_id || this.email?.lead_id || this.email?.sales_lead_id || this.email?.activity_id || this.email?.order_id);
            },

            senderEmail() {
                if (this.email && Object.prototype.hasOwnProperty.call(this.email, 'sender_email')) {
                    return this.email.sender_email;
                }
                return this.email?.from || '';
            },

            linkedEntities() {
                const links = [];
                if (this.email?.lead_id && this.email?.lead) {
                    links.push({
                        type: 'lead',
                        id: this.email.lead_id,
                        label: this.email.lead.name || [this.email.lead.first_name, this.email.lead.last_name].filter(Boolean).join(' '),
                        subtitle: 'Lead',
                        url: '{{ route('admin.leads.view', ':id') }}'.replace(':id', this.email.lead_id),
                    });
                }
                if (this.email?.sales_lead_id && this.email?.sales_lead) {
                    links.push({
                        type: 'sales_lead',
                        id: this.email.sales_lead_id,
                        label: this.email.sales_lead.name,
                        subtitle: 'Sales',
                        url: '{{ route('admin.sales-leads.view', ':id') }}'.replace(':id', this.email.sales_lead_id),
                    });
                }
                if (this.email?.order_id && this.email?.order) {
                    links.push({
                        type: 'order',
                        id: this.email.order_id,
                        label: this.email.order.title || this.email.order.name || ('Order #' + this.email.order_id),
                        subtitle: 'Order',
                        url: '{{ route('admin.orders.view', ':id') }}'.replace(':id', this.email.order_id),
                    });
                }
                if (this.email?.person_id && this.email?.person) {
                    links.push({
                        type: 'person',
                        id: this.email.person_id,
                        label: this.email.person.name || [this.email.person.first_name, this.email.person.last_name].filter(Boolean).join(' '),
                        subtitle: 'Contact',
                        url: '{{ route('admin.contacts.persons.view', ':id') }}'.replace(':id', this.email.person_id),
                    });
                }
                if (this.email?.clinic_id && this.email?.clinic) {
                    links.push({
                        type: 'clinic',
                        id: this.email.clinic_id,
                        label: this.email.clinic.name,
                        subtitle: 'Clinic',
                        url: '{{ route('admin.clinics.view', ':id') }}'.replace(':id', this.email.clinic_id),
                    });
                }
                if (this.email?.activity_id && this.email?.activity) {
                    links.push({
                        type: 'activity',
                        id: this.email.activity_id,
                        label: this.email.activity.title || this.email.activity.name || ('Activiteit #' + this.email.activity_id),
                        subtitle: 'Activiteit',
                        url: '{{ route('admin.activities.view', ':id') }}'.replace(':id', this.email.activity_id),
                    });
                }
                return links;
            },
        },

        created() {
            @if ($email->person)
                this.email.person = @json($email->person);
            @endif

            @if ($email->lead)
                this.email.lead = @json($email->lead);
            @endif

            @if ($email->salesLead)
                this.email.sales_lead = @json($email->salesLead);
                this.email.sales_lead_id = {{ $email->sales_lead_id ?? 'null' }};
            @endif

            @if ($email->clinic)
                this.email.clinic = @json($email->clinic);
                this.email.clinic_id = {{ $email->clinic_id ?? 'null' }};
            @endif

            @if ($email->order)
                this.email.order = @json($email->order);
                this.email.order_id = {{ $email->order_id ?? 'null' }};
            @endif
        },

        methods: {
            markProcessed() {
                this.markingProcessed = true;
                this.$axios.post(this.markProcessedRoute)
                    .then(response => {
                        this.openedEmailIsProcessed = true;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        const returnUrl = new URLSearchParams(window.location.search).get('return_url');
                        window.location.href = returnUrl || '{{ route('admin.mail.index', ['route' => request('route')]) }}';
                    })
                    .catch(() => {
                        this.$emitter.emit('add-flash', { type: 'error', message: 'Verplaatsen mislukt.' });
                    })
                    .finally(() => { this.markingProcessed = false; });
            },

            resetLink() {
                this.$emitter.emit('open-confirm-modal', {
                    agree: () => {
                        this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                            _method: 'PUT',
                            person_id: null,
                            lead_id: null,
                            sales_lead_id: null,
                            clinic_id: null,
                            activity_id: null,
                            order_id: null,
                        }).then(response => {
                            this.email.person = null;
                            this.email.person_id = null;
                            this.email.lead = null;
                            this.email.lead_id = null;
                            this.email.sales_lead = null;
                            this.email.sales_lead_id = null;
                            this.email.clinic = null;
                            this.email.clinic_id = null;
                            this.email.activity = null;
                            this.email.activity_id = null;
                            this.email.order = null;
                            this.email.order_id = null;
                            this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                            window.location.reload();
                        });
                    },
                });
            },

            openDrawer() {
                this.$refs.emailLinkDrawer.open();
            },

            linkContact(person) {
                this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                    _method: 'PUT',
                    person_id: person.id,
                    lead_id: null,
                    sales_lead_id: null,
                    clinic_id: null,
                })
                    .then (response => {
                        this.email.lead = this.email.lead_id = null;
                        this.email.sales_lead = this.email.sales_lead_id = null;
                        this.email.clinic = this.email.clinic_id = null;
                        this.email.person = person;
                        this.email.person_id = person.id;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        window.location.reload();
                    })
                    .catch (error => {});
            },

            unlinkContact() {
                this.$emitter.emit('open-confirm-modal', {
                    agree: () => {
                        this.unlinking.contact = true;

                        this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                            _method: 'PUT',
                            person_id: null,
                        })
                            .then (response => {
                                this.email['person'] = this.email['person_id'] = null;

                                this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                window.location.reload();
                            })
                            .catch (error => {})
                            .finally(() => this.unlinking.contact = false);
                    },
                });
            },

            linkLead(lead) {
                this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                    _method: 'PUT',
                    lead_id: lead.id,
                    person_id: null,
                    sales_lead_id: null,
                    clinic_id: null,
                })
                    .then (response => {
                        this.email.person = this.email.person_id = null;
                        this.email.sales_lead = this.email.sales_lead_id = null;
                        this.email.clinic = this.email.clinic_id = null;
                        this.email.lead = lead;
                        this.email.lead_id = lead.id;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        window.location.reload();
                    })
                    .catch (error => {});
            },

            linkSalesLead(salesLead) {
                this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                    _method: 'PUT',
                    sales_lead_id: salesLead.id,
                    person_id: null,
                    lead_id: null,
                    clinic_id: null,
                    activity_id: null,
                })
                    .then (response => {
                        this.email.person = this.email.person_id = null;
                        this.email.lead = this.email.lead_id = null;
                        this.email.clinic = this.email.clinic_id = null;
                        this.email.sales_lead = salesLead;
                        this.email.sales_lead_id = salesLead.id;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        window.location.reload();
                    })
                    .catch (error => {});
            },

            linkOrder(order) {
                this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                    _method: 'PUT',
                    order_id: order.id,
                })
                    .then (response => {
                        this.email.order = {
                            id: order.id,
                            title: order.title ?? null,
                            name: order.name ?? order.title ?? null,
                        };
                        this.email.order_id = order.id;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        window.location.reload();
                    })
                    .catch (error => {});
            },

            unlinkLead() {
                this.$emitter.emit('open-confirm-modal', {
                    agree: () => {
                        this.unlinking.lead = true;

                        this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                            _method: 'PUT',
                            lead_id: null,
                        })
                            .then (response => {
                                this.email['lead'] = this.email['lead_id'] = null;

                                this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                window.location.reload();
                            })
                            .catch (error => {})
                            .finally(() => this.unlinking.lead = false);
                    },
                });
            },

            linkActivity(activity) {
                this.email['activity'] = activity;
                this.email['activity_id'] = activity.id;
                this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                    _method: 'PUT',
                    activity_id: activity.id,
                })
                    .then (response => {
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        window.location.reload();
                    })
                    .catch (error => {});
            },

            unlinkActivity() {
                this.$emitter.emit('open-confirm-modal', {
                    agree: () => {
                        this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                            _method: 'PUT',
                            activity_id: null,
                        })
                            .then (response => {
                                this.email['activity_id'] = null;
                                this.email['activity'] = null;
                                this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                window.location.reload();
                            })
                            .catch (error => {});
                    },
                });
            },

            unlinkSalesLead() {
                this.$emitter.emit('open-confirm-modal', {
                    agree: () => {
                        this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                            _method: 'PUT',
                            sales_lead_id: null,
                        })
                            .then (response => {
                                this.email['sales_lead'] = this.email['sales_lead_id'] = null;
                                this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                window.location.reload();
                            })
                            .catch (error => {});
                    },
                });
            },

            linkClinic(clinic) {
                this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                    _method: 'PUT',
                    clinic_id: clinic.id,
                    person_id: null,
                    lead_id: null,
                    sales_lead_id: null,
                    activity_id: null,
                })
                    .then (response => {
                        this.email.person = this.email.person_id = null;
                        this.email.lead = this.email.lead_id = null;
                        this.email.sales_lead = this.email.sales_lead_id = null;
                        this.email.clinic = clinic;
                        this.email.clinic_id = clinic.id;
                        this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                        window.location.reload();
                    })
                    .catch (error => {});
            },

            unlinkClinic() {
                this.$emitter.emit('open-confirm-modal', {
                    agree: () => {
                        this.unlinking.clinic = true;

                        this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                            _method: 'PUT',
                            clinic_id: null,
                        })
                            .then (response => {
                                this.email['clinic'] = this.email['clinic_id'] = null;

                                this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                window.location.reload();
                            })
                            .catch (error => {})
                            .finally(() => this.unlinking.clinic = false);
                    },
                });
            },

            linkEntity(entity) {
                if (entity.type === 'lead') {
                    this.linkLead(entity);
                } else if (entity.type === 'sales_lead') {
                    this.linkSalesLead(entity);
                } else if (entity.type === 'person') {
                    this.linkContact(entity);
                } else if (entity.type === 'clinic') {
                    this.linkClinic(entity);
                } else if (entity.type === 'order') {
                    this.linkOrder(entity);
                } else if (entity.type === 'activity') {
                    this.linkActivity(entity);
                }
            },

            unlinkOrder() {
                this.$emitter.emit('open-confirm-modal', {
                    agree: () => {
                        this.$axios.post('{{ route('admin.mail.update', $email->id) }}', {
                            _method: 'PUT',
                            order_id: null,
                        })
                            .then(response => {
                                this.email.order = null;
                                this.email.order_id = null;
                                this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                window.location.reload();
                            })
                            .catch(error => {});
                    },
                });
            },

            unlinkSingle(entityType) {
                const map = {
                    lead: () => this.unlinkLead(),
                    sales_lead: () => this.unlinkSalesLead(),
                    person: () => this.unlinkContact(),
                    clinic: () => this.unlinkClinic(),
                    activity: () => this.unlinkActivity(),
                    order: () => this.unlinkOrder(),
                };
                if (map[entityType]) map[entityType]();
            },

            unlinkEntity(entityType) {
                if (entityType === 'lead') {
                    this.unlinkLead();
                } else if (entityType === 'sales_lead') {
                    this.unlinkSalesLead();
                } else if (entityType === 'person') {
                    this.unlinkContact();
                } else if (entityType === 'clinic') {
                    this.unlinkClinic();
                } else if (entityType === 'activity') {
                    this.resetLink();
                } else if (entityType === 'order') {
                    this.unlinkOrder();
                }
            },

            createLeadFromEmail() {
                window.location.href = this.buildLeadCreateUrl(this.email?.name);
            },

            createLeadFromSearch({ query } = {}) {
                window.location.href = this.buildLeadCreateUrl(query);
            },

            // Builds the leads/create URL, passing known details along as query params
            // instead of opening a modal — the create page is the single source of truth
            // for lead fields/validation.
            buildLeadCreateUrl(nameGuess) {
                const params = new URLSearchParams();
                // After creating a lead, return to this mail view.
                // Must be an absolute URL because HandlesReturnUrl validates with FILTER_VALIDATE_URL.
                params.append('return_url', window.location.href);
                if (this.email?.id) {
                    params.append('email_id', this.email.id);
                }
                if (this.senderEmail) {
                    // Extract email from string (not JSON array)
                    params.append('email', this.senderEmail);
                }
                const parts = (nameGuess || '').trim().split(/\s+/).filter(Boolean);
                if (parts.length >= 1) params.append('first_name', parts[0]);
                if (parts.length === 2) {
                    params.append('last_name', parts[1]);
                } else if (parts.length >= 3) {
                    params.append('lastname_prefix', parts.slice(1, -1).join(' '));
                    params.append('last_name', parts[parts.length - 1]);
                }
                return '{{ route('admin.leads.create') }}?' + params.toString();
            },
        },
    });
</script>
@endPushOnce

