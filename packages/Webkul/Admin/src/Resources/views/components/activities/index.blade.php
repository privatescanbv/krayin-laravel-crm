@props([
    'endpoint',
    'emailDetachEndpoint' => null,
    'activeType'          => 'action_needed',
    'types'               => null,
    'extraTypes'          => null,
])

@php
    use App\Enums\EntityType;

    $entitySourceBadgeClasses = [
        EntityType::PERSON->value => 'bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-400',
        EntityType::LEAD->value   => 'bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-400',
        EntityType::SALES->value  => 'bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-400',
        EntityType::ORDER->value  => 'bg-teal-100 text-teal-800 dark:bg-teal-900/30 dark:text-teal-400',
        EntityType::CLINIC->value => 'bg-indigo-100 text-indigo-800 dark:bg-indigo-900/30 dark:text-indigo-400',
    ];
@endphp

{!! view_render_event('admin.components.activities.before') !!}

<!-- Lead Activities Vue Component -->
<v-activities
    endpoint="{{ $endpoint }}"
    email-detach-endpoint="{{ $emailDetachEndpoint }}"
    active-type="{{ $activeType }}"
    @if($types):types='@json($types)'@endif
    @if($extraTypes):extra-types='@json($extraTypes)'@endif
    ref="activities"
>
    <!-- Shimmer -->
    <x-admin::shimmer.activities />

    @foreach ($extraTypes ?? [] as $type)
        <template v-slot:{{ $type['name'] }}>
            {{ ${$type['name']} ?? '' }}
        </template>
    @endforeach
</v-activities>

{!! view_render_event('admin.components.activities.after') !!}

