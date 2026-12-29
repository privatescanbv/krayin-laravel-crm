<?php

use App\Enums\OrderItemStatus;
use App\Enums\PatientSaleStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentType;
use App\Enums\PipelineDefaultKeys;
use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderPayment;
use App\Models\ProductType;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\Product\Models\Product;

/*
 * Tickets PatientPortaal 01 (patient status of a sale), 02 (sales list + detail), 17 (payment status) and 18 (features).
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

/**
 * An order of $sale with one line of $price; lost puts it in the stage Verloren.
 */
function payableOrder(SalesLead $sale, float $price, bool $lost = false): Order
{
    $stage = $lost ? PipelineStage::ORDER_VERLOREN : PipelineStage::ORDER_WACHTEN_UITVOERING;
    $order = Order::factory()->create(['sales_lead_id' => $sale->id, 'pipeline_stage_id' => $stage->id(), 'total_price' => $price]);
    OrderItem::factory()->create(['order_id' => $order->id, 'name' => 'Bodyscan', 'total_price' => $price]);

    return $order;
}

function orderPayment(Order $order, float $amount, PaymentType $type = PaymentType::ADVANCE, bool $paidOut = true): OrderPayment
{
    return OrderPayment::create([
        'order_id' => $order->id,
        'amount'   => $amount,
        'type'     => $type,
        'method'   => PaymentMethod::BANK,
        'paid_at'  => $paidOut ? now() : null,
        'currency' => 'EUR',
    ]);
}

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
    orderPayment(payableOrder($foreign, 1295.00), 300.00);

    $this->getJson("/api/patient/kc-sales/sales/{$foreign->id}", $this->headers)
        ->assertNotFound()
        ->assertJsonMissingPath('data')
        ->assertDontSee('outstanding_amount')
        ->assertDontSee('99500');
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

it('has no payment status for a sale without an order', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status', null)
        ->assertJsonPath('data.outstanding_amount', null);
});

it('derives the payment status and outstanding amount from the payments of the order', function (array $advances, string $id, string $label, int $outstanding) {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $order = payableOrder($sale, 1295.00);
    foreach ($advances as $amount) {
        orderPayment($order, $amount);
    }

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status', ['id' => $id, 'label' => $label])
        ->assertJsonPath('data.outstanding_amount', ['amount' => $outstanding, 'currency' => 'EUR']);
})->with([
    'open'                => [[], 'open', 'Openstaand', 129500],
    'partially paid'      => [[300.00], 'partially_paid', 'Gedeeltelijk betaald', 99500],
    'smallest payment'    => [[0.01], 'partially_paid', 'Gedeeltelijk betaald', 129499],
    'paid'                => [[1295.00], 'paid', 'Betaald', 0],
    'paid in two parts'   => [[300.00, 995.00], 'paid', 'Betaald', 0],
    'overpaid, never < 0' => [[1400.00], 'paid', 'Betaald', 0],
]);

it('shows a lost order refunded only once the refund is paid out', function (bool $refundPaidOut, string $id, string $label) {
    $sale = patientSale($this->person, PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND);
    $order = payableOrder($sale, 1295.00, lost: true);
    orderPayment($order, 300.00);
    orderPayment($order, 300.00, PaymentType::REFUND, paidOut: $refundPaidOut);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status', ['id' => $id, 'label' => $label])
        ->assertJsonPath('data.outstanding_amount', ['amount' => 0, 'currency' => 'EUR']);
})->with([
    'refund paid out'     => [true, 'refunded', 'Terugbetaald'],
    'refund not paid out' => [false, 'paid', 'Betaald'],
]);

it('determines the outstanding amount per order and sums it over the orders of the sale', function (float $paidOnA, int $outstanding) {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    orderPayment(payableOrder($sale, 500.00), $paidOnA);
    payableOrder($sale, 795.00);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status.id', 'partially_paid')
        ->assertJsonPath('data.outstanding_amount.amount', $outstanding);
})->with([
    'A paid'              => [500.00, 79500],
    'A overpaid, B stays' => [900.00, 79500],
]);

