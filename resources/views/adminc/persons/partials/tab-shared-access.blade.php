@php
    use App\Services\PatientPortal\PatientSaleAccess;
    use App\Models\PatientShare;

    /**
     * Gedeelde toegang (ticket #795): who has access now through a mandate or a share. Never the purpose, a link, a code
     * or a token; a received mandate has no button. Text from the portal is inside v-pre, so Vue never compiles it.
     *
     * @var \Webkul\Contact\Models\Person $person
     * @var array{given: \Illuminate\Support\Collection, received: \Illuminate\Support\Collection, shares: \Illuminate\Support\Collection} $sharedAccess
     */
    $canEnd = bouncer()->hasPermission('contacts.persons.edit');
    $canViewSales = bouncer()->hasPermission('sales-leads.view');
    $localTime = fn ($time) => $time?->setTimezone(config('app.timezone'))->format('d-m-Y H:i');
@endphp

<div class="flex w-full flex-col gap-4">
    <div class="rounded-lg border bg-white px-4 py-3 dark:border-gray-800 dark:bg-gray-900">
        <div class="text-xl font-bold text-gray-900 dark:text-gray-100">
            Gedeelde toegang
        </div>
    </div>

    @if ($sharedAccess['given']->isEmpty() && $sharedAccess['received']->isEmpty() && $sharedAccess['shares']->isEmpty())
        <div class="rounded-lg border bg-white px-4 py-6 text-sm text-gray-600 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300" data-shared-access-empty>
            Niemand heeft nu toegang via een machtiging of gedeelde link.
        </div>
    @endif

    @if ($sharedAccess['given']->isNotEmpty())
        <x-adminc::persons.shared-access-section title="Gegeven machtigingen" data-shared-access-part="given">
            @foreach ($sharedAccess['given'] as $mandate)
                <div class="flex items-start justify-between gap-4 py-3" data-shared-access-row="mandate-{{ $mandate->id }}">
                    <div class="flex flex-col gap-1 text-gray-700 dark:text-gray-300" v-pre>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $mandate->recipient_name }}</span>
                        <span>
                            Dossier:
                            @if ($canViewSales && $mandate->salesLead)
                                <a href="{{ route('admin.sales-leads.view', $mandate->sales_lead_id) }}" class="text-brandColor hover:underline">{{ $mandate->salesLead->name }}</a>
                            @else
                                {{ $mandate->salesLead?->name ?? "#{$mandate->sales_lead_id}" }}
                            @endif
                        </span>
                        <span>
                            Rechten: {{ collect($mandate->permissions)->map(fn ($scope) => PatientSaleAccess::SCOPE_LABELS[$scope] ?? $scope)->push(...($mandate->can_act ? ['mag handelen'] : []))->implode(', ') }}
                        </span>
                        <span>Status: {{ $mandate->status()->label() }}</span>
                        @if ($mandate->valid_until)
                            <span>Einddatum: {{ $localTime($mandate->valid_until) }}</span>
                        @endif
                    </div>

                    @if ($canEnd)
                        <x-adminc::persons.shared-access-end-button
                            :action="$mandate->accepted_at === null
                                ? route('admin.contacts.persons.shared_access.mandates.cancel', [$person->id, $mandate->id])
                                : route('admin.contacts.persons.shared_access.mandates.revoke', [$person->id, $mandate->id])"
                            :label="$mandate->accepted_at === null ? 'Annuleren' : 'Intrekken'"
                            :title="$mandate->accepted_at === null ? 'Uitnodiging annuleren' : 'Machtiging intrekken'"
                        />
                    @endif
                </div>
            @endforeach
        </x-adminc::persons.shared-access-section>
    @endif

    @if ($sharedAccess['received']->isNotEmpty())
        <x-adminc::persons.shared-access-section title="Ontvangen machtigingen" data-shared-access-part="received">
            @foreach ($sharedAccess['received'] as $mandate)
                <div class="flex flex-col gap-1 py-3 text-gray-700 dark:text-gray-300" data-shared-access-row="received-{{ $mandate->id }}" v-pre>
                    <span>
                        Patiënt:
                        <a href="{{ route('admin.contacts.persons.view', $mandate->person_id) }}" class="font-semibold text-brandColor hover:underline">{{ $mandate->person?->name }}</a>
                    </span>
                    <span>
                        Dossier:
                        @if ($canViewSales && $mandate->salesLead)
                            <a href="{{ route('admin.sales-leads.view', $mandate->sales_lead_id) }}" class="text-brandColor hover:underline">{{ $mandate->salesLead->name }}</a>
                        @else
                            {{ $mandate->salesLead?->name ?? "#{$mandate->sales_lead_id}" }}
                        @endif
                    </span>
                </div>
            @endforeach
        </x-adminc::persons.shared-access-section>
    @endif

    @if ($sharedAccess['shares']->isNotEmpty())
        <x-adminc::persons.shared-access-section title="Gedeelde links" data-shared-access-part="shares">
            @foreach ($sharedAccess['shares'] as $share)
                <div class="flex items-start justify-between gap-4 py-3" data-shared-access-row="share-{{ $share->id }}">
                    <div class="flex flex-col gap-1 text-gray-700 dark:text-gray-300" v-pre>
                        <span class="font-semibold text-gray-900 dark:text-gray-100">{{ $share->recipient_name }}</span>
                        <span>{{ $share->recipient_email }}</span>
                        <span>Documenten: {{ $share->documents->map(fn ($document) => $document->file?->name ?? "#{$document->activity_file_id}")->implode(', ') }}</span>
                        <span>
                            {{ collect([PatientShare::ACTION_VIEW => 'Bekijken', PatientShare::ACTION_DOWNLOAD => 'Downloaden'])->only($share->actions)->implode(' en ') }}
                        </span>
                        <span>Geldig tot: {{ $localTime($share->valid_until) }}</span>
                    </div>

                    @if ($canEnd)
                        <x-adminc::persons.shared-access-end-button
                            :action="route('admin.contacts.persons.shared_access.shares.revoke', [$person->id, $share->id])"
                            label="Intrekken"
                            title="Gedeelde link intrekken"
                        />
                    @endif
                </div>
            @endforeach
        </x-adminc::persons.shared-access-section>
    @endif
</div>
