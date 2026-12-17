<?php

use App\Enums\PatientSaleStatus;
use App\Enums\PipelineDefaultKeys;
use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Webkul\Contact\Models\Person;

/*
 * Tickets PatientPortaal 01 (patient status of a sale) and 02 (sales list + detail).
 */

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key']]);
    $this->headers = ['X-API-KEY' => 'test-api-key'];
    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-sales']);
});

function patientSale(Person $person, PipelineStage $stage, array $attributes = []): SalesLead
{
    $sale = SalesLead::factory()->create($attributes + [
        'name'              => 'Jan de Vries',
        'pipeline_stage_id' => $stage->id(),
        'department_id'     => Department::findPrivateScanId(),
    ]);
    $sale->persons()->attach($person->id);

    return $sale;
}

function saleOrder(SalesLead $sale, array $attributes = [], array $itemNames = []): Order
{
    $order = Order::factory()->create($attributes + ['sales_lead_id' => $sale->id]);

    foreach ($itemNames as $name) {
        OrderItem::factory()->create(['order_id' => $order->id, 'name' => $name]);
    }

    return $order;
}

it('maps every sales stage of both pipelines to a patient status', function () {
    $salesStages = array_filter(PipelineStage::cases(), fn (PipelineStage $stage) => in_array($stage->pipeline(), [
        PipelineDefaultKeys::PIPELINE_PRIVATESCAN_SALES_ID->value,
        PipelineDefaultKeys::PIPELINE_HERNIA_SALES_ID->value,
    ], true));
    $mapped = collect(PatientSaleStatus::cases())->flatMap(fn (PatientSaleStatus $status) => $status->stages());

    foreach ($salesStages as $stage) {
        expect($mapped->contains($stage))->toBeTrue("{$stage->value} has no patient status");
    }
});

/*
 * Snapshot of the sales pipelines. Fails when a sales stage is added, removed, renamed or moved:
 * then check the grouping in App\Enums\PatientSaleStatus::stages() and update this list.
 */
it('has a patient status for exactly the current sales stages', function () {
    $pipelines = [
        PipelineDefaultKeys::PIPELINE_PRIVATESCAN_SALES_ID->value => 'Privatescan',
        PipelineDefaultKeys::PIPELINE_HERNIA_SALES_ID->value      => 'Herniapoli',
    ];

    $actual = collect(PipelineStage::cases())
        ->filter(fn (PipelineStage $stage) => isset($pipelines[$stage->pipeline()]))
        ->mapWithKeys(fn (PipelineStage $stage) => [
            "{$pipelines[$stage->pipeline()]} | {$stage->label()}" => PatientSaleStatus::forSale($stage->id(), false)->value,
        ])
        ->sortKeys()
        ->all();

    expect($actual)->toBe(collect([
        'Privatescan | In behandeling'                   => 'in_review',
        'Privatescan | Met succes afgerond'              => 'completed',
        'Privatescan | Niet succesvol afgerond'          => 'closed',
        'Herniapoli | Onderzoek via Privatescan'         => 'in_review',
        'Herniapoli | Casus bij arts ter beoordeling'    => 'in_review',
        'Herniapoli | Beoordeling gereed'                => 'decision',
        'Herniapoli | Patient bedenktijd'                => 'decision',
        'Herniapoli | Gepland voor aanvullend onderzoek' => 'decision',
        'Herniapoli | Wachten op zorgverzekeraar'        => 'decision',
        'Herniapoli | Behandeling bevestigen'            => 'decision',
        'Herniapoli | Behandeling gepland'               => 'scheduled',
        'Herniapoli | 1e Nazorg'                         => 'aftercare',
        'Herniapoli | 2e Nazorg'                         => 'aftercare',
        'Herniapoli | Gepland voor fysieke nacontrole'   => 'aftercare',
        'Herniapoli | Met succes afgerond'               => 'completed',
        'Herniapoli | Niet succesvol afgerond'           => 'closed',
    ])->sortKeys()->all(), 'Sales pipeline changed: check App\Enums\PatientSaleStatus::stages() and update this snapshot.');
});

it('falls back to received, and makes a sale in review with a future appointment scheduled', function () {
    expect(PatientSaleStatus::forSale(null, false))->toBe(PatientSaleStatus::Received)
        ->and(PatientSaleStatus::forSale(PipelineStage::SALES_IN_BEHANDELING->id(), false))->toBe(PatientSaleStatus::InReview)
        ->and(PatientSaleStatus::forSale(PipelineStage::SALES_IN_BEHANDELING->id(), true))->toBe(PatientSaleStatus::Scheduled)
        ->and(PatientSaleStatus::forSale(PipelineStage::SALES_MET_SUCCES_AFGEROND->id(), true))->toBe(PatientSaleStatus::Completed);
});