it('has no payment status when there is nothing to pay', function (bool $lost) {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    payableOrder($sale, $lost ? 1295.00 : 0.00, $lost);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status', null)
        ->assertJsonPath('data.outstanding_amount', null);
})->with(['order of 0.00' => [false], 'lost order without payment' => [true]]);

it('ignores payments on an order of another sale of the same patient', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    payableOrder($sale, 1295.00);
    orderPayment(payableOrder(patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING), 1295.00), 1295.00);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status.id', 'open')
        ->assertJsonPath('data.outstanding_amount.amount', 129500);
});

it('shows the same payment status to a co-person on the sale', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $sale->persons()->attach(Person::factory()->create(['keycloak_user_id' => 'kc-sales-partner'])->id);
    orderPayment(payableOrder($sale, 1295.00), 300.00);

    $this->getJson("/api/patient/kc-sales-partner/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status.id', 'partially_paid')
        ->assertJsonPath('data.outstanding_amount.amount', 99500);
});

it('refuses the token of another patient on the sale detail', function (string $route, int $status) {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    orderPayment(payableOrder($sale, 1295.00), 300.00);
    Person::factory()->create(['keycloak_user_id' => 'kc-sales-other']);

    $this->getJson(patientUrl($route, 'kc-sales', "sales/{$sale->id}"), asKeycloakPatient('kc-sales-other'))
        ->assertStatus($status)
        ->assertDontSee('payment_status')
        ->assertDontSee('99500');
})->with([
    'patient/{id} of another patient'  => ['id', 403],
    'patient/me: not an own sale'      => ['me', 404],
]);

it('shows the own sale detail with the bearer of the patient', function (string $route) {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    orderPayment(payableOrder($sale, 1295.00), 300.00);

    $this->getJson(patientUrl($route, 'kc-sales', "sales/{$sale->id}"), asKeycloakPatient('kc-sales'))
        ->assertOk()
        ->assertJsonPath('data.outstanding_amount.amount', 99500);
})->with('patient routes');

it('sends nothing about payments but the payment status and outstanding amount', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $order = payableOrder($sale, 1295.00);
    orderPayment($order, 300.00);
    orderPayment($order, 100.00, PaymentType::REFUND, paidOut: false);

    $response = $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)->assertOk();

    expect(array_keys($response->json('data')))->toBe([
        'id', 'label', 'description', 'department', 'type', 'status', 'is_closed', 'started_at', 'closed_at',
        'clinic', 'next_appointment', 'counts', 'payment_status', 'outstanding_amount', 'features',
    ])
        ->and(array_keys($response->json('data.payment_status')))->toBe(['id', 'label'])
        ->and(array_keys($response->json('data.outstanding_amount')))->toBe(['amount', 'currency']);
    $response->assertJsonStructure(['data' => ['payment_status' => ['id', 'label'], 'outstanding_amount' => ['amount', 'currency']]])
        ->assertDontSee('total_price')
        ->assertDontSee('purchase')
        ->assertDontSee('method')
        ->assertDontSee('1295')
        ->assertDontSee('"300');
});

it('logs neither the amount nor the payment status', function () {
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged) {
        $logged[] = $event;
    });
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    orderPayment(payableOrder($sale, 1295.00), 300.00);

    $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data.payment_status.id', 'partially_paid');

    expect($logged)->not->toBeEmpty();
    foreach ($logged as $event) {
        expect($event->message)->not->toContain('99500')->not->toContain('partially_paid');
        expect((string) ($event->context['response_body'] ?? ''))->not->toContain('99500')
            ->not->toContain('partially_paid')->not->toContain('Gedeeltelijk betaald');
    }
});

it('loads the payments in a fixed number of queries, whatever the number of orders', function () {
    $queriesFor = function (SalesLead $sale): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/patient/kc-sales/sales/{$sale->id}", $this->headers)->assertOk();

        return count(DB::getQueryLog());
    };
    $saleWithOrders = function (int $count): SalesLead {
        $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
        foreach (range(1, $count) as $i) {
            orderPayment(payableOrder($sale, 1295.00), 100.00);
        }

        return $sale;
    };

    $one = $saleWithOrders(1);
    $three = $saleWithOrders(3);
    $queriesForOne = $queriesFor($one);

    expect($queriesFor($three))->toBe($queriesForOne);
});

