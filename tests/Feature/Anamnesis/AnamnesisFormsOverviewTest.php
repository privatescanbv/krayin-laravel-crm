<?php

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\Anamnesis\AnamnesisFormsOverviewBuilder;
use App\Services\Anamnesis\AnamnesisGvlFormResolver;
use App\Services\Anamnesis\GvlFormSharedOnPersonService;
use App\Support\LeadReference;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\Http;
use Webkul\Contact\Models\Person;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;

beforeEach(function () {
    LeadReference::forgetCache();
    $this->builder = app(AnamnesisFormsOverviewBuilder::class);
    $this->resolver = app(AnamnesisGvlFormResolver::class);
});

// ---------------------------------------------------------------------------
// Resolver: loadForSales / loadForLead
// ---------------------------------------------------------------------------

test('loadForSales fetches sales, parent lead and child order anamneses', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);
    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);

    Anamnesis::factory()->create(['lead_id' => Lead::factory()->create()->id, 'person_id' => $person->id]);

    $records = $this->resolver->loadForSales($salesLead);

    expect($records->pluck('id')->sort()->values()->all())
        ->toEqual(collect([$leadAnamnesis->id, $salesAnamnesis->id, $orderAnamnesis->id])->sort()->values()->all());
});

test('loadForLead fetches lead, downstream sales and order anamneses', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);
    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);

    Anamnesis::factory()->create(['lead_id' => Lead::factory()->create()->id, 'person_id' => $person->id]);

    $records = $this->resolver->loadForLead($lead);

    expect($records->pluck('id')->sort()->values()->all())
        ->toEqual(collect([$leadAnamnesis->id, $salesAnamnesis->id, $orderAnamnesis->id])->sort()->values()->all());
});

// ---------------------------------------------------------------------------
// Overview builder
// ---------------------------------------------------------------------------

it('order overview shows active form from most specific level', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $leadAnamnesis->id,
        'gvl_form_id'     => 'lead-gvl',
        'gvl_form_status' => FormStatus::Step1_completed,
        'gvl_form_type'   => FormType::PrivateScan,
    ]);

    $overview = $this->builder->buildForPerson($order, $person, 'order');

    expect($overview['active_forms'])->toHaveCount(1);
    expect($overview['active_forms'][0]['status'])->toBe('step1');
    expect($overview['active_forms'][0]['level'])->toBe('lead');
    expect($overview['inactive_forms'])->toBeEmpty();
    expect($overview['form_count'])->toBe(1);
});

test('a duplicate completed form is listed as older and the newest is active', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $order = Order::factory()->create(['sales_lead_id' => SalesLead::factory()->create(['lead_id' => $lead->id])->id]);
    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);

    $older = AnamnesisGvlForm::forceCreate(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '87', 'gvl_form_status' => FormStatus::Completed, 'completed_at' => '2026-06-09 13:09:37', 'duplicate_seq' => 1]);
    $newer = AnamnesisGvlForm::create(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '3507', 'gvl_form_status' => FormStatus::Completed, 'completed_at' => '2026-11-05 17:34:56']);

    $overview = $this->builder->buildForPerson($order, $person, 'order');

    expect(array_column($overview['active_forms'], 'id'))->toBe([$newer->id])
        ->and(array_column($overview['inactive_forms'], 'id'))->toBe([$older->id])
        ->and($overview['form_count'])->toBe(2);
});

test('a withdrawn form is listed as older with its date and is never the active form', function (bool $withOlderCompleted) {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $anamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);

    $withdrawn = AnamnesisGvlForm::forceCreate(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '40', 'gvl_form_status' => FormStatus::Completed, 'completed_at' => '2026-11-05 10:00:00', 'withdrawn_at' => '2026-12-01 10:00:00', 'duplicate_seq' => 1]);
    $older = $withOlderCompleted
        ? AnamnesisGvlForm::create(['anamnesis_id' => $anamnesis->id, 'gvl_form_id' => '41', 'gvl_form_status' => FormStatus::Completed, 'completed_at' => '2026-06-09 10:00:00'])
        : null;

    $overview = $this->builder->buildForPerson($lead, $person, 'lead');
    $inactive = collect($overview['inactive_forms'])->keyBy('id');

    expect(array_column($overview['active_forms'], 'id'))->toBe($older ? [$older->id] : [])
        ->and($inactive[$withdrawn->id]['is_withdrawn'])->toBeTrue()
        ->and($inactive[$withdrawn->id]['is_active'])->toBeFalse()
        ->and($inactive[$withdrawn->id]['withdrawn_at'])->toBe('01-12-2026 10:00');
})->with(['with an older completed form' => true, 'only the withdrawn form' => false]);

