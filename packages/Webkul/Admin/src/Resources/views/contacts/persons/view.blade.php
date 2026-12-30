@php use Webkul\Admin\Http\Controllers\person\ActivityController; @endphp
<x-admin::layouts>
    <x-slot:title>
        {{ $person->name }}
    </x-slot>

    <!-- Duplicate warning (mirrors the indicator shown on the persons list) -->
    @if (($duplicateCount ?? 0) > 0)
        <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-orange-200 bg-orange-50 px-4 py-3 text-sm dark:border-orange-900 dark:bg-orange-950">
            <div class="flex items-center gap-2 text-orange-700 dark:text-orange-300">
                <span class="icon-warning text-lg"></span>
                <span>
                    Er {{ $duplicateCount === 1 ? 'is' : 'zijn' }} <strong>{{ $duplicateCount }}</strong> mogelijk duplicaat{{ $duplicateCount === 1 ? '' : 'en' }} gevonden voor deze persoon.
                </span>
            </div>

            <a href="{{ route('admin.contacts.persons.duplicates.index', $person->id) }}"
               class="shrink-0 font-medium text-orange-700 underline hover:text-orange-900 dark:text-orange-300 dark:hover:text-orange-200">
                Bekijk duplicaten
            </a>
        </div>
    @endif

    <!-- Content -->
    <div class="relative flex flex-col gap-4 pt-3 max-lg:flex-wrap lg:grid"
         :class="isRightColumnCollapsed ? 'lg:grid-cols-[394px,minmax(0,1fr),0px]' : 'lg:grid-cols-[394px,minmax(0,1fr),280px]'">
        <!-- Left Panel -->
        {!! view_render_event('admin.persons.view.left.before', ['person' => $person]) !!}

        <div
            class="flex min-w-[394px] max-w-[394px] flex-col self-start rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900 max-lg:min-w-full max-lg:max-w-full lg:sticky lg:top-[73px] [&>div:last-child]:border-b-0">
            <div class="flex flex-1 flex-col">
                <!-- person Information -->
                <div class="flex w-full flex-col gap-2 border-b border-gray-200 p-4 dark:border-gray-800">
                    <!-- Breadcrumb's -->
                    <div class="flex items-center justify-between">
                        <x-admin::breadcrumbs name="contacts.persons.view" :entity="$person"/>
                    </div>

                    <!-- person Person info's -->
                    <x-adminc::persons.card :person="$person" show_actions="false"/>

                    <!-- Activity Actions -->
                    <div class="flex flex-wrap gap-2">
                        {!! view_render_event('admin.persons.view.actions.before', ['person' => $person]) !!}

                        @if (bouncer()->hasPermission('mail.create'))
                            <!-- Mail Activity Action -->
                            <x-admin::activities.actions.mail :entity="$person" entity-control-name="person_id"/>
                        @endif

                        @if (bouncer()->hasPermission('activities.create'))
                           <!-- Note Activity Action -->
                            <x-admin::activities.actions.note :entity="$person" entity-control-name="person_id"/>

                            <!-- Activity Action -->
                            @include('adminc.persons.partials.patientportal-button' , [
                                'person' => $person,
                                'presentLarge' => true,
                                'returnUrl' => route('admin.contacts.persons.view', $person->id),
                            ])
                            @include('adminc.persons.partials.patient-impersonate-button' , [
                                   'person' => $person,
                                   'presentLarge' => true,
                                   'returnUrl' => route('admin.contacts.persons.view', $person->id),
                               ])

                        @endif
                        @include('adminc.persons.partials.new-lead-button', [
                            'persons' => collect([$person]),
                        ])

                        {!! view_render_event('admin.persons.view.actions.after', ['person' => $person]) !!}
                    </div>
                </div>
            </div>

            <x-adminc::components.entity-navigation-menu
                :activitiesCount="$activitiesCount"
                :showOrders="false"
                :showAnamnesis="true"
                :showMarketing="false"
                :showPartnerProducts="false"
                :showResources="false"
                :showLeads="true"
                :showSales="bouncer()->hasPermission('sales-leads')"
                :showPatientMessages="true"
                :showSharedAccess="true"
                :sharedAccessCount="$sharedAccessCount"
            />

            <!-- Footer with creation and modification dates -->
            <div
                class="flex w-full flex-col gap-2 border-t border-gray-200 p-4 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                <!-- Wrongly marked as "not a duplicate": collapsed by default, undo it here instead of in the database -->
                @if (($falsePositivePersons ?? collect())->isNotEmpty())
                    <details class="group -mx-1 rounded px-1 open:bg-gray-50 dark:open:bg-gray-800/50">
                        <summary class="flex cursor-pointer list-none items-center justify-between text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300">
                            <span class="flex items-center gap-1">
                                <span class="icon-info text-sm"></span>

                                Gemarkeerd als "geen duplicaat" ({{ $falsePositivePersons->count() }})
                            </span>

                            <span class="icon-down-arrow text-[10px] transition-transform group-open:rotate-180"></span>
                        </summary>

                        <div class="mb-2 mt-1 flex flex-col gap-1">
                            @foreach ($falsePositivePersons as $falsePositivePerson)
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <a href="{{ route('admin.contacts.persons.view', $falsePositivePerson->id) }}"
                                       class="truncate hover:underline">
                                        {{ $falsePositivePerson->name }} (#{{ $falsePositivePerson->id }})
                                    </a>

                                    <form method="POST"
                                          action="{{ route('admin.contacts.persons.duplicates.false_positive.destroy', $person->id) }}">
                                        @csrf
                                        @method('DELETE')

                                        <input type="hidden" name="entity_id" value="{{ $falsePositivePerson->id }}">

                                        <button type="submit"
                                                class="shrink-0 underline hover:text-gray-700 dark:hover:text-gray-200">
                                            Toch een duplicaat
                                        </button>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif

                <!-- Wrongly merged persons: restore them here; moved relations are redistributed by hand -->
                @if (($mergedPersons ?? collect())->isNotEmpty())
                    <details class="group -mx-1 rounded px-1 open:bg-gray-50 dark:open:bg-gray-800/50">
                        <summary class="flex cursor-pointer list-none items-center justify-between text-gray-400 hover:text-gray-600 dark:text-gray-500 dark:hover:text-gray-300">
                            <span class="flex items-center gap-1">
                                <span class="icon-info text-sm"></span>

                                Samengevoegd met deze persoon ({{ $mergedPersons->count() }})
                            </span>

                            <span class="icon-down-arrow text-[10px] transition-transform group-open:rotate-180"></span>
                        </summary>

                        <div class="mb-2 mt-1 flex flex-col gap-1">
                            @foreach ($mergedPersons as $mergedPerson)
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="truncate">{{ $mergedPerson->name }} (#{{ $mergedPerson->id }})</span>

                                    <a href="{{ route('admin.contacts.persons.duplicates.unmerge.confirm', ['id' => $person->id, 'entity_id' => $mergedPerson->id]) }}"
                                       class="shrink-0 underline hover:text-gray-700 dark:hover:text-gray-200">
                                        Samenvoegen ongedaan maken
                                    </a>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif

                <div class="flex justify-between">
                    <span>Aangemaakt:</span>
                    <span>{{ $person->created_at->format('d-m-Y') }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Laatst gewijzigd:</span>
                    <span>{{ $person->updated_at->format('d-m-Y') }}</span>
                </div>
            </div>
        </div>

        {!! view_render_event('admin.persons.view.left.after', ['person' => $person]) !!}

        {!! view_render_event('admin.persons.view.right.before', ['person' => $person]) !!}

        <!-- Middle Panel -->
        <div class="flex w-full flex-col gap-4">

            <div v-if="leadDetailSection === 'algemeen'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('adminc::persons.partials.tab-general', ['person' => $person])
            </div>

            <div v-else-if="leadDetailSection === 'patient-berichten'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('adminc::persons.partials.tab-patient-messages', ['person' => $person, 'conversations' => $patientConversations])
            </div>

            <div v-else-if="leadDetailSection === 'activiteiten'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('admin::activities.partials.tab-activities', ['entityId' => $person->id, 'entityType' => 'contacts.persons'])
            </div>
            <div v-else-if="leadDetailSection === 'anamnese'" class="flex w-full flex-col gap-4 rounded-lg">
                <x-adminc::anamnesis.index :person="$person"/>
            </div>
            <div v-else-if="leadDetailSection === 'leads'" class="flex w-full flex-col gap-4 rounded-lg">
                <x-admin::leads :person="$person"/>
            </div>

            @if (bouncer()->hasPermission('sales-leads'))
                <div v-else-if="leadDetailSection === 'sales'" class="flex w-full flex-col gap-4 rounded-lg">
                    @include('adminc.persons.partials.tab-sales', ['person' => $person])
                </div>
            @endif

            <div v-else-if="leadDetailSection === 'gedeelde-toegang'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('adminc.persons.partials.tab-shared-access', ['person' => $person, 'sharedAccess' => $sharedAccess])
            </div>

        </div>

        <!-- Right Panel Container -->
        <div class="relative overflow-visible transition-all duration-300 ease-in-out">

            <button type="button"
                    class="absolute top-0 z-50 flex h-8 w-8 -translate-x-full items-center justify-center rounded-l-lg border border-r-0 bg-white text-gray-600 shadow-sm transition-colors hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700"
                    @click="isRightColumnCollapsed = !isRightColumnCollapsed"
                    :class="isRightColumnCollapsed ? 'left-4 ' : '-right-12'" title="Toggle rechterkolom">
                <i class="text-xl transition-transform duration-200"
                   :class="isRightColumnCollapsed ? 'icon-left-arrow' : 'icon-right-arrow'"></i>
            </button>

            <div
                class="relative flex min-h-full w-full flex-col gap-4 rounded-lg border text-sm text-gray-500 transition-all duration-300 ease-in-out dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300"
                :class="isRightColumnCollapsed ? 'translate-x-full opacity-0 pointer-events-none overflow-hidden' :
                    'translate-x-0 opacity-100'">
                <x-admin::ai-summary subject="persons" :id="$person->id"/>
            </div>
        </div>

        {!! view_render_event('admin.persons.view.right.after', ['person' => $person]) !!}
    </div>

    @pushOnce('scripts', 'person-view-delete-action')
        <script type="text/x-template" id="v-person-delete-template">
            <button
                type="button"
                class="secondary-button border border-red-100 text-status-expired-text hover:border-error hover:bg-red-50 dark:border-red-700 dark:text-red-300 dark:hover:bg-red-950 flex items-center gap-1"
                :class="{ 'opacity-50 pointer-events-none': isDeleting }"
                :disabled="isDeleting"
                @click="confirmDelete"
            >
                <span class="icon-delete text-base"></span>

                <span>Verwijderen</span>
            </button>
        </script>

        <script type="module">
            app.component('v-person-delete', {
                template: '#v-person-delete-template',

                props: {
                    deleteUrl: {
                        type: String,
                        required: true,
                    },
                    redirectUrl: {
                        type: String,
                        required: true,
                    },
                    personName: {
                        type: String,
                        default: '',
                    },
                },

                data() {
                    return {
                        isDeleting: false,

                        translations: {
                            title: @json(__('admin::app.contacts.persons.index.delete-confirm.title')),
                            messageTemplate: @json(__('admin::app.contacts.persons.index.delete-confirm.message')),
                            confirm: @json(__('admin::app.contacts.persons.index.delete-confirm.confirm')),
                            cancel: @json(__('admin::app.contacts.persons.index.delete-confirm.cancel')),
                            failed: @json(__('admin::app.contacts.persons.index.delete-failed')),
                        },
                    };
                },

                methods: {
                    confirmDelete() {
                        if (this.isDeleting) {
                            return;
                        }

                        this.$emitter.emit('open-confirm-modal', {
                            title: this.translations.title,
                            message: this.translations.messageTemplate.replace(':name', this.personName ? this
                                .personName : ''),
                            options: {
                                btnDisagree: this.translations.cancel,
                                btnAgree: this.translations.confirm,
                            },
                            agree: () => {
                                this.isDeleting = true;

                                this.$axios.delete(this.deleteUrl)
                                    .then((response) => {
                                        this.$emitter.emit('add-flash', {
                                            type: 'success',
                                            message: response.data.message
                                        });

                                        window.location.href = this.redirectUrl;
                                    })
                                    .catch((error) => {
                                        let message = this.translations.failed;

                                        if (error && error.response && error.response.data && error
                                            .response.data.message) {
                                            message = error.response.data.message;
                                        }

                                        this.$emitter.emit('add-flash', {
                                            type: 'error',
                                            message
                                        });
                                    })
                                    .finally(() => {
                                        this.isDeleting = false;
                                    });
                            },
                            disagree: () => {
                                this.isDeleting = false;
                            },
                        });
                    },
                },
            });
        </script>
    @endPushOnce

    @pushOnce('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                if (typeof app !== 'undefined') {
                    app.mixin({
                        data() {
                            return {
                                leadDetailSection: 'algemeen',
                                isRightColumnCollapsed: true,
                            };
                        },

                        mounted() {
                            if (window.location.hash) {
                                let hash = window.location.hash.substring(1); // Remove '#'

                                // Valid sections
                                const validSections = ['algemeen', 'patient-berichten', 'activiteiten', 'anamnese', 'leads', 'sales', 'partner-products', 'resources', 'gedeelde-toegang'];

                                if (validSections.includes(hash)) {
                                    this.leadDetailSection = hash;
                                }
                            }
                        },

                        methods: {
                            setSection(section) {
                                this.leadDetailSection = section;
                                window.location.hash = section;
                            }
                        }
                    });
                }
            });
        </script>
    @endPushOnce
</x-admin::layouts>