/*
 * Ticket 18: type and features per sale type.
 */

/**
 * An order line of a product with product type $typeName (created when missing).
 */
function typedOrderItem(Order $order, string $typeName, array $attributes = []): OrderItem
{
    $type = ProductType::firstOrCreate(['name' => $typeName]);
    $product = Product::factory()->create(['product_type_id' => $type->id]);

    return OrderItem::factory()->create($attributes + ['order_id' => $order->id, 'product_id' => $product->id, 'name' => $typeName]);
}

function saleDetail(SalesLead $sale): TestResponse
{
    return test()->getJson("/api/patient/kc-sales/sales/{$sale->id}", test()->headers)->assertOk();
}

it('configures the default features per department and no lists per product type', function () {
    expect(config('patient_portal.features.privatescan.default'))->toBe(['forms', 'payments', 'results'])
        ->and(config('patient_portal.features.herniapoli.default'))->toBe(['forms', 'payments', 'results', 'insurance', 'aftercare'])
        ->and(config('patient_portal.features.privatescan.types'))->toBe([])
        ->and(config('patient_portal.features.herniapoli.types'))->toBe([]);
});

it('gives a Privatescan sale with a Total Bodyscan its type and the Privatescan features', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $item = typedOrderItem(saleOrder($sale), 'Total Bodyscan');

    saleDetail($sale)
        ->assertJsonPath('data.type', ['id' => (string) $item->product->product_type_id, 'label' => 'Total Bodyscan'])
        ->assertJsonPath('data.features', ['forms', 'payments', 'results']);
});

it('gives a Herniapoli sale with an operation the Herniapoli features', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING, ['department_id' => Department::findHerniaId()]);
    typedOrderItem(saleOrder($sale), 'Operaties');

    saleDetail($sale)
        ->assertJsonPath('data.type.label', 'Operaties')
        ->assertJsonPath('data.features', ['forms', 'payments', 'results', 'insurance', 'aftercare']);
});

it('uses the features configured for the product type, and the default for other types', function () {
    config(['patient_portal.features.privatescan.types.mriscan' => ['results']]);
    $mri = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    typedOrderItem(saleOrder($mri), 'MRI scan');
    $ct = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    typedOrderItem(saleOrder($ct), 'CT scan');

    saleDetail($mri)->assertJsonPath('data.type.label', 'MRI scan')->assertJsonPath('data.features', ['results']);
    saleDetail($ct)->assertJsonPath('data.type.label', 'CT scan')->assertJsonPath('data.features', ['forms', 'payments', 'results']);
});

it('has no type but the department defaults without an order or without a product type', function (bool $withOrder) {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING, ['department_id' => Department::findHerniaId()]);
    if ($withOrder) {
        saleOrder($sale, [], ['Consult zonder product']);
    }

    saleDetail($sale)
        ->assertJsonPath('data.type', null)
        ->assertJsonPath('data.features', ['forms', 'payments', 'results', 'insurance', 'aftercare']);
})->with(['without order' => false, 'order line without product type' => true]);

it('has no features for a sale without a department on the sale or its lead', function () {
    $lead = Lead::factory()->create(['department_id' => null]);
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING, ['department_id' => null, 'lead_id' => $lead->id]);
    typedOrderItem(saleOrder($sale), 'Total Bodyscan');

    saleDetail($sale)
        ->assertJsonPath('data.department', null)
        ->assertJsonPath('data.type.label', 'Total Bodyscan')
        ->assertJsonPath('data.features', []);
});

it('takes the department of the lead when the sale has none', function () {
    $lead = Lead::factory()->create(['department_id' => Department::findHerniaId()]);
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING, ['department_id' => null, 'lead_id' => $lead->id]);

    saleDetail($sale)->assertJsonPath('data.features', ['forms', 'payments', 'results', 'insurance', 'aftercare']);
});