test('order with its own anamnesis hides inherited GVL forms', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $leadAnamnesis->id,
        'gvl_form_id'     => 'lead-gvl',
        'gvl_form_status' => FormStatus::New,
        'gvl_form_type'   => FormType::PrivateScan,
    ]);

    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);
    // Een tweede open formulier bestaat alleen nog als historische dubbele.
    AnamnesisGvlForm::forceCreate([
        'anamnesis_id'    => $salesAnamnesis->id,
        'gvl_form_id'     => 'sales-gvl',
        'gvl_form_status' => FormStatus::Step1_completed,
        'gvl_form_type'   => FormType::PrivateScan,
        'duplicate_seq'   => 1,
    ]);

    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $orderAnamnesis->id,
        'gvl_form_id'     => 'order-gvl',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::PrivateScan,
        'completed_at'    => now(),
    ]);

    $overview = $this->builder->buildForPerson($order, $person, 'order');

    expect($overview['form_count'])->toBe(1);
    expect($overview['active_forms'])->toHaveCount(1);
    expect($overview['active_forms'][0]['level'])->toBe('order');
    expect($overview['inactive_forms'])->toBeEmpty();

    $salesOverview = $this->builder->buildForPerson($salesLead, $person, 'sales');

    expect($salesOverview['form_count'])->toBe(3);
});

test('active form prefers order level over lead', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $leadAnamnesis->id,
        'gvl_form_id'     => 'lead-gvl',
        'gvl_form_status' => FormStatus::New,
        'gvl_form_type'   => FormType::PrivateScan,
    ]);

    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $orderAnamnesis->id,
        'gvl_form_id'     => 'order-gvl',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::PrivateScan,
        'completed_at'    => now(),
    ]);

    $overview = $this->builder->buildForPerson($order, $person, 'order');

    expect($overview['active_forms'])->toHaveCount(1);
    expect($overview['active_forms'][0]['level'])->toBe('order');
    expect($overview['active_forms'][0]['status'])->toBe('completed');
});

test('lead overview shows downstream order level GVL as active form', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $orderAnamnesis = Anamnesis::factory()->create(['order_id' => $order->id, 'lead_id' => null, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $orderAnamnesis->id,
        'gvl_form_id'     => 'order-gvl',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::PrivateScan,
        'completed_at'    => now(),
    ]);

    $overview = $this->builder->buildForPerson($lead, $person, 'lead');

    expect($overview['active_forms'])->toHaveCount(1);
    expect($overview['active_forms'][0]['level'])->toBe('order');
    expect($overview['active_forms'][0]['status'])->toBe('completed');
});

test('order overview excludes unrelated lead forms', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $unrelatedLead = Lead::factory()->create();
    $unrelatedAnamnesis = Anamnesis::factory()->create(['lead_id' => $unrelatedLead->id, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $unrelatedAnamnesis->id,
        'gvl_form_id'     => 'other',
        'gvl_form_status' => FormStatus::New,
        'gvl_form_type'   => FormType::PrivateScan,
    ]);

    $overview = $this->builder->buildForPerson($order, $person, 'order');

    expect($this->builder->hasActiveFormOfType($overview, FormType::PrivateScan))->toBeFalse();
});

test('duplicate warnings when same type active on multiple levels', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);
    $order = Order::factory()->create(['sales_lead_id' => $salesLead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);

    // Een tweede open formulier bestaat alleen nog als historische dubbele (duplicate_seq > 0).
    foreach ([$leadAnamnesis, $salesAnamnesis] as $sequence => $anamnesis) {
        AnamnesisGvlForm::forceCreate([
            'anamnesis_id'    => $anamnesis->id,
            'gvl_form_id'     => 'gvl-'.$anamnesis->id,
            'gvl_form_status' => FormStatus::New,
            'gvl_form_type'   => FormType::PrivateScan,
            'duplicate_seq'   => $sequence,
        ]);
    }

    $overview = $this->builder->buildForPerson($order, $person, 'order');

    expect($overview['duplicate_warnings'])->not->toBeEmpty();
    expect($overview['duplicate_warnings'][0]['type'])->toBe('privatescan');
});

