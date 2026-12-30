<?php

namespace App\Services\PatientPortal;

use App\Enums\ContactLabel;
use App\Enums\PipelineStage;
use App\Enums\ProductType as ProductTypeEnum;
use App\Enums\ResourceType as ResourceTypeEnum;
use App\Models\Address;
use App\Models\Clinic;
use App\Models\ClinicDepartment;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PatientMandate;
use App\Models\PatientShare;
use App\Models\ProductType;
use App\Models\Resource;
use App\Models\ResourceOrderItem;
use App\Models\ResourceType;
use App\Models\SalesLead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Product\Models\Product;

/**
 * Fictitious data for the API acceptance of the patient portal (ticket #792), for the supplier's test environment and the
 * release tests: patient A with a Privatescan sale (an appointment with an order line for A, booked on a fictitious
 * clinic, and a published report), patient B with a Herniapoli sale, both sales from a lead, a mandate of A for B on the sale of A (dossier and documents), and a share of the report of A.
 *
 * Idempotent: every record has a fixed marker (person external_id, names and titles) and is reused on a next run, so the
 * set never doubles. No Keycloak and no mail: the persons get the given (or placeholder) Keycloak subject, the mandate is
 * stored as accepted and the share without an invitation mail. Never in production (the command checks this).
 */
class SyntheticPatientPortalDataset
{
    public const PATIENT_A = 'synthetic-792-patient-a';

    public const PATIENT_B = 'synthetic-792-patient-b';

    public const SALE_A = 'Synthetisch dossier A (fictief)';

    public const SALE_B = 'Synthetisch dossier B (fictief)';

    public const APPOINTMENT = 'Synthetische afspraak A (fictief)';

    public const REPORT = 'Synthetisch verslag A (fictief)';

    public const SHARE_RECIPIENT = 'huisarts.synthetisch@example.com';

    /**
     * @param  array{a?: string|null, b?: string|null}  $keycloakIds  Keycloak subjects of test accounts; placeholders when empty
     * @return array{patient_a: Person, patient_b: Person, sale_a: SalesLead, sale_b: SalesLead, appointment: Order, booking: ResourceOrderItem, report: ActivityFile, mandate: PatientMandate, share: PatientShare, share_token: string|null}
     */
    public function build(array $keycloakIds = []): array
    {
        return DB::transaction(function () use ($keycloakIds) {
            $patientA = $this->patient(self::PATIENT_A, 'Anna', 'Synthetisch', 'patient-a.synthetisch@example.com', $keycloakIds['a'] ?? null);
            $patientB = $this->patient(self::PATIENT_B, 'Bram', 'Synthetisch', 'patient-b.synthetisch@example.com', $keycloakIds['b'] ?? null);

            $saleA = $this->sale($patientA, self::SALE_A, Department::findPrivateScanId(), PipelineStage::WON);
            $saleB = $this->sale($patientB, self::SALE_B, Department::findHerniaId(), PipelineStage::WON_HERNIA);

            $appointment = Order::query()->firstOrCreate(
                ['sales_lead_id' => $saleA->id, 'title' => self::APPOINTMENT],
                [
                    'pipeline_stage_id'    => PipelineStage::ORDER_INGEPLAND->id(),
                    'first_examination_at' => CarbonImmutable::now('UTC')->addDays(14)->setTime(9, 0),
                    'combine_order'        => true,
                    'is_business'          => false,
                ],
            );
            $booking = $this->booking($appointment, $patientA);

            $report = $this->report($patientA, $saleA);
            $mandate = $this->mandate($patientA, $patientB, $saleA);
            [$share, $token] = $this->share($patientA, $report);

            return [
                'patient_a'   => $patientA,
                'patient_b'   => $patientB,
                'sale_a'      => $saleA,
                'sale_b'      => $saleB,
                'appointment' => $appointment,
                'booking'     => $booking,
                'report'      => $report,
                'mandate'     => $mandate,
                'share'       => $share,
                'share_token' => $token,
            ];
        });
    }