it('groups the Hernia stages by the label the CRM shows', function (PipelineStage $stage, PatientSaleStatus $expected) {
    expect(PatientSaleStatus::forSale($stage->id(), false))->toBe($expected);
})->with([
    'Onderzoek via Privatescan'      => [PipelineStage::SALES_ORDER_PREVENTIE_HERNIA, PatientSaleStatus::InReview],
    'Casus bij arts ter beoordeling' => [PipelineStage::SALES_DOCTOR_ASSESSMENT_HERNIA, PatientSaleStatus::InReview],
    'Patient bedenktijd'             => [PipelineStage::SALES_PATIENT_REFLECTION_TIME_HERNIA, PatientSaleStatus::Decision],
    'Behandeling gepland'            => [PipelineStage::SALES_TREATMENT_PLANNED_HERNIA, PatientSaleStatus::Scheduled],
    '1e Nazorg'                      => [PipelineStage::SALES_AFTERCARE1_HERNIA, PatientSaleStatus::Aftercare],
]);

it('labels in_review per department', function () {
    expect(PatientSaleStatus::InReview->label(Department::find(Department::findPrivateScanId())))->toBe('In behandeling bij Privatescan')
        ->and(PatientSaleStatus::InReview->label(Department::find(Department::findHerniaId())))->toBe('In behandeling bij Herniapoli');
});

it('lists only the sales of this patient, newest first, titled by the products and never by the patient name', function () {
    $older = patientSale($this->person, PipelineStage::SALES_MET_SUCCES_AFGEROND, ['created_at' => now()->subYear()]);
    $newer = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    saleOrder($newer, [], ['Total Bodyscan Royal+']);
    patientSale(Person::factory()->create(), PipelineStage::SALES_IN_BEHANDELING);

    $this->getJson('/api/patient/kc-sales/sales', $this->headers)
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0', ['id' => (string) $newer->id, 'label' => 'Total Bodyscan Royal+', 'description' => 'In behandeling bij Privatescan'])
        ->assertJsonPath('data.1', ['id' => (string) $older->id, 'label' => 'Privatescan', 'description' => 'Afgerond']);
});

it('filters sales on active and closed', function (string $status, string $expected) {
    $sales = [
        'active' => patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING),
        'closed' => patientSale($this->person, PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND),
    ];

    $this->getJson("/api/patient/kc-sales/sales?status={$status}", $this->headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', (string) $sales[$expected]->id);
})->with([['active', 'active'], ['closed', 'closed']]);

it('rejects an unknown status filter', function () {
    $this->getJson('/api/patient/kc-sales/sales?status=open', $this->headers)->assertUnprocessable();
});

it('shows a sale with its next appointment, counts and status scheduled', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $next = saleOrder($sale, ['pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => now()->addDays(2)], ['MRI knie']);
    saleOrder($sale, ['pipeline_stage_id' => PipelineStage::ORDER_WACHTEN_UITVOERING->id(), 'first_examination_at' => now()->addDays(9)]);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.label', 'MRI knie')
        ->assertJsonPath('data.department', ['id' => 'privatescan', 'label' => 'Privatescan'])
        ->assertJsonPath('data.status', ['id' => 'scheduled', 'label' => 'Ingepland'])
        ->assertJsonPath('data.is_closed', false)
        ->assertJsonPath('data.closed_at', null)
        ->assertJsonPath('data.next_appointment.id', 'order-'.$next->id)
        ->assertJsonPath('data.counts', ['documents' => 0, 'appointments' => 2])
        ->assertJsonStructure(['data' => [
            'id', 'label', 'description', 'department', 'type', 'status', 'is_closed', 'started_at', 'closed_at',
            'clinic', 'next_appointment' => ['id', 'label', 'start_at'], 'counts', 'payment_status', 'outstanding_amount', 'features',
        ]]);
});

it('shows a closed sale without appointment', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_COMPLETE_HERNIA, ['department_id' => Department::findHerniaId()]);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.department.id', 'herniapoli')
        ->assertJsonPath('data.status.id', 'completed')
        ->assertJsonPath('data.is_closed', true)
        ->assertJsonPath('data.next_appointment', null)
        ->assertJsonPath('data.clinic', null);
});

it('404s on a sale of another patient, an unknown sale and an unknown patient', function () {
    $foreign = patientSale(Person::factory()->create(), PipelineStage::SALES_IN_BEHANDELING);

    $this->getJson("/api/patient/kc-sales/sales/{$foreign->id}", $this->headers)->assertNotFound();
    $this->getJson('/api/patient/kc-sales/sales/abc', $this->headers)->assertNotFound();
    $this->getJson('/api/patient/kc-unknown/sales', $this->headers)->assertNotFound();
});

it('keeps the number of queries constant when the patient has more sales', function () {
    $queriesFor = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/patient/kc-sales/sales', $this->headers)->assertOk();

        return count(DB::getQueryLog());
    };

    saleOrder(patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING), [], ['Bodyscan']);
    $one = $queriesFor();

    foreach (range(1, 3) as $i) {
        saleOrder(patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING), [], ['Bodyscan']);
    }

    expect($queriesFor())->toBe($one);
});

it('shows the active sales on the dashboard', function () {
    $active = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    patientSale($this->person, PipelineStage::SALES_MET_SUCCES_AFGEROND);

    $this->getJson('/api/patient/kc-sales/dashboard', $this->headers)
        ->assertOk()
        ->assertJsonPath('data.sales', [[
            'id'     => (string) $active->id,
            'label'  => 'Privatescan',
            'status' => ['id' => 'in_review', 'label' => 'In behandeling bij Privatescan'],
        ]]);
});