test('hasActiveFormOfType returns false for different form types', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    AnamnesisGvlForm::create([
        'anamnesis_id'    => $leadAnamnesis->id,
        'gvl_form_id'     => 'gvl-1',
        'gvl_form_status' => FormStatus::New,
        'gvl_form_type'   => FormType::PrivateScan,
    ]);

    $overview = $this->builder->buildForPerson($salesLead, $person, 'sales');

    expect($this->builder->hasActiveFormOfType($overview, FormType::PrivateScan))->toBeTrue();
    expect($this->builder->hasActiveFormOfType($overview, FormType::HerniaNarcoseForm))->toBeFalse();
});

test('chainsForPerson groups anamneses by lead chain and picks effective record', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();
    $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);

    $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
    $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);

    $chains = $this->builder->chainsForPerson($person);

    expect($chains)->toHaveCount(1);
    expect($chains->first()['entity_type'])->toBe('lead');
    expect($chains->first()['effective_anamnesis']->id)->toBe($salesAnamnesis->id);
    expect($chains->first()['lead']->id)->toBe($lead->id);
});

test('chainsForPerson returns separate chains for unrelated leads', function () {
    $person = Person::factory()->create();
    $leadA = Lead::factory()->create();
    $leadB = Lead::factory()->create();

    Anamnesis::factory()->create(['lead_id' => $leadA->id, 'person_id' => $person->id]);
    Anamnesis::factory()->create(['lead_id' => $leadB->id, 'person_id' => $person->id]);

    expect($this->builder->chainsForPerson($person))->toHaveCount(2);
});

test('chainsForPerson omits an anamnesis whose lead was soft-deleted', function () {
    $person = Person::factory()->create();

    $liveLead = Lead::factory()->create();
    Anamnesis::factory()->create(['lead_id' => $liveLead->id, 'person_id' => $person->id]);

    $deletedLead = Lead::factory()->create();
    Anamnesis::factory()->create(['lead_id' => $deletedLead->id, 'person_id' => $person->id]);
    $deletedLead->delete();

    $chains = $this->builder->chainsForPerson($person);

    expect($chains)->toHaveCount(1)
        ->and($chains->first()['lead']->id)->toBe($liveLead->id);
});

test('lead overview flags when the same portal form is linked on two lead dossiers', function () {
    $person = Person::factory()->create();
    $leadA = Lead::factory()->create();
    $leadB = Lead::factory()->create();

    $anamnesisA = Anamnesis::factory()->create(['lead_id' => $leadA->id, 'person_id' => $person->id]);
    $anamnesisB = Anamnesis::factory()->create(['lead_id' => $leadB->id, 'person_id' => $person->id]);

    AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesisA->id,
        'gvl_form_id'     => 'shared-portal-452',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::HerniaNarcoseForm,
        'completed_at'    => now(),
    ]);

    AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesisB->id,
        'gvl_form_id'     => 'shared-portal-452',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::HerniaNarcoseForm,
        'completed_at'    => now(),
    ]);

    $overviewA = $this->builder->buildForPerson($leadA, $person, 'lead');
    $narcose = collect($overviewA['active_forms'])->firstWhere('type_value', FormType::HerniaNarcoseForm->value);

    expect($narcose)->not->toBeNull()
        ->and($narcose['gvl_form_id'])->toBe('shared-portal-452')
        ->and($narcose['shared_with'])->toHaveCount(1)
        ->and($narcose['shared_with'][0]['label'])->toContain((string) $leadB->id);
});

