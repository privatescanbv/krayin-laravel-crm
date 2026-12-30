@php use App\Enums\PaymentType;use App\Enums\PipelineStage; use App\Services\Afb\AfbDispatchService; @endphp
@props([
    'order',
    'afbNeedsManualBanner' => false,
    'afbHasBatchSuccess' => false,
    'afbSendUrl' => null,
    'avbDispatchReadiness' => ['is_ready' => false, 'is_late' => false, 'is_all_sent' => false, 'needs_manual_send' => false, 'planned_at' => null, 'reasons' => []],
])

<div class="flex w-full flex-col gap-4 rounded-lg">

    @if ($afbNeedsManualBanner && $afbSendUrl && bouncer()->hasPermission('orders.edit'))
        <div
            class="rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-100">
            <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
                <div class="space-y-2">
                    <p class="font-semibold">AFB: handmatige verzending nodig</p>
                    <p class="text-amber-900/90 dark:text-amber-100/90">
                        Het eerste onderzoek
                        @if ($order->firstExaminationCarbon())
                            ({{ $order->firstExaminationCarbon()?->timezone(config('app.timezone'))->format('d-m-Y H:i') }}
                            )
                        @endif
                        staat gepland, maar de batch-deadline (de dag vóór het onderzoek om
                        {{ AfbDispatchService::AFB_LATE_BOOKING_CUTOFF_HOUR }}:00) is verstreken.
                        De gebruikelijke automatische batch wordt daardoor niet meer verstuurd;
                        u moet de AFB nu zelf versturen naar de kliniek.
                    </p>
                    @if ($afbHasBatchSuccess)
                        <p class="text-xs text-amber-800 dark:text-amber-200/90">
                            Er is al een succesvolle batch-verzending voor deze order geregistreerd; controleer of een
                            extra individuele verzending nog nodig is.
                        </p>
                    @else
                        <p class="text-xs text-amber-800 dark:text-amber-200/90">
                            Er is nog geen succesvolle batch-AFB voor deze order geregistreerd voor de betreffende
                            afdeling(en).
                        </p>
                    @endif
                </div>
                <div class="flex flex-col gap-2 shrink-0">
                    <v-order-afb-send-button send-url="{{ $afbSendUrl }}"></v-order-afb-send-button>
                    {{--                    <a href="{{ route('admin.orders.afb_send', $order->id) }}"--}}
                    {{--                       class="secondary-button text-center text-xs whitespace-nowrap">--}}
                    {{--                        Email samenstellen--}}
                    {{--                    </a>--}}
                </div>
            </div>
        </div>
    @endif

    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="flex items-center justify-between gap-4">
            <h3 class="text-lg font-semibold text-gray-900 dark:text-white">Algemene informatie Order</h3>

            <div class="direction-row flex items-center gap-4">
                @if ($order->sales_lead_id)
                    @php
                        $confirmStageIds = [
                            \App\Enums\PipelineStage::ORDER_WACHTEN_UITVOERING->id(),
                            \App\Enums\PipelineStage::ORDER_WACHTEN_UITVOERING_HERNIA->id(),
                            \App\Enums\PipelineStage::ORDER_INGEPLAND->id(),
                            \App\Enums\PipelineStage::ORDER_INGEPLAND_HERNIA->id(),
                        ];
                        $confirmDisabled = ! in_array($order->pipeline_stage_id, $confirmStageIds);
                        $confirmProgress = ($order->combine_order === false)
                            ? $order->confirmationProgress()
                            : null;
                    @endphp
                    <a
                        href="{{ route('admin.orders.confirm', $order->id) }}"
                        class="secondary-button flex items-center gap-1 border hover:border-neutral-text hover:text-neutral-text {{ $confirmDisabled ? 'pointer-events-none opacity-60' : '' }}"
                        @if($confirmDisabled) aria-disabled="true" tabindex="-1" @endif
                        title="{{ $confirmDisabled ? 'Eerst order op Ingepland zetten' : '' }}"
                    >
                        @if ($confirmProgress && $confirmProgress['total'] > 0)
                            @if ($confirmProgress['confirmed'] >= $confirmProgress['total'])
                                <span class="mr-1 text-green-600">&#10003;</span>Afspraak bevestigd
                            @else
                                Afspraak bevestigen ({{ $confirmProgress['confirmed'] }}/{{ $confirmProgress['total'] }}
                                )
                            @endif
                        @else
                            Afspraak bevestigen
                        @endif
                    </a>
                @endif
                @if (bouncer()->hasPermission('orders.edit'))
                    <a href="{{ route('admin.planning.monitor.order', ['orderId' => $order->id]) }}"
                       class="secondary-button flex items-center gap-1 border hover:border-neutral-text hover:text-neutral-text">
                        Resource Planner
                    </a>
                @endif
                @if (bouncer()->hasPermission('orders.edit'))
                    <a href="{{ route('admin.orders.edit', $order->id) }}"
                       class="secondary-button flex items-center gap-1 border hover:border-neutral-text hover:text-neutral-text">
                        <span class="icon-edit text-base"></span><span>Bewerk order</span>
                    </a>
                @endif

                @if (bouncer()->hasPermission('orders.delete'))
                    <v-order-delete
                        delete-url="{{ route('admin.orders.delete', ['id' => $order->id]) }}"
                        redirect-url="{{ route('admin.orders.index') }}"
                        :order-name='@json($order->title ?? $order->name ?? '')'
                    ></v-order-delete>
                @endif
            </div>
        </div>
    </div>

    <!-- Stages Navigation -->
    @include('admin::leads.view.stages',[
        'overridePipeline' => $order->stage->pipeline,
        'overrideStage' => $order->stage,
        'overrideUpdateUrl' => route('admin.orders.stage.update', $order->id),
        'order' => $order,
    ])

    <!-- Checks Card -->
    @php
        $orderChecks      = $order->orderChecks ?? collect();
        $checksTotal      = $orderChecks->count();
        $checksDone       = $orderChecks->where('done', true)->count();
        $checksPct        = $checksTotal > 0 ? round($checksDone / $checksTotal * 100) : 0;
        $checksAllDone    = $checksTotal > 0 && $checksDone === $checksTotal;
        $checksEditUrl    = bouncer()->hasPermission('orders.edit') ? route('admin.orders.edit', $order->id) . '#checks' : null;
    @endphp
    <div class="rounded-lg border bg-white dark:border-gray-800 dark:bg-gray-900 overflow-hidden">
        <div class="flex items-center justify-between px-4 py-3 border-b border-gray-200 dark:border-gray-800">
            <div class="flex items-center gap-3">
                <span class="icon-check text-xl text-gray-600 dark:text-gray-400"></span>
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Checks</h3>
            </div>
            <div class="flex items-center gap-2">
                @if ($checksTotal > 0)
                    <span class="text-xs font-medium px-2 py-0.5 rounded-full
                        {{ $checksAllDone ? 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400' : 'bg-gray-100 text-gray-600 dark:bg-gray-800 dark:text-gray-300' }}">
                        {{ $checksDone }}/{{ $checksTotal }} afgevinkt
                    </span>
                @endif
                @if ($checksEditUrl)
                    <a href="{{ $checksEditUrl }}"
                       class="secondary-button flex items-center gap-1 border hover:border-neutral-text hover:text-neutral-text text-xs">
                        <span class="icon-edit text-sm"></span>
                        <span>{{ $checksTotal > 0 ? 'Beheer checks' : 'Checks toevoegen' }}</span>
                    </a>
                @endif
            </div>
        </div>

        <div class="p-4">
            @if ($checksTotal > 0)
                {{-- Progress bar --}}
                <div class="mb-3 h-2 w-full rounded-full bg-gray-200 dark:bg-gray-700">
                    <div
                        class="h-2 rounded-full transition-all duration-300 {{ $checksAllDone ? 'bg-green-500' : 'bg-brandColor' }}"
                        style="width: {{ $checksPct }}%"></div>
                </div>

                {{-- Open check items only --}}
                @php $openChecks = $orderChecks->where('done', false); @endphp
                @if ($openChecks->isNotEmpty())
                    <ul class="grid grid-cols-1 gap-1.5 sm:grid-cols-2">
                        @foreach ($openChecks as $check)
                            <li class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                                <span class="icon-radio-normal text-gray-400 shrink-0"></span>
                                <span class="truncate">{{ $check->name }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-sm text-green-600 dark:text-green-400">Alle checks afgerond.</p>
                @endif
            @else
                <p class="text-sm text-gray-400 dark:text-gray-500">Geen checks toegevoegd aan deze order.</p>
            @endif
        </div>
    </div>

    <!-- Order Details Card -->
    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="flex items-center justify-between border-b border-gray-200 px-4 py-3 dark:border-gray-800">
            <div class="flex items-center gap-3">
                <span class="icon-menu text-xl text-gray-600 dark:text-gray-400"></span>
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Order gegevens</h3>
            </div>
            <div class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <span class="icon-calendar text-base"></span>
                <span>Laatst bijgewerkt: {{ $order->updated_at->format('d M Y') }}</span>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-4 text-sm">
            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Ordernummer</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    {{ $order->order_number ?: '-' }}
                </span>
            </div>
            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Titel</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    {{ $order->title ?: '-' }}
                </span>
            </div>
            {{-- Totaalprijs links, Betaling klant rechts --}}
            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Totaalprijs</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    @if($order->total_price)
                        &euro; {{ number_format($order->total_price, 2, ',', '.') }}
                    @else
                        -
                    @endif
                </span>
            </div>
            <div class="flex flex-col gap-1">
                <span class="text-gray-500 dark:text-gray-400">Betaling klant</span>
                @php
                    $paymentStatus  = $order->paymentStatus();
                    $pendingRefund  = $order->payments->where('type', PaymentType::REFUND)->whereNull('paid_at')->sum('amount');
                @endphp
                <span
                    class="inline-flex w-fit items-center px-2 py-0.5 text-xs font-medium rounded-full {{ $paymentStatus->badgeClass() }}">
                    {{ $paymentStatus->label() }}
                </span>
                @if($pendingRefund > 0)
                    <span
                        class="inline-flex w-fit items-center gap-1 px-2 py-0.5 text-xs font-medium rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">
                        <span>&#8593;</span> Terugbetalen &euro;&nbsp;{{ number_format($pendingRefund, 2, ',', '.') }}
                    </span>
                @endif
            </div>
            {{-- Inkoopprijs links, Inkoop status rechts --}}
            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Totale inkoopprijs</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    &euro; {{ number_format($order->totalPurchasePrice(), 2, ',', '.') }}
                </span>
            </div>
            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Inkoop status</span>
                @php $purchaseStatus = $order->purchaseStatus(); @endphp
                <span
                    class="inline-flex w-fit items-center px-2 py-0.5 text-xs font-medium rounded-full {{ $purchaseStatus->badgeClass() }}">
                    {{ $purchaseStatus->label() }}
                </span>
            </div>
            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Eerste onderzoek</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    {{ $order->firstExaminationCarbon()?->format('d-m-Y H:i') ?? '-' }}
                    {{--                    @if ($order->hasFirstExaminationOverride())--}}
                    {{--                        <span class="text-xs text-gray-400 dark:text-gray-500">--}}
                    {{--                            Berekend: {{ $order->earliestScheduledResourceSlotStart()?->format('d-m-Y H:i') }}--}}
                    {{--                        </span>--}}
                    {{--                    @endif--}}
                </span>
            </div>

            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Gecombineerde order</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    {{ $order->combine_order ? 'Ja' : 'Nee' }}
                </span>
            </div>

            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Factuurnummer</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    {{ $order->invoice_number ?: '-' }}
                </span>
            </div>

            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Vergoeding zorgverzekeraar</span>
                <span class="font-medium text-gray-800 dark:text-white" data-testid="insurance-reimbursement">
                    {{ App\Support\Insurance\ReimbursementAmount::format($order->insurance_reimbursement) }}
                </span>
            </div>

            <div class="flex flex-col">
                <span class="text-gray-500 dark:text-gray-400">Zakelijk</span>
                <span class="font-medium text-gray-800 dark:text-white">
                    {{ $order->is_business ? 'Ja' : 'Nee' }}
                </span>
            </div>

            @if($order->is_business)
                <div class="flex flex-col col-span-2">
                    <span class="text-gray-500 dark:text-gray-400">Organisatie</span>
                    @if($order->organization)
                        <a href="{{ route('admin.contacts.organizations.view', $order->organization->id) }}"
                           class="font-medium text-brandColor hover:underline">
                            {{ $order->organization->name }}
                        </a>
                    @else
                        <span class="font-medium text-red-600 dark:text-red-400">Niet ingesteld</span>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- AFB Status Card -->
    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <div class="mb-3 flex items-center justify-between">
            <h3 class="text-base font-semibold text-gray-900 dark:text-white">AFB status</h3>
            @if (bouncer()->hasPermission('orders.edit'))
                <a href="{{ route('admin.orders.afb_send', $order->id) }}"
                   class="secondary-button flex items-center gap-1 border text-xs hover:border-neutral-text hover:text-neutral-text">
                    <span class="icon-mail text-sm"></span>
                    <span>Handmatig verzenden</span>
                </a>
            @endif
        </div>

        {{-- AFB dispatch status --}}
        @php
            $avbReady   = $avbDispatchReadiness['is_ready'];
            $avbPlanned = $avbDispatchReadiness['planned_at'];
            $avbReasons = $avbDispatchReadiness['reasons'];
            $afbNeedsManualSending = $avbDispatchReadiness['needs_manual_send'];
            $afbAllSent = $avbDispatchReadiness['is_all_sent'];
            $isHerniapoli = $avbDispatchReadiness['is_herniapoli'] ?? false;
            $isPostExecution = in_array((int) $order->pipeline_stage_id, PipelineStage::getStageIdsAtOrAfterExecution(), true);
        @endphp
        <div class="mb-3 flex flex-wrap items-center gap-2 text-sm">
            @if ($isHerniapoli)
                <span
                    class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400">
                    Niet van toepassing — Herniapoli orders ontvangen geen AFB
                </span>
            @elseif ($afbNeedsManualSending)
                <span
                    class="inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/30 dark:text-amber-300">
                    ⚠ Klaar voor verzending (handmatig verzenden vereist)
                </span>
            @elseif ($afbAllSent)
                <span
                    class="inline-flex items-center gap-1 rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900/30 dark:text-green-400">
                    ✓ Verzonden
                </span>
            @elseif ($avbReady)
                <span
                    class="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-medium text-blue-800 dark:bg-blue-900/30 dark:text-blue-400">
                    ✓ Klaar voor verzending
                </span>
                @if ($avbPlanned)
                    <span class="text-xs text-gray-500 dark:text-gray-400">
                        Batch gepland op {{ $avbPlanned->format('d-m-Y') }} om {{ $avbPlanned->format('H:i') }}
                    </span>
                @endif
            @elseif (!$isPostExecution)
                <span
                    class="inline-flex items-center gap-1 rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-700 dark:bg-red-900/30 dark:text-red-400">
                    ✗ Niet Klaar voor verzending
                </span>
                @if (!empty($avbReasons))
                    <ul class="mt-0.5 list-inside list-disc text-xs text-gray-500 dark:text-gray-400">
                        @foreach ($avbReasons as $reason)
                            <li>{{ $reason }}</li>
                        @endforeach
                    </ul>
                @endif
            @endif
        </div>

        {{-- AFB status per afdeling/persoon --}}
        @if($afbStatusRows->isNotEmpty())
            <div class="border-t border-gray-100 pt-3 dark:border-gray-800">
                <div class="space-y-2 text-sm">
                    @foreach($afbStatusRows as $row)
                        @php
                            $department = $row['department'];
                            $person     = $row['person'];
                            $dispatch   = $row['dispatch'];
                        @endphp
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2 min-w-0">
                                <a href="{{ route('admin.clinics.view', $department->clinic_id) }}"
                                   class="text-gray-700 hover:underline dark:text-gray-300 shrink-0">{{ $department->clinic?->name }}</a>
                                <span class="text-gray-400">›</span>
                                <a href="{{ route('admin.clinic_departments.edit', $department->id) }}"
                                   class="text-gray-500 hover:underline dark:text-gray-400 truncate">{{ $department->name }}</a>
                                @if($person)
                                    <span class="text-gray-400">›</span>
                                    <span class="text-gray-600 dark:text-gray-400 truncate">{{ $person->name }}</span>
                                @endif
                            </div>
                            @if($dispatch)
                                <div class="flex items-center gap-2 shrink-0">
                                    <span
                                        class="inline-flex items-center gap-1 rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900/30 dark:text-green-400">
                                        ✓ Verzonden {{ $dispatch->sent_at->format('d-m-Y H:i') }}
                                    </span>
                                    <a href="{{ route('admin.clinic-guide.afb-pdf.view', ['personDocumentId' => $dispatch->id]) }}"
                                       target="_blank" rel="noopener noreferrer"
                                       class="text-xs text-indigo-600 hover:underline dark:text-indigo-400">
                                        Bekijk formulier
                                    </a>
                                    @if (bouncer()->hasPermission('orders.edit'))
                                        <v-afb-delete-button
                                            delete-url="{{ route('admin.orders.afb.delete', ['orderId' => $order->id, 'personDocumentId' => $dispatch->id]) }}"
                                        ></v-afb-delete-button>
                                    @endif
                                </div>
                            @else
                                <span
                                    class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-400 shrink-0">
                                    Nog niet verzonden
                                </span>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

    <!-- Sales Lead Card -->
    <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
        <h4 class="mb-4 font-semibold text-gray-800 dark:text-white">
            Gekoppelde Sales & Lead
        </h4>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

            {{-- Sales --}}
            <div class="flex items-center gap-3">
                <span class="icon-sales text-xl text-gray-500 dark:text-gray-400"></span>

                <div class="flex flex-col leading-tight">
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    Sales
                </span>

                    @if (bouncer()->hasPermission('sales-leads.view'))
                        <a href="{{ route('admin.sales-leads.view', $order->salesLead->id) }}"
                           class="font-medium text-brandColor hover:underline">
                            {{ $order->salesLead->getContactPersonOrFirstPerson()?->name ?? $order->salesLead->name }}
                        </a>
                    @else
                        <span class="font-medium text-gray-800 dark:text-white">
                            {{ $order->salesLead->getContactPersonOrFirstPerson()?->name ?? $order->salesLead->name }}
                        </span>
                    @endif
                </div>
            </div>

            {{-- Lead --}}
            <div class="flex items-center gap-3">
                <span class="icon-leads text-xl text-gray-500 dark:text-gray-400"></span>

                <div class="flex flex-col leading-tight">
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    Lead
                </span>

                    @php $orderLead = $order->salesLead->lead_id ? \App\Support\LeadReference::presentation((int) $order->salesLead->lead_id) : null; @endphp
                    @if ($orderLead && $orderLead['url'])
                        <a href="{{ $orderLead['url'] }}"
                           class="font-medium text-brandColor hover:underline">
                            {{ $order->salesLead->getContactPersonOrFirstPerson()?->name ?? $orderLead['name'] }}
                        </a>
                    @elseif ($orderLead)
                        <span class="font-medium italic text-amber-800 dark:text-amber-300">{{ $orderLead['name'] }}</span>
                    @endif
                </div>
            </div>

        </div>
    </div>

    <!-- Order Items Card -->
    @if($order->orderItems && $order->orderItems->count() > 0)
        @php
            $canEditOrderItems = bouncer()->hasPermission('orders.order_items.edit');
        @endphp
        <div class="rounded-lg border bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
            <h4 class="mb-4 font-semibold text-gray-800 dark:text-white">Order Items</h4>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                    <tr class="border-b border-gray-200 dark:border-gray-700">
                        <th class="px-2 py-2 text-left font-medium text-gray-500 dark:text-gray-400">Product</th>
                        <th class="px-2 py-2 text-left font-medium text-gray-500 dark:text-gray-400">Persoon</th>
                        <th class="px-2 py-2 text-right font-medium text-gray-500 dark:text-gray-400">Aantal</th>
                        <th class="px-2 py-2 text-right font-medium text-gray-500 dark:text-gray-400">Prijs</th>
                        <th class="px-2 py-2 text-right font-medium text-gray-500 dark:text-gray-400">Totale inkoop</th>
                        <th class="px-2 py-2 text-center font-medium text-gray-500 dark:text-gray-400">Status</th>
                        @if($canEditOrderItems)
                            <th class="w-10 px-2 py-2"></th>
                        @endif
                    </tr>
                    </thead>
                    <tbody>
                    @foreach($order->orderItems as $item)
                        @php
                            $statusClasses = $item->status?->badgeClass() ?? 'bg-neutral-bg text-gray-800';
                        @endphp
                        <tr class="border-b border-gray-100 dark:border-gray-800">
                            <td class="px-2 py-2 text-gray-800 dark:text-white">
                                {{ $item->getProductName() ?: '-' }}
                            </td>
                            <td class="px-2 py-2 text-gray-800 dark:text-white">
                                {{ $item->person?->name ?? '-' }}
                            </td>
                            <td class="px-2 py-2 text-right text-gray-800 dark:text-white">
                                {{ $item->quantity }}
                            </td>
                            <td class="px-2 py-2 text-right text-gray-800 dark:text-white">
                                &euro; {{ number_format($item->total_price ?? 0, 2, ',', '.') }}
                            </td>
                            <td class="px-2 py-2 text-right text-gray-800 dark:text-white">
                                &euro; {{ number_format((float) $item->resolvedPurchasePrice()->purchase_price, 2, ',', '.') }}
                            </td>
                            <td class="px-2 py-2 text-center">
                                @if($item->status)
                                    <span
                                        class="inline-flex items-center px-2 py-1 text-xs font-medium rounded-full {{ $statusClasses }}">
                                            {{ $item->status->label() }}
                                        </span>
                                @else
                                    <span class="text-gray-400 text-xs">-</span>
                                @endif
                            </td>
                            @if($canEditOrderItems)
                                <td class="px-2 py-2 text-right">
                                    <a href="{{ route('admin.order_items.edit', $item->id) }}" title="Bewerken">
                                        <i class="icon-edit cursor-pointer text-2xl"></i>
                                    </a>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @include('adminc.info_cards.order-section', ['order' => $order])

    <!-- Persons Card -->
    @if($order->salesLead && $order->salesLead->persons && $order->salesLead->persons->count() > 0)
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-2">
            @foreach ($order->salesLead->persons as $person)
                @include('adminc::persons.person', ['person' => $person])
            @endforeach
        </div>
    @endif

</div>