@pushOnce('scripts')
    <script type="text/x-template" id="v-activities-template">
        <template v-if="isLoading">
            <!-- Shimmer -->
            <x-admin::shimmer.activities />
        </template>

        <template v-else>
            {!! view_render_event('admin.components.activities.content.before') !!}

            <div class="w-full rounded-md border bg-white dark:border-gray-800 dark:bg-gray-900">
                <!-- Main Tabs -->
                <div class="flex gap-4 overflow-x-auto border-b border-gray-200 px-4 dark:border-gray-800 items-center">
                    {!! view_render_event('admin.components.activities.content.types.before') !!}

                    <!-- Action Needed Tab -->
                    <div
                        class="flex cursor-pointer items-center gap-2 border-b-2 px-1 py-4 text-sm font-medium transition-all hover:text-gray-800 dark:text-white dark:hover:text-white"
                        :class="selectedType == 'action_needed' ? 'border-brandColor text-brandColor' : 'border-transparent text-gray-600'"
                        @click="selectedType = 'action_needed'"
                    >
                        Actie nodig
                        <span
                            class="flex items-center justify-center rounded-full px-2 py-0.5 text-xs font-semibold"
                            :class="countActionNeeded > 0 ? 'bg-red-100 text-red-700 dark:bg-red-900/40 dark:text-red-400' : 'bg-gray-100 text-gray-800 dark:bg-gray-950 dark:text-white'"
                        >
                            @{{ countActionNeeded }}
                        </span>
                    </div>

                    <!-- Other Tabs -->
                    <div
                        v-for="type in types"
                        class="flex cursor-pointer items-center gap-2 border-b-2 px-1 py-4 text-sm font-medium transition-all hover:text-gray-800 dark:text-white dark:hover:text-white"
                        :class="selectedType == type.name ? 'border-brandColor text-brandColor' : 'border-transparent text-gray-600'"
                        @click="selectedType = type.name"
                    >
                        @{{ type.label }}
                        <span
                            v-if="type.name === 'file' && countUnprocessedFiles > 0"
                            class="flex items-center justify-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-800 dark:bg-gray-950 dark:text-white"
                        >
                            @{{ countUnprocessedFiles }}
                        </span>
                    </div>

                    <!-- Inbox Tab -->
                    <div
                        class="flex cursor-pointer items-center gap-2 border-b-2 px-1 py-4 text-sm font-medium transition-all hover:text-gray-800 dark:text-white dark:hover:text-white"
                        :class="selectedType == 'inbox' ? 'border-brandColor text-brandColor' : 'border-transparent text-gray-600'"
                        @click="selectedType = 'inbox'"
                    >
                        Inbox
                        <span class="flex items-center justify-center rounded-full bg-gray-100 px-2 py-0.5 text-xs font-semibold text-gray-800 dark:bg-gray-950 dark:text-white">
                            @{{ countInbox }}
                        </span>
                    </div>

                    {!! view_render_event('admin.components.activities.content.types.after') !!}

                    <div class="ml-auto flex items-center py-3" v-if="selectedType == 'all'">
                        <button
                            type="button"
                            class="flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-medium transition-all hover:bg-gray-100 dark:text-white dark:hover:bg-gray-800"
                            :class="!showCompleted ? 'border-blue-400 text-blue-600 bg-blue-50 dark:border-blue-700 dark:bg-blue-950/30 dark:text-blue-400' : 'border-gray-200 text-gray-500 bg-white dark:border-gray-700 dark:bg-gray-900'"
                            @click="showCompleted = !showCompleted"
                        >
                            <span v-if="showCompleted">Alleen open taken</span>
                            <span v-else>Toon afgerond</span>
                        </button>
                    </div>
                </div>

                <div class="p-4">
                    <!-- Sub Tabs for All -->
                    <div v-if="selectedType == 'all' || selectedType == 'action_needed'" class="mb-4 flex gap-2 overflow-x-auto pb-2">
                        <div
                            class="cursor-pointer rounded-full border px-3 py-1.5 text-xs font-medium transition-all hover:bg-gray-100 dark:text-white dark:hover:bg-gray-900"
                            :class="activityTypeFilter == 'all' ? 'bg-gray-100 border-gray-400 dark:bg-gray-800 dark:border-gray-600' : 'bg-white border-gray-200 dark:bg-gray-900 dark:border-gray-800'"
                            @click="activityTypeFilter = 'all'"
                        >
                            @lang('admin::app.components.activities.index.all')
                        </div>

                        <div
                            v-for="type in filterTypes.filter(t => t.name !== 'patient_message')"
                            class="cursor-pointer whitespace-nowrap rounded-full border px-3 py-1.5 text-xs font-medium transition-all hover:bg-gray-100 dark:text-white dark:hover:bg-gray-900"
                            :class="activityTypeFilter == type.name ? 'bg-gray-100 border-gray-400 dark:bg-gray-800 dark:border-gray-600' : 'bg-white border-gray-200 dark:bg-gray-900 dark:border-gray-800'"
                            @click="activityTypeFilter = type.name"
                        >
                            @{{ type.label }}
                        </div>
                    </div>

                    <div v-if="selectedType == 'inbox'" class="mb-4 flex gap-2 overflow-x-auto pb-2">
                        <div
                            class="cursor-pointer rounded-full border px-3 py-1.5 text-xs font-medium transition-all hover:bg-gray-100 dark:text-white dark:hover:bg-gray-900"
                            :class="activityTypeFilter == 'all' ? 'bg-gray-100 border-gray-400 dark:bg-gray-800 dark:border-gray-600' : 'bg-white border-gray-200 dark:bg-gray-900 dark:border-gray-800'"
                            @click="activityTypeFilter = 'all'"
                        >
                            @lang('admin::app.components.activities.index.all')
                        </div>

                        <div class="flex gap-2 overflow-x-auto">
                            <div
                                class="cursor-pointer whitespace-nowrap rounded-full border px-3 py-1.5 text-xs font-medium transition-all hover:bg-gray-100 dark:text-white dark:hover:bg-gray-900"
                                :class="activityTypeFilter === 'email'
            ? 'bg-gray-100 border-gray-400 dark:bg-gray-800 dark:border-gray-600'
            : 'bg-white border-gray-200 dark:bg-gray-900 dark:border-gray-800'"
                                @click="activityTypeFilter = 'email'"
                            >
                                E-mail
                            </div>
                        </div>

                    </div>

                    <!-- Show Default Activities -->
                    <template v-if="['action_needed', 'inbox', 'file', 'all', 'system'].includes(selectedType)">
                        <div class="animate-[on-fade_0.5s_ease-in-out]">
                            {!! view_render_event('admin.components.activities.content.activity.list.before') !!}

                            <!-- Activity List -->
                            <div class="flex flex-col gap-4">
                                {!! view_render_event('admin.components.activities.content.activity.item.before') !!}

                                <!-- Activity Item -->
                                @include('admin::components.activities.activity-item')

                                {!! view_render_event('admin.components.activities.content.activity.item.after') !!}

                                <!-- Empty Placeholder -->
                                <div
                                    class="grid justify-center justify-items-center gap-3.5 py-12"
                                    v-if="! filteredActivities.length"
                                >
                                    <img
                                        class="dark:mix-blend-exclusion dark:invert"
                                        :src="typeIllustrations[selectedType]?.image ?? typeIllustrations['all'].image"
                                    >

                                    <div class="flex flex-col items-center gap-2">
                                        <p class="text-xl font-semibold dark:text-white">
                                            @{{ typeIllustrations[selectedType]?.title ?? typeIllustrations['all'].title }}
                                        </p>

                                        <p class="text-gray-400 dark:text-gray-400">
                                            @{{ typeIllustrations[selectedType]?.description ?? typeIllustrations['all'].description }}
                                        </p>
                                    </div>
                                </div>
                            </div>

                            {!! view_render_event('admin.components.activities.content.activity.list.after') !!}
                        </div>

                        <!-- Logboek pagination -->
                        <div
                            v-if="selectedType === 'system' && systemPagination.lastPage > 1"
                            class="flex items-center justify-between border-t px-4 py-3 dark:border-gray-800"
                        >
                            <span class="text-sm text-gray-500 dark:text-gray-400">
                                @{{ (systemPagination.currentPage - 1) * systemPagination.perPage + 1 }}–@{{ Math.min(systemPagination.currentPage * systemPagination.perPage, systemPagination.total) }}
                                van @{{ systemPagination.total }}
                            </span>

                            <div class="flex items-center gap-1">
                                <button
                                    class="rounded px-2 py-1 text-sm text-gray-600 hover:bg-gray-100 disabled:opacity-40 dark:text-gray-300 dark:hover:bg-gray-800"
                                    :disabled="systemPagination.currentPage <= 1"
                                    @click="systemPagination.currentPage--; get()"
                                >‹ Vorige</button>

                                <span class="px-2 text-sm text-gray-600 dark:text-gray-300">
                                    @{{ systemPagination.currentPage }} / @{{ systemPagination.lastPage }}
                                </span>

                                <button
                                    class="rounded px-2 py-1 text-sm text-gray-600 hover:bg-gray-100 disabled:opacity-40 dark:text-gray-300 dark:hover:bg-gray-800"
                                    :disabled="systemPagination.currentPage >= systemPagination.lastPage"
                                    @click="systemPagination.currentPage++; get()"
                                >Volgende ›</button>
                            </div>
                        </div>
                    </template>

                    <template v-else>
                        <template v-for="type in extraTypes">
                            {!! view_render_event('admin.components.activities.content.activity.extra_types.before') !!}

                            <div v-show="selectedType == type.name">
                                <slot :name="type.name"></slot>
                            </div>

                            {!! view_render_event('admin.components.activities.content.activity.extra_types.after') !!}
                        </template>
                    </template>
                </div>
            </div>

            {!! view_render_event('admin.components.activities.content.after') !!}
        </template>
    </script>

    <script type="module">
        app.component('v-activities', {
            template: '#v-activities-template',

            props: {
                endpoint: {
                    type: String,
                    default: '',
                },

                emailDetachEndpoint: {
                    type: String,
                    default: '',
                },

                activeType: {
                    type: String,
                    default: 'action_needed',
                },

                types: {
                    type: Array,
                    default: [
                        {
                            name: 'all',
                            label: "{{ trans('admin::app.components.activities.index.all') }}",
                        },
                        {
                            name: 'file',
                            label: "Bestanden",
                        },
                        {
                            name: 'system',
                            label: "{{ trans('admin::app.components.activities.index.change-log') }}",
                        }
                    ],
                },

                filterTypes: {
                    type: Array,
                    default: [
                            @foreach (App\Enums\ActivityType::cases() as $type)
                            @if (! in_array($type, [App\Enums\ActivityType::SYSTEM, App\Enums\ActivityType::TEAM_CHAT], true))
                        {
                            name: '{{ $type->value }}',
                            label: '{{ $type->label() }}',
                        },
                        @endif
                        @endforeach
                    ],
                },

                extraTypes: {
                    type: Array,
                    default: [],
                },

            },

            data() {
                return {
                    isLoading: false,

                    isUpdating: {},

                    expandedAudit: {},

                    activities: [],

                    systemPagination: { currentPage: 1, lastPage: 1, total: 0, perPage: 20 },

                    selectedType: this.activeType,

                    activityTypeFilter: 'all',

                    showCompleted: true,

                    entitySourceBadgeClasses: @json($entitySourceBadgeClasses),

                    typeClasses: {
                        email: 'icon-mail bg-activity-email-bg text-activity-email-text dark:!text-activity-email-text',
                        email_unread: 'icon-mail bg-activity-email-bg text-activity-email-text dark:!text-activity-email-text',
                        patient_message: 'icon-patient-message bg-activity-email-bg text-activity-email-text dark:!text-activity-email-text',
                        patient_message_unread: 'icon-patient-message bg-activity-email-bg text-activity-email-text dark:!text-activity-email-text',
                        note: 'icon-note bg-activity-note-bg text-activity-note-text dark:!text-activity-note-text',
                        call: 'icon-call bg-activity-call-bg text-activity-call-text dark:!text-cyan-800',
                        meeting: 'icon-activity bg-activity-task-bg text-activity-task-text dark:!text-activity-task-text',
                        task: 'icon-activity bg-activity-task-bg text-activity-task-text dark:!text-activity-task-text',
                        file: 'icon-file bg-activity-file-bg text-activity-file-text dark:!text-activity-email-text',
                        system: 'icon-system-generate bg-yellow-200 text-yellow-900 dark:!text-yellow-900',
                        default: 'icon-activity bg-activity-task-bg text-activity-task-text dark:!text-activity-task-text',
                    },

                    typeIllustrations: {
                        all: {
                            image: "{{ vite()->asset('images/empty-placeholders/activities.svg') }}",
                            title: "{{ trans('admin::app.components.activities.index.empty-placeholders.all.title') }}",
                            description: "{{ trans('admin::app.components.activities.index.empty-placeholders.all.description') }}",
                        },
                        // ... other illustrations preserved by Vue logic if unused, but good to have
                        action_needed: {
                            image: "{{ vite()->asset('images/empty-placeholders/activities.svg') }}",
                            title: "Geen acties nodig",
                            description: "Er zijn geen activiteiten die actie vereisen.",
                        },
                        inbox: {
                            image: "{{ vite()->asset('images/empty-placeholders/emails.svg') }}",
                            title: "Inbox is leeg",
                            description: "Er zijn geen nieuwe berichten.",
                        },
                        file: {
                            image: "{{ vite()->asset('images/empty-placeholders/activities.svg') }}",
                            title: "Bestanden",
                            description: "{{ trans('admin::app.components.activities.index.empty-placeholders.system.description') }}",
                        },
                        planned: {
                            image: "{{ vite()->asset('images/empty-placeholders/plans.svg') }}",
                            title: "{{ trans('admin::app.components.activities.index.empty-placeholders.planned.title') }}",
                            description: "{{ trans('admin::app.components.activities.index.empty-placeholders.planned.description') }}",
                        },
                        system: {
                            image: "{{ vite()->asset('images/empty-placeholders/activities.svg') }}",
                            title: "{{ trans('admin::app.components.activities.index.empty-placeholders.system.title') }}",
                            description: "{{ trans('admin::app.components.activities.index.empty-placeholders.system.description') }}",
                        }
                    },

                    timezone: "{{ config('app.timezone') }}",
                }
            },

            computed: {
                countActionNeeded() {
                    return this.activities.filter(activity =>
                        !activity.is_done &&
                        activity.schedule_to &&
                        this.isDueTodayOrPastDay(activity.schedule_to)
                    ).length;
                },

                countInbox() {
                    return this.activities.filter(activity => ['email', 'patient_message'].includes(activity.type)).length;
                },

                countUnprocessedFiles() {
                    return this.activities.filter(activity =>
                        activity.type === 'file' && !activity.is_done
                    ).length;
                },

                filteredActivities() {
                    // console.log('selectedType = '+this.selectedType + ', activityTypeFilter = ' + this.activityTypeFilter);
                    // console.log(JSON.parse(JSON.stringify(this.activities)));
                    if (this.selectedType === 'action_needed') {
                        let filtered = this.activities.filter(activity =>
                            !activity.is_done &&
                            activity.schedule_to &&
                            this.isDueTodayOrPastDay(activity.schedule_to)
                        );
                        if (this.activityTypeFilter !== 'all') {
                            filtered = filtered.filter(activity => activity.type === this.activityTypeFilter);
                        }
                        return filtered.sort((a, b) => {
                            const aTime = a.schedule_to ? new Date(a.schedule_to).getTime() : Infinity;
                            const bTime = b.schedule_to ? new Date(b.schedule_to).getTime() : Infinity;
                            return aTime - bTime;
                        });
                    }

                    if (this.selectedType === 'inbox' && this.activityTypeFilter === 'all') {
                        return this.activities
                            .filter(activity => ['email', 'patient_message'].includes(activity.type))
                            .sort(this.sortOpenFirstThenByDate);
                    } else if (this.selectedType === 'inbox') {
                        return this.activities
                            .filter(activity => activity.type === this.activityTypeFilter)
                            .sort(this.sortOpenFirstThenByDate);
                    } else if (this.selectedType == 'file') {
                        return this.activities.filter(activity =>
                            activity.type == 'file' && (this.showCompleted || !activity.is_done)
                        ).sort(this.sortOpenFirstThenByDate);
                    } else if (this.selectedType == 'system') {
                        return this.activities.filter(activity => activity.type == 'system');
                    }

                    // Default case: 'all'
                    let filtered = this.activities.filter(activity => activity.type !== 'system');

                    if (!this.showCompleted) {
                        filtered = filtered.filter(activity => !activity.is_done);
                    }

                    // If 'all' tab, respect filter
                    if (this.selectedType == 'all' && this.activityTypeFilter !== 'all') {
                        console.log('filter all and filter on all = ' + this.activityTypeFilter);
                        filtered = filtered.filter(activity => activity.type !== 'system' && activity.type === this.activityTypeFilter);
                    } else if (this.selectedType != 'all' && !['action_needed', 'inbox', 'system'].includes(this.selectedType)) {
                        // Fallback for extraTypes
                        console.log('filter fallback = ' + this.activityTypeFilter);
                        filtered = filtered.filter(activity => activity.type == this.selectedType);
                    }

                    return filtered.sort(this.sortOpenFirstThenByDate);
                }
            },

            watch: {
                selectedType(newType, oldType) {
                    this.activityTypeFilter = 'all';
                    if (newType === 'system' || oldType === 'system') {
                        this.systemPagination.currentPage = 1;
                        this.get();
                    }
                },
            },

            mounted() {
                this.get();

                if (this.extraTypes?.length) {
                    this.extraTypes.forEach(type => {
                        this.types.push(type);
                    });
                }

                this.$emitter.on('on-activity-added', () => this.get());
            },

            methods: {
                /**
                 * Audit (AVG) details of a system activity, grouped like activities/partials/system.blade.php.
                 */
                auditSections(activity) {
                    const a = (activity.type === 'system' && activity.additional) || {};
                    const v = (x) => (x === undefined || x === null || x === '' ? null : x);
                    const who = a.clinic_user || a.person;
                    const sections = [
                        ['Actie', [['Actie', a.action], ['Tijdstip', a.timestamp]]],
                        [a.clinic_user ? 'Kliniekgebruiker' : 'Patiënt', [['Naam', who?.name], ['E-mail', a.clinic_user?.email], ['Keycloak ID', a.clinic_user_keycloak_id ?? a.patient_keycloak_id]]],
                        ['Beheerder', [['Naam', a.admin?.name], ['E-mail', a.admin?.email], ['ID', a.admin?.id]]],
                        ['Netwerk', [['IP-adres', a.network?.ip_address], ['Forwarded for', a.network?.forwarded_for], ['Alle IPs', Array.isArray(a.network?.all_ips) ? a.network.all_ips.join(', ') : a.network?.all_ips]]],
                        ['Browser', [['User Agent', a.client?.user_agent], ['Referer', a.client?.referer]]],
                        ['Sessie', [['Sessie ID', a.session_id], ['Duur', v(a.duration_seconds) === null ? null : a.duration_seconds + ' seconden']]],
                    ];

                    return sections
                        .map(([title, rows]) => ({ title, rows: rows.filter(([, value]) => v(value) !== null) }))
                        .filter(section => section.rows.length);
                },

                hasAudit(activity) {
                    const a = activity.additional || {};

                    return activity.type === 'system' && !!(a.admin || a.network || a.client || a.session_id);
                },

                sortOpenFirstThenByDate(a, b) {
                    if (!a.is_done && b.is_done) return -1;
                    if (a.is_done && !b.is_done) return 1;
                    if (!a.is_done && !b.is_done) {
                        const aDeadline = a.schedule_to;
                        const bDeadline = b.schedule_to;
                        if (aDeadline && bDeadline) return new Date(aDeadline) - new Date(bDeadline);
                        if (aDeadline) return -1;
                        if (bDeadline) return 1;
                    }
                    return this.sortDateFor(b) - this.sortDateFor(a);
                },

                sortDateFor(activity) {
                    const value = activity.completed_at || activity.updated_at || activity.created_at;

                    if (!value) return 0;

                    const time = new Date(value).getTime();

                    return Number.isNaN(time) ? 0 : time;
                },

                get() {
                    this.isLoading = true;

                    const params = {};
                    if (this.selectedType === 'system') {
                        params.tab      = 'system';
                        params.page     = this.systemPagination.currentPage;
                        params.per_page = this.systemPagination.perPage;
                    }

                    this.$axios.get(this.endpoint, { params })
                        .then(response => {
                            this.activities = response.data.data;

                            if (this.selectedType === 'system' && response.data.meta) {
                                this.systemPagination.lastPage    = response.data.meta.last_page;
                                this.systemPagination.total       = response.data.meta.total;
                                this.systemPagination.currentPage = response.data.meta.current_page;
                            }

                            this.isLoading = false;
                        })
                        .catch(error => {
                            console.error(error);
                        });
                },

                markAsDone(activity) {
                    this.$emitter.emit('open-confirm-modal', {
                        agree: () => {
                            this.isUpdating[activity.id] = true;

                            this.$axios.post("{{ route('admin.activities.mark-done', 'replaceId') }}".replace('replaceId', activity.id))
                                .then((response) => {
                                    this.isUpdating[activity.id] = false;

                                    Object.assign(activity, response.data.data);

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                })
                                .catch((error) => {
                                    this.isUpdating[activity.id] = false;

                                    this.$emitter.emit('add-flash', { type: 'error', message: error.response.data.message });
                                });
                        },
                    });
                },

                reopen(activity) {
                    this.$emitter.emit('open-confirm-modal', {
                        agree: () => {
                            this.isUpdating[activity.id] = true;

                            this.$axios.post("{{ route('admin.activities.reopen', 'replaceId') }}".replace('replaceId', activity.id))
                                .then((response) => {
                                    this.isUpdating[activity.id] = false;

                                    Object.assign(activity, response.data.data);

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                })
                                .catch((error) => {
                                    this.isUpdating[activity.id] = false;

                                    this.$emitter.emit('add-flash', { type: 'error', message: error.response.data.message });
                                });
                        },
                    });
                },

                remove(activity) {
                    this.$emitter.emit('open-confirm-modal', {
                        agree: () => {
                            this.isUpdating[activity.id] = true;

                            this.$axios.delete("{{ route('admin.activities.delete', 'replaceId') }}".replace('replaceId', activity.id))
                                .then((response) => {
                                    this.isUpdating[activity.id] = false;

                                    this.activities.splice(this.activities.indexOf(activity), 1);

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                })
                                .catch((error) => {
                                    this.isUpdating[activity.id] = false;

                                    this.$emitter.emit('add-flash', { type: 'error', message: error.response.data.message });
                                });
                        },
                    });
                },

                unlinkEmail(activity) {
                    this.$emitter.emit('open-confirm-modal', {
                        agree: () => {
                            let emailId = activity.parent_id ?? activity.id;

                            this.$axios.delete(this.emailDetachEndpoint, {
                                data: {
                                    email_id: emailId,
                                }
                            })
                                .then((response) => {
                                    let relatedActivities = this.activities.filter(activity => activity.parent_id == emailId || activity.id == emailId);

                                    relatedActivities.forEach(activity => {
                                        const index = this.activities.findIndex(a => a === activity);

                                        if (index !== -1) {
                                            this.activities.splice(index, 1);
                                        }
                                    });

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });
                                })
                                .catch((error) => {
                                    this.$emitter.emit('add-flash', { type: 'error', message: error.response.data.message });
                                });
                        }
                    });
                },

                getCallStatusLabel(status) {
                    const labels = {
                        'not_reachable': 'Niet kunnen bereiken',
                        'voicemail_left': 'Voicemail ingesproken',
                        'spoken': 'Gesproken'
                    };
                    return labels[status] || status;
                },

                getActionIconClass(action) {
                    if (action.type === 'mail') {
                        return 'icon-mail';
                    }

                    if (action.type === 'belstatus') {
                        const icons = {
                            not_reachable: 'icon-error',
                            voicemail_left: 'icon-message',
                            spoken: 'icon-call',
                        };

                        return icons[action.call_status] || 'icon-call';
                    }

                    return 'icon-note';
                },

                // truncateHtml(html, maxLength = 150) {
                //     if (!html) return '';
                //
                //     const tempDiv = document.createElement('div');
                //     tempDiv.innerHTML = html;
                //     const textContent = tempDiv.textContent || tempDiv.innerText || '';
                //
                //     if (textContent.length <= maxLength) {
                //         return textContent;
                //     }
                //
                //     return textContent.substring(0, maxLength) + '...';
                // },

                activitySummaryText(html) {
                    if (!html) return '';

                    // An inert document: markup in the comment never runs (no scripts, no image onerror).
                    const body = new DOMParser().parseFromString(html, 'text/html').body;

                    body.querySelectorAll('style, script, link').forEach(el => el.remove());

                    return (body.textContent || '').replace(/\s+/g, ' ').trim();
                },

                /**
                 * Text a patient typed in the portal is plain text: show it literally (Vue escapes it), never as HTML.
                 */
                activityCommentText(activity) {
                    if (activity.additional?.source === 'patient_portal') {
                        return (activity.comment || '').replace(/\s+/g, ' ').trim();
                    }

                    return this.activitySummaryText(activity.comment);
                },

                truncate(value, maxLength = 60) {
                    if (!value) {
                        return '';
                    }
                    const text = String(value);
                    if (text.length <= maxLength) {
                        return text;
                    }
                    return text.slice(0, maxLength - 1) + '…';
                },

                getTypeClass(activity) {
                    let type = activity.type;

                    if (['email', 'patient_message'].includes(type) && ! activity.is_read) {
                        type += '_unread';
                    }

                    return this.typeClasses[type] ?? this.typeClasses['default'];
                },

                getEntitySourceBadgeClass(type) {
                    return this.entitySourceBadgeClasses[type]
                        ?? 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300';
                },

                isToday(dateStr) {
                    if (!dateStr) return false;
                    const d = new Date(dateStr);
                    const now = new Date();
                    return d.getFullYear() === now.getFullYear()
                        && d.getMonth() === now.getMonth()
                        && d.getDate() === now.getDate();
                },

                isPast(dateStr) {
                    if (!dateStr) return false;
                    return new Date(dateStr).getTime() < Date.now();
                },

                isDueTodayOrPastDay(dateStr) {
                    if (!dateStr) return false;
                    const d = new Date(dateStr);
                    const startOfDay = new Date(d.getFullYear(), d.getMonth(), d.getDate());
                    return startOfDay.getTime() <= Date.now();
                },

                isPastDay(dateStr) {
                    if (!dateStr) return false;
                    const d = new Date(dateStr);
                    const endOfDay = new Date(d.getFullYear(), d.getMonth(), d.getDate(), 23, 59, 59, 999);
                    return endOfDay.getTime() < Date.now();
                },
            },
        });
    </script>
@endPushOnce