    private function patient(string $marker, string $firstName, string $lastName, string $email, ?string $keycloakId): Person
    {
        $person = Person::query()->firstOrCreate(['external_id' => $marker], [
            'first_name'       => $firstName,
            'last_name'        => $lastName,
            'emails'           => [['value' => $email, 'label' => ContactLabel::Eigen->value, 'is_default' => true]],
            'phones'           => [],
            'is_active'        => true,
            'keycloak_user_id' => $keycloakId ?: $marker,
        ]);

        if ($keycloakId && $person->keycloak_user_id !== $keycloakId) {
            $person->update(['keycloak_user_id' => $keycloakId]);
        }

        return $person;
    }

    /**
     * The sale of the patient, from a won lead with the patient's name (as in the CRM), so the API label is
     * "{sale} ({lead})" and never "(Geen lead)". Lead events are off: no webhook and no AI summary for test data.
     */
    private function sale(Person $patient, string $name, int $departmentId, PipelineStage $leadStage): SalesLead
    {
        $lead = Lead::withoutEvents(fn () => Lead::query()->firstOrCreate(['external_id' => $patient->external_id], [
            'first_name'             => $patient->first_name,
            'last_name'              => $patient->last_name,
            'emails'                 => $patient->emails,
            'department_id'          => $departmentId,
            'lead_pipeline_id'       => $leadStage->pipeline(),
            'lead_pipeline_stage_id' => $leadStage->id(),
        ]));

        $sale = SalesLead::query()->firstOrCreate(['name' => $name], [
            'pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(),
            'department_id'     => $departmentId,
            'lead_id'           => $lead->id,
        ]);

        // A set built before the sale had a lead gets it on the next run.
        if ($sale->lead_id === null) {
            $sale->update(['lead_id' => $lead->id]);
        }
        $sale->persons()->syncWithoutDetaching([$patient->id]);

        return $sale;
    }

    /**
     * One order line (MRI scan) for the patient, booked on a fictitious clinic at the first examination time of the order,
     * so the appointment list and detail show time, type, clinic and line, as for a real planned order.
     */
    private function booking(Order $order, Person $patient): ResourceOrderItem
    {
        $address = Address::query()->firstOrCreate(
            ['street' => 'Synthetische Laan (fictief)', 'house_number' => '1', 'postal_code' => '9999 ZZ'],
            ['city' => 'Testdorp', 'country' => 'Nederland'],
        );
        $clinic = Clinic::query()->firstOrCreate(['name' => 'Synthetische kliniek (fictief)'], [
            'is_active'        => true,
            'website_url'      => 'https://kliniek.example.com',
            'emails'           => [['value' => 'kliniek.synthetisch@example.com', 'is_default' => true]],
            'phones'           => [],
            'visit_address_id' => $address->id,
        ]);
        $department = ClinicDepartment::query()->firstOrCreate(
            ['clinic_id' => $clinic->id, 'name' => 'Radiologie (fictief)'],
            ['email' => 'radiologie.synthetisch@example.com', 'order_confirmation_note' => 'Meld u bij de balie van Radiologie (fictief).'],
        );
        $resourceType = ResourceType::query()->firstOrCreate(['name' => ResourceTypeEnum::MRI_SCANNER->label()]);
        $resource = Resource::query()->firstOrCreate(
            ['clinic_department_id' => $department->id, 'name' => 'Synthetische MRI (fictief)'],
            ['resource_type_id' => $resourceType->id, 'is_active' => true],
        );
        $product = Product::query()->firstOrCreate(['external_id' => 'synthetic-792-mri'], [
            'name'             => 'MRI-scan (fictief)',
            'currency'         => 'EUR',
            'price'            => 0,
            'active'           => true,
            'resource_type_id' => $resourceType->id,
            'product_type_id'  => ProductType::query()->firstOrCreate(['name' => ProductTypeEnum::MRI_SCAN->label()])->id,
        ]);

        $item = OrderItem::query()->firstOrCreate(
            ['order_id' => $order->id, 'person_id' => $patient->id, 'product_id' => $product->id],
            ['quantity' => 1, 'total_price' => 0, 'currency' => 'EUR'],
        );
        $from = CarbonImmutable::parse($order->first_examination_at);

        return ResourceOrderItem::query()->firstOrCreate(
            ['orderitem_id' => $item->id],
            ['resource_id' => $resource->id, 'from' => $from, 'to' => $from->addHour()],
        );
    }

