<?php

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\Anamnesis\PersonAnamnesisHistoryBuilder;
use App\Support\LeadReference;
use Illuminate\Support\Facades\Blade;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    LeadReference::forgetCache();
    $this->builder = app(PersonAnamnesisHistoryBuilder::class);
});

it('lists order sales and lead anamneses without collapsing to one per chain', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create(['first_name' => 'Lead', 'last_name' => 'Dossier']);
    $sales = SalesLead::factory()->create(['lead_id' => $lead->id, 'name' => 'Sales Dossier']);
    $order = Order::factory()->create(['sales_lead_id' => $sales->id, 'title' => 'Order MRI']);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $sales->id, 'lead_id' => null, 'person_id' => $person->id]);
    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);

    $history = $this->builder->forPerson($person);

    expect($history['anamneses'])->toHaveCount(3)
        ->and(collect($history['anamneses'])->pluck('id')->sort()->values()->all())
        ->toEqual(collect([$leadAnamnesis->id, $salesAnamnesis->id, $orderAnamnesis->id])->sort()->values()->all())
        ->and(collect($history['anamneses'])->pluck('source_level')->sort()->values()->all())
        ->toEqual(['lead', 'order', 'sales'])
        ->and(collect($history['anamneses'])->firstWhere('source_level', 'order')['dossier_label'])
        ->toContain('Order MRI');
});

it('keeps two recent gvl forms from different orders and marks only the newest as latest of type', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $sales = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $orderA = Order::factory()->create(['sales_lead_id' => $sales->id, 'title' => 'Order A']);
    $orderB = Order::factory()->create(['sales_lead_id' => $sales->id, 'title' => 'Order B']);

    $anamnesisA = Anamnesis::factory()->create(['order_id' => $orderA->id, 'lead_id' => null, 'person_id' => $person->id]);
    $anamnesisB = Anamnesis::factory()->create(['order_id' => $orderB->id, 'lead_id' => null, 'person_id' => $person->id]);

    $older = AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesisA->id,
        'gvl_form_id'     => '100',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::PrivateScan,
        'completed_at'    => '2026-11-01 10:00:00',
    ]);
    $newer = AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesisB->id,
        'gvl_form_id'     => '200',
        'gvl_form_status' => FormStatus::Step2_completed,
        'gvl_form_type'   => FormType::PrivateScan,
        'completed_at'    => null,
    ]);
    $newer->forceFill(['updated_at' => '2026-12-01 12:00:00'])->saveQuietly();

    $history = $this->builder->forPerson($person);
    $forms = collect($history['forms']);

    expect($forms)->toHaveCount(2)
        ->and($forms->pluck('id')->all())->toContain($older->id, $newer->id)
        ->and($forms->first()['id'])->toBe($newer->id)
        ->and($forms->first()['is_latest_of_type'])->toBeTrue()
        ->and($forms->firstWhere('id', $older->id)['is_latest_of_type'])->toBeFalse();
});

it('puts only incomplete forms in the open list', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);

    AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => '1',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::PrivateScan,
        'completed_at'    => now(),
        'duplicate_seq'   => 1,
    ]);
    $open = AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => '2',
        'gvl_form_status' => FormStatus::Step1_completed,
        'gvl_form_type'   => FormType::HerniaNarcoseForm,
    ]);

    $history = $this->builder->forPerson($person);

    expect($history['forms'])->toHaveCount(2)
        ->and($history['open_forms'])->toHaveCount(1)
        ->and($history['open_forms'][0]['id'])->toBe($open->id)
        ->and($history['counts']['open'])->toBe(1);
});

it('excludes legacy lead diagnosis forms from the portal history', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);

    AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => 'legacy',
        'gvl_form_status' => FormStatus::New,
        'gvl_form_type'   => FormType::HerniaDiagnosisForm,
        'duplicate_seq'   => 1,
    ]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => 'diag',
        'gvl_form_status' => FormStatus::New,
        'gvl_form_type'   => FormType::HerniaBackPainForm,
        'duplicate_seq'   => 1,
    ]);

    $history = $this->builder->forPerson($person);

    expect($history['forms'])->toHaveCount(1)
        ->and($history['forms'][0]['type_value'])->toBe(FormType::HerniaBackPainForm->value);
});

it('renders the person anamnese tab as a patient history without dossier overview chrome', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create(['first_name' => 'Lead', 'last_name' => 'Alpha']);
    $sales = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $sales->id, 'title' => 'Order Beta']);

    $orderAnamnesis = Anamnesis::factory()->create([
        'order_id'  => $order->id,
        'lead_id'   => null,
        'person_id' => $person->id,
        'metals'    => true,
    ]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $orderAnamnesis->id,
        'gvl_form_id'     => '55',
        'gvl_form_status' => FormStatus::Step2_completed,
        'gvl_form_type'   => FormType::PrivateScan,
    ]);

    $html = Blade::render('<x-adminc::anamnesis.index :person="$person" />', ['person' => $person->fresh()]);

    expect($html)
        ->toContain('Open in portaal')
        ->toContain('Formulieren')
        ->toContain('Anamneses')
        ->toContain('Order Beta')
        ->toContain('stap 2')
        ->toContain('Metaal')
        ->toContain('#anamnese')
        ->not->toContain('forms-overview')
        ->not->toContain('Overnemen voor Order')
        ->not->toContain('Synchroniseer met oudere Anamneses');
});
