s
<?php

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\Anamnesis\AnamnesisGvlFormResolver;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    $this->resolver = app(AnamnesisGvlFormResolver::class);
});

// ---------------------------------------------------------------------------
// resolveForPerson
// ---------------------------------------------------------------------------

test('resolveForPerson returns order-level anamnesis when all three levels exist', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);
    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);

    $all = collect([$leadAnamnesis, $salesAnamnesis, $orderAnamnesis]);

    expect($this->resolver->resolveForPerson($all, $order->id, $person->id)?->id)
        ->toBe($orderAnamnesis->id);
});

test('resolveForPerson falls back to sales-level when no order-level anamnesis exists', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);

    $all = collect([$leadAnamnesis, $salesAnamnesis]);

    expect($this->resolver->resolveForPerson($all, $order->id, $person->id)?->id)
        ->toBe($salesAnamnesis->id);
});

test('resolveForPerson falls back to lead-level when only lead-level exists', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);

    $all = collect([$leadAnamnesis]);

    expect($this->resolver->resolveForPerson($all, $order->id, $person->id)?->id)
        ->toBe($leadAnamnesis->id);
});

test('resolveForPerson returns null when no anamnesis exists for this person', function () {
    $person = Person::factory()->create();
    $otherPerson = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $otherPerson->id]);

    $all = collect([$anamnesis]);

    expect($this->resolver->resolveForPerson($all, $order->id, $person->id))->toBeNull();
});

// ---------------------------------------------------------------------------
// activeFormsForOrder: requirement "actief formulier"
// ---------------------------------------------------------------------------

function activeFormsOrder(): array
{
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    return [$order, $person, $lead, $salesLead];
}

function activeFormsFor(Order $order, Person $person): array
{
    $resolver = app(AnamnesisGvlFormResolver::class);

    return $resolver->activeFormsForOrder($resolver->loadForOrder($order), $order, $person->id)->pluck('gvl_form_id')->all();
}

test('one form per type is active: the most recently completed one, even when an older open one exists', function () {
    [$order, $person, $lead] = activeFormsOrder();
    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);

    // Historische dubbelen van voor de unieke sleutel; het hoogste id is niet het nieuwste.
    foreach ([
        ['10', FormStatus::Completed, '2026-11-05 17:34:56', FormType::PrivateScan, 0],
        ['11', FormStatus::Completed, '2026-06-09 13:09:37', FormType::PrivateScan, 1],
        ['12', FormStatus::New, null, FormType::PrivateScan, 2],
        ['13', FormStatus::Completed, '2026-07-01 10:00:00', FormType::HerniaNarcoseForm, 0],
        ['14', FormStatus::Completed, '2026-12-01 10:00:00', FormType::HerniaBackPainForm, 0],
    ] as [$formId, $status, $completedAt, $type, $seq]) {
        AnamnesisGvlForm::forceCreate(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => $formId, 'gvl_form_status' => $status, 'completed_at' => $completedAt, 'gvl_form_type' => $type, 'duplicate_seq' => $seq]);
    }

    expect(activeFormsFor($order, $person))->toBe(['10', '13']);
});

test('a withdrawn form is never active; the next completed form takes its place', function () {
    [$order, $person, $lead] = activeFormsOrder();
    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);

    foreach ([
        ['15', '2026-11-05 10:00:00', '2026-12-01 10:00:00', 0],
        ['16', '2026-06-09 10:00:00', null, 1],
    ] as [$formId, $completedAt, $withdrawnAt, $seq]) {
        AnamnesisGvlForm::forceCreate(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => $formId, 'gvl_form_status' => FormStatus::Completed, 'completed_at' => $completedAt, 'withdrawn_at' => $withdrawnAt, 'gvl_form_type' => FormType::PrivateScan, 'duplicate_seq' => $seq]);
    }

    $resolver = app(AnamnesisGvlFormResolver::class);

    expect(activeFormsFor($order, $person))->toBe(['16'])
        ->and($resolver->completedFormsForOrder($resolver->loadForOrder($order), $order, $person->id)->pluck('gvl_form_id')->all())->toBe(['16']);
});

test('without an own anamnesis the most recent form of sales and lead is active', function () {
    [$order, $person, $lead, $salesLead] = activeFormsOrder();
    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);
    AnamnesisGvlForm::create(['anamnesis_id' => $leadAnamnesis->id, 'gvl_form_id' => '20', 'gvl_form_status' => FormStatus::Completed]);

    expect(activeFormsFor($order, $person))->toBe(['20']);
});

test('an own order anamnesis excludes inherited forms', function () {
    [$order, $person, $lead] = activeFormsOrder();
    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);
    AnamnesisGvlForm::create(['anamnesis_id' => $leadAnamnesis->id, 'gvl_form_id' => '30', 'gvl_form_status' => FormStatus::Completed]);

    expect(activeFormsFor($order, $person))->toBe([]);
});

// ---------------------------------------------------------------------------
// loadForOrder
// ---------------------------------------------------------------------------

test('loadForOrder fetches anamnesis records from all three levels in one pass', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);
    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);

    // Unrelated anamnesis for a different lead — should not be returned
    Anamnesis::factory()->create(['lead_id' => Lead::factory()->create()->id, 'person_id' => $person->id]);

    $records = $this->resolver->loadForOrder($order);

    $ids = $records->pluck('id')->sort()->values();
    expect($ids)->toContain($leadAnamnesis->id)
        ->toContain($salesAnamnesis->id)
        ->toContain($orderAnamnesis->id)
        ->toHaveCount(3);
});

test('loadForOrder eager-loads gvlForms relation', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    AnamnesisGvlForm::create(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '50', 'gvl_form_status' => FormStatus::Completed]);

    $records = $this->resolver->loadForOrder($order);

    expect($records->first()->relationLoaded('gvlForms'))->toBeTrue();
    expect($records->first()->gvlForms)->toHaveCount(1);
});

test('a newer form of another order is not used for this order', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    [$order, $otherOrder] = Order::factory()->count(2)->create(['sales_lead_id' => $salesLead->id]);

    foreach ([[$order, '1', '2026-06-09'], [$otherOrder, '2', '2026-11-05']] as [$formOrder, $formId, $completedAt]) {
        $anamnesis = Anamnesis::factory()->create(['order_id' => $formOrder->id, 'lead_id' => null, 'person_id' => $person->id]);
        AnamnesisGvlForm::create(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => $formId, 'gvl_form_status' => FormStatus::Completed, 'completed_at' => $completedAt]);
    }

    $forms = $this->resolver->completedFormsForOrder($this->resolver->loadForOrder($order), $order, $person->id);

    expect($forms->pluck('gvl_form_id')->all())->toBe(['1']);
});