    private function report(Person $patient, SalesLead $sale): ActivityFile
    {
        $activity = Activity::query()->firstOrCreate(
            ['sales_lead_id' => $sale->id, 'type' => 'file', 'title' => self::REPORT],
            ['is_done' => 1, 'document_type_id' => DocumentType::idForKey(DocumentType::KEY_REPORT)],
        );
        $activity->portalPersons()->syncWithoutDetaching([$patient->id]);

        $file = ActivityFile::query()->firstOrCreate(
            ['activity_id' => $activity->id],
            ['name' => 'verslag-synthetisch.pdf', 'path' => "activities/{$activity->id}/verslag-synthetisch.pdf"],
        );

        if (! Storage::disk('local')->exists($file->path)) {
            Storage::disk('local')->put($file->path, "%PDF-1.4\n% Fictief verslag voor de API-acceptatie, geen patiëntgegevens.\n");
        }

        return $file;
    }

    private function mandate(Person $holder, Person $delegate, SalesLead $sale): PatientMandate
    {
        return PatientMandate::query()
            ->where('person_id', $holder->id)
            ->where('sales_lead_id', $sale->id)
            ->where('recipient_person_id', $delegate->id)
            ->whereNull('revoked_at')
            ->whereNull('cancelled_at')
            ->first()
            ?? PatientMandate::query()->create([
                'person_id'             => $holder->id,
                'sales_lead_id'         => $sale->id,
                'recipient_person_id'   => $delegate->id,
                'recipient_name'        => $delegate->name,
                'recipient_email'       => 'patient-b.synthetisch@example.com',
                'purpose'               => 'Meekijken met dossier A (fictief)',
                'permissions'           => ['dossier', 'documents'],
                'can_act'               => false,
                // Accepted at once: no invitation link and no mail.
                'token_hash'            => hash('sha256', Str::random(64)),
                'invitation_expires_at' => CarbonImmutable::now('UTC'),
                'accepted_at'           => CarbonImmutable::now('UTC'),
                'valid_until'           => null,
            ]);
    }

    /**
     * The active share of the report, or a new one. The link token is only known when the share is new.
     *
     * @return array{0: PatientShare, 1: string|null}
     */
    private function share(Person $holder, ActivityFile $report): array
    {
        $existing = PatientShare::query()->active()
            ->where('person_id', $holder->id)
            ->where('recipient_email', self::SHARE_RECIPIENT)
            ->first();

        if ($existing !== null) {
            return [$existing, null];
        }

        $token = Str::random(64);
        $share = PatientShare::query()->create([
            'person_id'       => $holder->id,
            'recipient_name'  => 'Synthetische Huisarts (fictief)',
            'recipient_email' => self::SHARE_RECIPIENT,
            'purpose'         => 'Verslag bespreken (fictief)',
            'actions'         => ['view', 'download'],
            'token_hash'      => hash('sha256', $token),
            'valid_until'     => app(PatientShareService::class)->validUntil(null),
            'confirmed_at'    => CarbonImmutable::now('UTC'),
        ]);
        $share->documents()->create([
            'activity_file_id' => $report->id,
            'activity_id'      => $report->activity_id,
            'sales_lead_id'    => $report->activity->sales_lead_id,
        ]);

        return [$share, $token];
    }
}