test('cross dossier links lists portal forms on multiple anamneses for one person', function () {
    $person = Person::factory()->create();
    $leadA = Lead::factory()->create();
    $leadB = Lead::factory()->create();

    $anamnesisA = Anamnesis::factory()->create(['lead_id' => $leadA->id, 'person_id' => $person->id]);
    $anamnesisB = Anamnesis::factory()->create(['lead_id' => $leadB->id, 'person_id' => $person->id]);

    AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesisA->id,
        'gvl_form_id'     => 'shared-1',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::HerniaNarcoseForm,
        'completed_at'    => now(),
    ]);

    AnamnesisGvlForm::create([
        'anamnesis_id'    => $anamnesisB->id,
        'gvl_form_id'     => 'shared-1',
        'gvl_form_status' => FormStatus::Completed,
        'gvl_form_type'   => FormType::HerniaNarcoseForm,
        'completed_at'    => now(),
    ]);

    $links = app(GvlFormSharedOnPersonService::class)->crossDossierLinksForPerson((int) $person->id);

    expect($links)->toHaveCount(1)
        ->and($links[0]['gvl_form_id'])->toBe('shared-1')
        ->and($links[0]['placements'])->toHaveCount(2);
});

// ---------------------------------------------------------------------------
// Attach duplicate confirmation (HTTP)
// ---------------------------------------------------------------------------

describe('attach duplicate HTTP', function () {
    beforeEach(function () {
        test()->withoutMiddleware(CanInstall::class);
        test()->seed(TestSeeder::class);
        test()->actingAs(getDefaultAdmin(), 'user');

        config([
            'services.portal.patient.api_url'   => 'http://forms',
            'services.portal.patient.api_token' => 'test-token',
            'services.portal.patient.web_url'   => 'http://portal',
        ]);

        Http::fake([
            'http://forms/api/forms' => Http::response(['data' => ['id' => 9999], 'form_url' => 'http://portal/patient/forms/9999/step/1'], 201),
        ]);
    });

    test('attach GVL refuses a second open form of the same type on another level', function () {
        $person = Person::factory()->create(['keycloak_user_id' => 'kc-test']);
        $lead = Lead::factory()->create();
        $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);

        $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
        AnamnesisGvlForm::create([
            'anamnesis_id'    => $leadAnamnesis->id,
            'gvl_form_id'     => 'existing',
            'gvl_form_status' => FormStatus::New,
            'gvl_form_type'   => FormType::PrivateScan,
        ]);

        $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);

        test()->postJson(route('admin.anamnesis.gvl-form.attach', $salesAnamnesis->id), [
            'form_type' => FormType::PrivateScan->value,
        ])
            ->assertStatus(422);

        expect($salesAnamnesis->fresh()->gvlForms()->count())->toBe(0);
        Http::assertNothingSent();
    });

    test('attach GVL ignores force when the same type is open elsewhere', function () {
        $person = Person::factory()->create(['keycloak_user_id' => 'kc-test-2']);
        $lead = Lead::factory()->create();
        $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);

        $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
        AnamnesisGvlForm::create([
            'anamnesis_id'    => $leadAnamnesis->id,
            'gvl_form_id'     => 'existing-2',
            'gvl_form_status' => FormStatus::New,
            'gvl_form_type'   => FormType::PrivateScan,
        ]);

        $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);

        test()->postJson(route('admin.anamnesis.gvl-form.attach', $salesAnamnesis->id), [
            'form_type' => FormType::PrivateScan->value,
            'force'     => true,
        ])->assertStatus(422);

        expect($salesAnamnesis->fresh()->gvlForms()->count())->toBe(0);
    });

    test('attach GVL does not warn for different form type', function () {
        $person = Person::factory()->create(['keycloak_user_id' => 'kc-test-3']);
        $lead = Lead::factory()->create();
        $salesLead = SalesLead::factory()->create(['lead_id' => $lead->id]);

        $leadAnamnesis = Anamnesis::factory()->create(['lead_id' => $lead->id, 'person_id' => $person->id]);
        AnamnesisGvlForm::create([
            'anamnesis_id'    => $leadAnamnesis->id,
            'gvl_form_id'     => 'existing-3',
            'gvl_form_status' => FormStatus::New,
            'gvl_form_type'   => FormType::PrivateScan,
        ]);

        $salesAnamnesis = Anamnesis::factory()->create(['sales_id' => $salesLead->id, 'lead_id' => null, 'person_id' => $person->id]);

        test()->postJson(route('admin.anamnesis.gvl-form.attach', $salesAnamnesis->id), [
            'form_type' => FormType::HerniaNarcoseForm->value,
        ])->assertOk();
    });
});
