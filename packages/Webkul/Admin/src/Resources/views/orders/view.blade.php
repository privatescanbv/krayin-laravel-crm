@props([
    'order'
])
@php
    use App\Enums\EmailTemplateType;use App\Enums\PipelineStage;
    use App\Services\Ai\AiSubjectRegistry;use Webkul\Admin\Http\Controllers\order\ActivityController;

    $infoCards = app(\App\Services\InfoCards\OrderInfoCardService::class)->overview($order);
    $aiSummaryEnabled = app(AiSubjectRegistry::class)->isEnabled('orders');
@endphp
<x-admin::layouts>
    <x-slot:title>
        {{ $order->name }}
    </x-slot>

    <!-- Content -->
    <div class="relative flex flex-col gap-4 pt-3 max-lg:flex-wrap lg:grid"
         :class="isRightColumnCollapsed ? 'lg:grid-cols-[394px,minmax(0,1fr),0px]' : 'lg:grid-cols-[394px,minmax(0,1fr),280px]'">
        <!-- Left Panel -->
        {!! view_render_event('admin.orders.view.left.before', ['order' => $order]) !!}

        <div
            class="flex min-w-[394px] max-w-[394px] flex-col self-start rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900 max-lg:min-w-full max-lg:max-w-full lg:sticky lg:top-[73px] [&>div:last-child]:border-b-0">
            <div class="flex flex-1 flex-col">
                <!-- order Information -->
                <div class="flex w-full flex-col gap-2 border-b border-gray-200 p-4 dark:border-gray-800">
                    <!-- Breadcrumb's -->
                    <div class="flex items-center justify-between">
                        <x-admin::breadcrumbs name="orders.view" :entity="$order"/>
                    </div>

                    <div class="mb-6">
                        <x-adminc::orders.card :order="$order" show_actions="false"/>
                    </div>

                    {!! view_render_event('admin.orders.view.title.before', ['order' => $order]) !!}

                    {!! view_render_event('admin.orders.view.title.after', ['order' => $order]) !!}

                    <!-- Activity Actions -->
                    <div class="flex flex-wrap gap-2">
                        {!! view_render_event('admin.orders.view.actions.before', ['order' => $order]) !!}

                        @if (bouncer()->hasPermission('mail.create'))
                            <x-admin::activities.actions.mail
                                :entity="$order"
                                entity-control-name="order_id"
                                :emails="$composeMailEmails ?? []"
                            />
                        @endif

                        @if (bouncer()->hasPermission('activities.create'))
                            <!-- Report Upload Action -->
                            <x-admin::activities.actions.report :entity="$order"/>

                            <!-- File Activity Action -->
                            <x-admin::activities.actions.file :entity="$order" entity-control-name="order_id"/>

                            <!-- Note Activity Action -->
                            <x-admin::activities.actions.note :entity="$order" entity-control-name="order_id"/>

                            <!-- Activity Action -->
                            <x-admin::activities.actions.activity :entity="$order" entity-control-name="order_id"/>
                        @endif

                        @include('adminc.persons.partials.new-lead-button', [
                            'persons' => $order->salesLead?->persons ?? collect(),
                        ])

                        {!! view_render_event('admin.orders.view.actions.after', ['order' => $order]) !!}
                    </div>
                </div>
            </div>

            <x-adminc::components.entity-navigation-menu
                :activitiesCount="$activitiesCount"
                :showOrders="false"
                :showAnamnesis="true"
                :showMarketing="false"
                :showAfletteren="true"
                :showPayments="true"
                :showGvl="false"
                :showInfoCards="true"
                :infoCardsCount="$infoCards['count']"
            />

            <!-- Footer with creation and modification dates -->
            <div
                class="flex w-full flex-col gap-2 border-t border-gray-200 p-4 text-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">

                <div class="flex justify-between">
                    <span>Toegewezen aan:</span>
                    <span>{{ $order->user?->name ?: '—' }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Afdeling:</span>
                    <span>{{ $order->getPipelineDepartment()->name }}</span>
                </div>
                {{--                <div class="flex justify-between">--}}
                {{--                    <span>Kliniek Begeleidster:</span>--}}
                {{--                    <span>{{ $order->clinicCoordinator?->name ?? '-' }}</span>--}}
                {{--                </div>--}}
                <div class="flex justify-between">
                    <span>Aangemaakt:</span>
                    <span>{{ $order->created_at->format('d-m-Y') }}</span>
                </div>
                <div class="flex justify-between">
                    <span>Laatst gewijzigd:</span>
                    <span>{{ $order->updated_at->format('d-m-Y') }}</span>
                </div>
            </div>
        </div>

        {!! view_render_event('admin.orders.view.left.after', ['order' => $order]) !!}

        {!! view_render_event('admin.orders.view.right.before', ['order' => $order]) !!}

        <!-- Middle Panel -->
        <div class="flex w-full flex-col gap-4">
            <div v-if="leadDetailSection === 'algemeen'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('admin::orders.view.tab-general', [
                    'order' => $order,
                    'afbNeedsManualBanner' => $afbNeedsManualBanner ?? false,
                    'afbHasBatchSuccess' => $afbHasBatchSuccess ?? false,
                    'afbSendUrl' => $afbSendUrl ?? null,
                    'avbDispatchReadiness' => $avbDispatchReadiness ?? ['is_ready' => false, 'is_late' => false, 'planned_at' => null, 'reasons' => []],
                ])
            </div>

            <div v-else-if="leadDetailSection === 'infokaarten'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('adminc.info_cards.order-section', ['order' => $order, 'infoCards' => $infoCards])
            </div>

            <div v-else-if="leadDetailSection === 'activiteiten'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('admin::activities.partials.tab-activities', ['entityId' => $order->id, 'entityType' => 'orders'])
            </div>

            <div v-else-if="leadDetailSection === 'afletteren'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('admin::orders.view.tab-afletteren', ['order' => $order])
            </div>

            <div v-else-if="leadDetailSection === 'betalingen'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('admin::orders.view.tab-payments', ['order' => $order])
            </div>

            <div v-else-if="leadDetailSection === 'anamnese'" class="flex w-full flex-col gap-4 rounded-lg">
                @include('admin::leads.view.anamnese-with-override', [
                    'entity' => $order,
                    'entityType' => 'order',
                    'persons' => $order->salesLead?->persons ?? collect(),
                ])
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
                @include('admin::orders.view.right_panel', ['order' => $order, 'totalChecks' => $totalChecks, 'completedChecks' => $completedChecks])
            </div>
        </div>

        {!! view_render_event('admin.orders.view.right.after', ['order' => $order]) !!}
    </div>

    @pushOnce('scripts', 'order-view-afb-send-button')
        <script type="text/x-template" id="v-order-afb-send-button-template">
            <button
                type="button"
                class="primary-button shrink-0 whitespace-nowrap"
                :class="{
                    'opacity-50 pointer-events-none': sending,
                    'opacity-40 cursor-not-allowed': !enabled && !sending
                }"
                :disabled="!enabled || sending"
                @click="sendAfb"
            >
                @{{ sending ? 'Bezig…' : label }}
            </button>
        </script>

        <script type="module">
            app.component('v-order-afb-send-button', {
                template: '#v-order-afb-send-button-template',

                props: {
                    sendUrl: {
                        type: String,
                        required: true,
                    },
                    enabled: {
                        type: Boolean,
                        default: true,
                    },
                    label: {
                        type: String,
                        default: 'AFB nu versturen',
                    },
                },

                data() {
                    return {
                        sending: false,
                    };
                },

                methods: {
                    async sendAfb() {
                        if (!this.enabled || this.sending || !this.sendUrl) {
                            return;
                        }

                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                        if (!token) {
                            this.$emitter.emit('add-flash', {type: 'error', message: 'CSRF token niet gevonden.'});

                            return;
                        }

                        this.sending = true;

                        try {
                            const res = await fetch(this.sendUrl, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': token,
                                    'X-Requested-With': 'XMLHttpRequest',
                                },
                            });
                            const data = await res.json().catch(() => ({}));
                            this.$emitter.emit('add-flash', {
                                type: res.ok ? 'success' : 'error',
                                message: data.message || (res.ok ? 'AFB verstuurd.' : 'AFB versturen mislukt.'),
                            });
                            if (res.ok) {
                                window.location.reload();
                            }
                        } catch (e) {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: 'AFB versturen mislukt: ' + (e.message || 'onbekende fout'),
                            });
                        } finally {
                            this.sending = false;
                        }
                    },
                },
            });
        </script>
    @endPushOnce

    @pushOnce('scripts', 'order-view-afb-delete-button')
        <script type="text/x-template" id="v-afb-delete-button-template">
            <button
                type="button"
                class="text-xs font-medium text-red-600 hover:underline disabled:cursor-not-allowed disabled:opacity-60 dark:text-red-400"
                :disabled="deleting"
                @click="confirmDelete"
            >
                @{{ deleting ? 'Bezig...' : 'Verwijder' }}
            </button>
        </script>

        <script type="module">
            app.component('v-afb-delete-button', {
                template: '#v-afb-delete-button-template',

                props: {
                    deleteUrl: {
                        type: String,
                        required: true,
                    },
                },

                data() {
                    return {
                        deleting: false,
                    };
                },

                methods: {
                    confirmDelete() {
                        if (this.deleting) {
                            return;
                        }

                        this.$emitter.emit('open-confirm-modal', {
                            title: 'AFB verwijderen',
                            message: 'Weet u zeker dat u deze AFB wilt verwijderen?',
                            options: {
                                btnDisagree: 'Annuleren',
                                btnAgree: 'Verwijder',
                            },
                            agree: () => this.deleteAfb(),
                        });
                    },

                    async deleteAfb() {
                        const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content');
                        if (!token) {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: 'CSRF token niet gevonden.',
                            });

                            return;
                        }

                        this.deleting = true;

                        try {
                            const response = await fetch(this.deleteUrl, {
                                method: 'DELETE',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': token,
                                    'X-Requested-With': 'XMLHttpRequest',
                                },
                            });
                            const data = await response.json().catch(() => ({}));

                            if (!response.ok) {
                                throw new Error(data.message || 'AFB verwijderen mislukt.');
                            }

                            this.$emitter.emit('add-flash', {
                                type: 'success',
                                message: data.message || 'AFB verwijderd.',
                            });

                            window.location.reload();
                        } catch (error) {
                            this.$emitter.emit('add-flash', {
                                type: 'error',
                                message: error.message || 'AFB verwijderen mislukt.',
                            });
                        } finally {
                            this.deleting = false;
                        }
                    },
                },
            });
        </script>
    @endPushOnce

    @pushOnce('scripts', 'order-view-delete-action')
        <script type="text/x-template" id="v-order-delete-template">
            <button
                type="button"
                class="secondary-button border border-red-100 text-status-expired-text hover:border-error hover:bg-red-50 dark:border-red-700 dark:text-red-300 dark:hover:bg-red-950 flex items-center gap-1"
                :class="{ 'opacity-50 pointer-events-none': isDeleting }"
                :disabled="isDeleting"
                @click="confirmDelete"
            >
                <span class="icon-delete text-base"></span>

                <span>@lang('admin::app.orders.view.delete-btn')</span>
            </button>
        </script>

        <script type="module">
            app.component('v-order-delete', {
                template: '#v-order-delete-template',

                props: {
                    deleteUrl: {
                        type: String,
                        required: true,
                    },
                    redirectUrl: {
                        type: String,
                        required: true,
                    },
                    orderName: {
                        type: String,
                        default: '',
                    },
                },

                data() {
                    return {
                        isDeleting: false,

                        translations: {
                            title: @json(__('admin::app.orders.view.delete-confirm.title')),
                            messageTemplate: @json(__('admin::app.orders.view.delete-confirm.message')),
                            confirm: @json(__('admin::app.orders.view.delete-confirm.confirm')),
                            cancel: @json(__('admin::app.orders.view.delete-confirm.cancel')),
                            failed: @json(__('admin::app.orders.view.delete-failed')),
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
                            message: this.translations.messageTemplate.replace(':name', this.orderName ? this
                                .orderName : ''),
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
                                isRightColumnCollapsed: {{ $aiSummaryEnabled ? 'false' : 'true' }},
                            };
                        },

                        mounted() {
                            if (this !== this.$root) {
                                return;
                            }

                            if (window.location.hash) {
                                let hash = window.location.hash.substring(1); // Remove '#'

                                // Valid sections
                                const validSections = ['algemeen', 'infokaarten', 'activiteiten', 'afletteren', 'betalingen', 'anamnese'];

                                if (validSections.includes(hash)) {
                                    this.leadDetailSection = hash;
                                }
                            }

                            if (this.leadDetailSection === 'betalingen' && window.initOrderPaymentsTab) {
                                this.$nextTick(() => window.initOrderPaymentsTab({{ $order->id }}));
                            }

                            if (this.leadDetailSection === 'afletteren' && window.initAfleterenTab) {
                                this.$nextTick(() => window.initAfleterenTab({{ $order->id }}));
                            }
                        },

                        methods: {
                            setSection(section) {
                                this.leadDetailSection = section;
                                window.location.hash = section;

                                if (section === 'betalingen' && window.initOrderPaymentsTab) {
                                    this.$nextTick(() => window.initOrderPaymentsTab({{ $order->id }}));
                                }

                                if (section === 'afletteren' && window.initAfleterenTab) {
                                    this.$nextTick(() => window.initAfleterenTab({{ $order->id }}));
                                }
                            }
                        }
                    });
                }
            });
        </script>
    @endPushOnce
</x-admin::layouts>
