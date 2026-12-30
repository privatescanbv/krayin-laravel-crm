<?php

namespace App\Services\PatientPortal;

use App\Enums\ContactLabel;
use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\DocumentType;
use App\Models\Order;
use App\Models\PatientMandate;
use App\Models\PatientShare;
use App\Models\SalesLead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\Activity\Models\Activity;
use Webkul\Activity\Models\File as ActivityFile;
use Webkul\Contact\Models\Person;

/**
 * Fictitious data for the API acceptance of the patient portal (ticket #792), for the supplier's test environment and the
 * release tests: patient A with a Privatescan sale (appointment and a published report), patient B with a Herniapoli
 * sale, a mandate of A for B on the sale of A (dossier and documents), and a share of the report of A.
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
     * @return array{patient_a: Person, patient_b: Person, sale_a: SalesLead, sale_b: SalesLead, appointment: Order, report: ActivityFile, mandate: PatientMandate, share: PatientShare, share_token: string|null}
     */
    public function build(array $keycloakIds = []): array
    {
        return DB::transaction(function () use ($keycloakIds) {
            $patientA = $this->patient(self::PATIENT_A, 'Anna', 'Synthetisch', 'patient-a.synthetisch@example.com', $keycloakIds['a'] ?? null);
            $patientB = $this->patient(self::PATIENT_B, 'Bram', 'Synthetisch', 'patient-b.synthetisch@example.com', $keycloakIds['b'] ?? null);

            $saleA = $this->sale($patientA, self::SALE_A, Department::findPrivateScanId());
            $saleB = $this->sale($patientB, self::SALE_B, Department::findHerniaId());

            $appointment = Order::query()->firstOrCreate(
                ['sales_lead_id' => $saleA->id, 'title' => self::APPOINTMENT],
                [
                    'pipeline_stage_id'    => PipelineStage::ORDER_INGEPLAND->id(),
                    'first_examination_at' => CarbonImmutable::now('UTC')->addDays(14)->setTime(9, 0),
                    'combine_order'        => true,
                    'is_business'          => false,
                ],
            );

            $report = $this->report($patientA, $saleA);
            $mandate = $this->mandate($patientA, $patientB, $saleA);
            [$share, $token] = $this->share($patientA, $report);

            return [
                'patient_a'   => $patientA,
                'patient_b'   => $patientB,
                'sale_a'      => $saleA,
                'sale_b'      => $saleB,
                'appointment' => $appointment,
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

    private function sale(Person $patient, string $name, int $departmentId): SalesLead
    {
        $sale = SalesLead::query()->firstOrCreate(['name' => $name], [
            'pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(),
            'department_id'     => $departmentId,
        ]);
        $sale->persons()->syncWithoutDetaching([$patient->id]);

        return $sale;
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
