@props([
    'activitiesCount',
    'showOrders' => false,
    'showMarketing' => true,
    'showAnamnesis' => true,
    'showPartnerProducts' => false,
    'showResources' => false,
    'showAfbDispatches' => false,
    'showDepartments' => false,
    'showStaff' => false,
    'staffCount' => null,
    'showInkoopAfletteren' => false,
    'showLeads' => false,
    'showSales' => false,
    'showPatientMessages' => false,
    'showTeamChat' => false,
    'teamChatCount' => 0,
    'showAfletteren' => false,
    'showPayments' => false,
    'showGvl' => false,
    'showInfoCards' => false,
    'infoCardsCount' => 0,
    'showSharedAccess' => false,
    'sharedAccessCount' => 0,
])
<!-- Vertical Navigation Menu -->
<div class="border-t border-gray-200 p-4 dark:border-gray-800">
    <nav class="flex flex-col gap-1 text-sm font-medium">
        <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                :class="leadDetailSection === 'algemeen'
                            ? 'bg-brandColor text-white dark:bg-brandColor'
                            : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                @click="setSection('algemeen')"
        >
            <span class="icon-user text-xl"></span>
            Algemeen
        </button>

        @if ($showInfoCards)
            <button type="button" class="flex items-center justify-between rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'infokaarten'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('infokaarten')"
            >
                <div class="flex items-center gap-2">
                    <span class="icon-note text-xl"></span>
                    Infokaarten
                </div>
                <span class="flex h-5 w-5 items-center justify-center rounded bg-gray-100 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                      data-info-cards-count="{{ $infoCardsCount }}"
                >{{ $infoCardsCount }}</span>
            </button>
        @endif

        @if ($showPatientMessages)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'patient-berichten'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-600 hover:bg-neutral-bg dark:text-gray-300 dark:hover:bg-gray-800'"
                    @click="setSection('patient-berichten')"
            >
                <span class="icon-patient-message text-xl"></span>
                Patientberichten
            </button>
        @endif

        <button type="button" class="flex justify-between items-center rounded-md px-3 py-2 text-left transition"
                :class="leadDetailSection === 'activiteiten'
                            ?
                            'bg-brandColor text-white dark:bg-brandColor' :
                            'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                @click="setSection('activiteiten')">
            <div class="flex items-center gap-2">
                <span class="icon-activity text-xl"></span>
                Activiteiten
            </div>
            <span class="flex items-center justify-center h-5 w-5 rounded text-xs font-semibold"
                  :class="leadDetailSection === 'activiteiten' ? 'bg-error text-white' : 'bg-red-100 text-red-600'"
            >{{ $activitiesCount }}</span>
        </button>

        @if ($showAfletteren)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'afletteren'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('afletteren')"
            >
                <span class="icon-stats text-xl"></span>
                Afletteren
            </button>
        @endif

        @if ($showPayments)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'betalingen'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('betalingen')"
            >
                <span class="icon-stats text-xl"></span>
                Betalingen Klant
            </button>
        @endif

        @if ($showGvl)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'gvl'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('gvl')"
            >
                <span class="icon-anamnesis text-xl"></span>
                GVL Formulier
            </button>
        @endif

        @if ($showPartnerProducts)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'partner-products'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('partner-products')"
            >
                <span class="icon-product text-xl"></span>
                Partner Producten
            </button>
        @endif

        @if ($showResources)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'resources'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('resources')"
            >
                <span class="icon-setting text-xl"></span>
                Resources
            </button>
        @endif

        @if ($showAfbDispatches)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'afb-verzendingen'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('afb-verzendingen')"
            >
                <span class="icon-file text-xl"></span>
                AFB verzendingen
            </button>
        @endif

        @if ($showDepartments)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'afdelingen'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('afdelingen')"
            >
                <span class="icon-organization text-xl"></span>
                Afdelingen
            </button>
        @endif

        @if ($showStaff)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'personeel'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('personeel')"
            >
                <span class="icon-settings-user text-xl"></span>
                Personeel{{ $staffCount !== null ? " ($staffCount)" : '' }}
            </button>
        @endif

        @if ($showInkoopAfletteren)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'inkoop-afletteren'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('inkoop-afletteren')"
            >
                <span class="icon-dollar text-xl"></span>
                Inkoop afletteren
            </button>
        @endif

        @if ($showAnamnesis)
        <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                :class="leadDetailSection === 'anamnese'
                            ? 'bg-brandColor text-white dark:bg-brandColor'
                            : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                @click="setSection('anamnese')"
        >
            <span class="icon-anamnesis text-xl"></span>
            Anamnese
        </button>
        @endif
        @if ($showOrders)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'orders'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('orders')"
            >
              <span class="icon-order text-xl"></span>
                Orders
            </button>
        @endif
        @if ($showTeamChat)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'teamchat'
                                ? 'bg-brandColor text-white dark:bg-brandColor'
                                : 'text-gray-600 hover:bg-neutral-bg dark:text-gray-300 dark:hover:bg-gray-800'"
                    @click="setSection('teamchat')"
            >
                <span class="icon-patient-message text-xl"></span>
                Teamchat
                @if ($teamChatCount > 0)
                    <span class="ml-auto flex h-5 min-w-5 items-center justify-center rounded bg-red-100 px-1 text-xs font-semibold text-red-600">{{ $teamChatCount }}</span>
                @endif
            </button>
        @endif
        @if ($showMarketing)
        <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                :class="leadDetailSection === 'marketing'
                            ? 'bg-brandColor text-white dark:bg-brandColor'
                            : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                @click="setSection('marketing')"
        >
            <span class="icon-stats text-xl"></span>
            Marketing
        </button>
        @endif
        @if ($showLeads)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'leads'
                            ? 'bg-brandColor text-white dark:bg-brandColor'
                            : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('leads')"
            >
                <span class="icon-stats text-xl"></span>
                Leads
            </button>
        @endif
        @if ($showSales)
            <button type="button" class="flex items-center gap-2 rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'sales'
                            ? 'bg-brandColor text-white dark:bg-brandColor'
                            : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('sales')"
            >
                <span class="icon-sales text-xl"></span>
                Sales
            </button>
        @endif
        @if ($showSharedAccess)
            <button type="button" class="flex items-center justify-between rounded-md px-3 py-2 text-left transition"
                    :class="leadDetailSection === 'gedeelde-toegang'
                            ? 'bg-brandColor text-white dark:bg-brandColor'
                            : 'text-gray-700 hover:bg-neutral-bg dark:text-gray-200 dark:hover:bg-gray-800'"
                    @click="setSection('gedeelde-toegang')"
                    data-menu-item="gedeelde-toegang"
            >
                <div class="flex items-center gap-2">
                    <span class="icon-settings-user text-xl"></span>
                    Gedeelde toegang
                </div>
                @if ($sharedAccessCount > 0)
                    <span class="flex h-5 min-w-5 items-center justify-center rounded bg-gray-100 px-1 text-xs font-semibold text-gray-600 dark:bg-gray-800 dark:text-gray-300"
                          data-shared-access-count="{{ $sharedAccessCount }}"
                    >{{ $sharedAccessCount }}</span>
                @endif
            </button>
        @endif
    </nav>
</div>