it('shows a product type outside the known types with the department defaults', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $item = typedOrderItem(saleOrder($sale), 'Echografie');

    saleDetail($sale)
        ->assertJsonPath('data.type', ['id' => (string) $item->product->product_type_id, 'label' => 'Echografie'])
        ->assertJsonPath('data.features', ['forms', 'payments', 'results']);
});

it('sends only the known features, in config order', function () {
    config(['patient_portal.features.privatescan.default' => ['results', 'foo', 'forms', 'results']]);
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);

    saleDetail($sale)->assertJsonPath('data.features', ['results', 'forms']);
});

it('takes the type of the first order with an active typed line, by sort order within the order', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $first = saleOrder($sale, [], ['Consult zonder product']);
    typedOrderItem($first, 'CT scan', ['status' => OrderItemStatus::LOST, 'sort_order' => 0]);
    typedOrderItem($first, 'Total Bodyscan', ['sort_order' => 2]);
    typedOrderItem($first, 'MRI scan', ['sort_order' => 1]);
    typedOrderItem(saleOrder($sale), 'Laboratorium');

    saleDetail($sale)->assertJsonPath('data.type.label', 'MRI scan');
});

it('skips a lost CT scan line for the active Total Bodyscan line', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    $order = saleOrder($sale);
    typedOrderItem($order, 'CT scan', ['status' => OrderItemStatus::LOST]);
    typedOrderItem($order, 'Total Bodyscan');

    saleDetail($sale)->assertJsonPath('data.type.label', 'Total Bodyscan');
});

it('takes the type from a later order when the first order has no typed line', function () {
    $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    saleOrder($sale, [], ['Consult zonder product']);
    typedOrderItem(saleOrder($sale), 'CT scan');

    saleDetail($sale)->assertJsonPath('data.type.label', 'CT scan');
});

it('keeps the sales list to id, label and description', function () {
    typedOrderItem(saleOrder(patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING)), 'Total Bodyscan');

    $response = $this->getJson('/api/patient/kc-sales/sales', $this->headers)->assertOk();

    expect(array_keys($response->json('data.0')))->toBe(['id', 'label', 'description']);
});

it('determines the type in a fixed number of queries, whatever the number of order lines', function () {
    $queriesFor = function (SalesLead $sale): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        saleDetail($sale);

        return count(DB::getQueryLog());
    };
    $saleWithLines = function (int $count): SalesLead {
        $sale = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
        $order = saleOrder($sale);
        foreach (['Total Bodyscan', 'MRI scan', 'CT scan', 'Petscan'] as $i => $type) {
            if ($i < $count) {
                typedOrderItem($order, $type);
            }
        }

        return $sale;
    };

    $one = $saleWithLines(1);
    $four = $saleWithLines(4);

    expect($queriesFor($four))->toBe($queriesFor($one));
});

it('shows neither type nor features of a sale of another patient', function (string $route, int $status) {
    $foreign = patientSale(Person::factory()->create(), PipelineStage::SALES_IN_BEHANDELING);
    typedOrderItem(saleOrder($foreign), 'Total Bodyscan');
    Person::factory()->create(['keycloak_user_id' => 'kc-sales-other']);

    $this->getJson("/api/patient/kc-sales/sales/{$foreign->id}", $this->headers)
        ->assertNotFound()
        ->assertJsonMissingPath('data')
        ->assertDontSee('Total Bodyscan');
    $own = patientSale($this->person, PipelineStage::SALES_IN_BEHANDELING);
    typedOrderItem(saleOrder($own), 'Total Bodyscan');
    $this->getJson(patientUrl($route, 'kc-sales', "sales/{$own->id}"), asKeycloakPatient('kc-sales-other'))
        ->assertStatus($status)
        ->assertDontSee('Total Bodyscan')
        ->assertJsonMissingPath('data');
})->with([
    'patient/{id} of another patient'  => ['id', 403],
    'patient/me: not an own sale'      => ['me', 404],
]);
