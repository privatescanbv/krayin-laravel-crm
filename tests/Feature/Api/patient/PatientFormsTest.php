<?php

use App\Enums\FormStatus;
use App\Enums\FormType;
use App\Models\Anamnesis;
use App\Models\AnamnesisGvlForm;
use App\Models\Order;
use App\Models\SalesLead;
use Carbon\CarbonImmutable;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;

/*
 * GET patient/{id}/forms from CRM data (ticket PatientPortaal 14).
 */

function patientFormRow(Person $person, array $anamnesis, string $formId, FormType $type, FormStatus $status, array $extra = []): AnamnesisGvlForm
{
    $keys = array_merge(['lead_id' => null, 'sales_id' => null, 'order_id' => null, 'person_id' => $person->id], $anamnesis);
    $record = Anamnesis::query()->where($keys)->first() ?? Anamnesis::factory()->create($keys);

    $form = AnamnesisGvlForm::create(array_merge([
        'anamnesis_id'    => $record->id,
        'gvl_form_id'     => $formId,
        'gvl_form_type'   => $type,
        'gvl_form_status' => $status,
    ], $extra));

    if (isset($extra['withdrawn_at'])) {
        $form->forceFill(['withdrawn_at' => $extra['withdrawn_at']])->save();
    }

    return $form;
}

beforeEach(function () {
    $this->seed(TestSeeder::class);
    config(['api.keys' => ['test-api-key'], 'services.portal.patient.web_url' => 'https://forms.test']);
    $this->headers = ['X-API-KEY' => 'test-api-key'];

    $this->person = Person::factory()->create(['keycloak_user_id' => 'kc-forms']);
    $this->lead = Lead::factory()->create();
    $this->saleA = SalesLead::factory()->create(['lead_id' => $this->lead->id]);
    $this->saleA->persons()->attach($this->person->id);
    $this->saleB = SalesLead::factory()->create();
    $this->saleB->persons()->attach($this->person->id);
    $orderA = Order::factory()->create(['sales_lead_id' => $this->saleA->id]);

    // On sale A, on the order of sale A, on the lead of sale A, and on sale B.
    patientFormRow($this->person, ['sales_id' => $this->saleA->id], '5501', FormType::PrivateScan, FormStatus::New, [
        'deadline_at' => CarbonImmutable::parse('2027-01-05 22:59:00', 'UTC'),
    ]);
    patientFormRow($this->person, ['order_id' => $orderA->id], '5502', FormType::HerniaNarcoseForm, FormStatus::Completed, [
        'completed_at' => CarbonImmutable::parse('2026-12-10 14:12:00', 'Europe/Amsterdam'),
    ]);
    patientFormRow($this->person, ['lead_id' => $this->lead->id], '5503', FormType::HerniaBackPainForm, FormStatus::Step2_completed);
    patientFormRow($this->person, ['sales_id' => $this->saleB->id], '5504', FormType::HerniaNeckPainForm, FormStatus::Step1_completed);

    // Never listed: withdrawn, legacy lead diagnosis, without Forms id, of another patient.
    patientFormRow($this->person, ['sales_id' => $this->saleB->id], '5505', FormType::PrivateScan, FormStatus::Completed, ['withdrawn_at' => now()]);
    patientFormRow($this->person, ['sales_id' => $this->saleA->id], '5506', FormType::HerniaDiagnosisForm, FormStatus::New);
    patientFormRow($this->person, ['sales_id' => $this->saleA->id], '', FormType::HerniaNeckPainForm, FormStatus::Completed);
    patientFormRow(Person::factory()->create(), ['sales_id' => $this->saleA->id], '5507', FormType::PrivateScan, FormStatus::New);
});

it('lists the own forms in the portal format, forms to fill in first', function () {
    $response = $this->getJson('/api/patient/kc-forms/forms', $this->headers)->assertOk();

    expect(collect($response->json('data'))->pluck('id')->all())->toBe(['5504', '5503', '5501', '5502'])
        ->and($response->json('meta'))->toBe(['current_page' => 1, 'per_page' => 15, 'total' => 4]);

    $response->assertJsonPath('data.2', [
        'id'                => '5501',
        'type'              => ['id' => 'gvl', 'label' => 'Gezondheidsvragenlijst'],
        'title'             => 'Gezondheidsvragenlijst',
        'status'            => ['id' => 'open', 'label' => 'Nog invullen'],
        'sale'              => ['id' => (string) $this->saleA->id, 'label' => $this->saleA->getDepartment()->name],
        'deadline_at'       => '2027-01-05T23:59:00+01:00',
        'estimated_minutes' => null,
        'open_url'          => 'https://forms.test/patient/forms/5501/step/1',
        'submitted_at'      => null,
    ]);
    $response->assertJsonPath('data.3.type', ['id' => 'narcose', 'label' => 'Narcosevragenlijst'])
        ->assertJsonPath('data.3.status.id', 'submitted')
        ->assertJsonPath('data.3.sale.id', (string) $this->saleA->id)
        ->assertJsonPath('data.3.open_url', null)
        ->assertJsonPath('data.3.submitted_at', '2026-12-10T14:12:00+01:00');
    $response->assertJsonPath('data.1.type.id', 'diagnosis')
        ->assertJsonPath('data.1.title', 'Vragenlijst lage rugpijn')
        ->assertJsonPath('data.1.status.id', 'in_progress')
        // Lead with exactly one sale of the patient: that sale.
        ->assertJsonPath('data.1.sale.id', (string) $this->saleA->id);
    $response->assertJsonPath('data.0.title', 'Vragenlijst nekpijn')
        ->assertJsonPath('data.0.sale.id', (string) $this->saleB->id);
});

it('shows per sale only the forms of that sale', function () {
    $idsFor = fn (string $query) => collect($this->getJson("/api/patient/kc-forms/forms?{$query}", $this->headers)->assertOk()->json('data'))->pluck('id')->all();

    expect($idsFor("sale_id={$this->saleA->id}"))->toBe(['5503', '5501', '5502'])
        ->and($idsFor("sale_id={$this->saleB->id}"))->toBe(['5504']);

    $foreignSale = SalesLead::factory()->create(['lead_id' => $this->lead->id]);
    $foreignSale->persons()->attach(Person::factory()->create()->id);
    $this->getJson("/api/patient/kc-forms/forms?sale_id={$foreignSale->id}", $this->headers)
        ->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('meta.total', 0);
});

it('shows a form on the lead without a sale when the lead has more sales of the patient', function () {
    $second = SalesLead::factory()->create(['lead_id' => $this->lead->id]);
    $second->persons()->attach($this->person->id);

    $form = collect($this->getJson('/api/patient/kc-forms/forms', $this->headers)->json('data'))->firstWhere('id', '5503');
    expect($form['sale'])->toBeNull();

    $this->getJson("/api/patient/kc-forms/forms?sale_id={$second->id}", $this->headers)
        ->assertJsonPath('data.0.id', '5503')
        ->assertJsonPath('data.0.sale.id', (string) $second->id);
});

it('filters on status and paginates', function () {
    $idsFor = fn (string $query) => collect($this->getJson("/api/patient/kc-forms/forms?{$query}", $this->headers)->assertOk()->json('data'))->pluck('id')->all();

    expect($idsFor('status=open'))->toBe(['5504', '5503', '5501'])
        ->and($idsFor('status=submitted'))->toBe(['5502']);

    $this->getJson('/api/patient/kc-forms/forms?per_page=3&page=2', $this->headers)
        ->assertJsonPath('data.0.id', '5502')
        ->assertJsonPath('meta', ['current_page' => 2, 'per_page' => 3, 'total' => 4]);
});

it('lists a form that is on two levels once', function () {
    $orderB = Order::factory()->create(['sales_lead_id' => $this->saleB->id]);
    $shared = AnamnesisGvlForm::where('gvl_form_id', '5504')->first();
    $anamnesis = Anamnesis::factory()->create(['lead_id' => null, 'sales_id' => null, 'order_id' => $orderB->id, 'person_id' => $this->person->id]);
    AnamnesisGvlForm::query()->insert([
        'anamnesis_id'    => $anamnesis->id,
        'gvl_form_id'     => '5504',
        'gvl_form_type'   => $shared->gvl_form_type->value,
        'gvl_form_status' => $shared->gvl_form_status->value,
        'created_at'      => now(),
        'updated_at'      => now(),
    ]);

    $this->getJson('/api/patient/kc-forms/forms', $this->headers)->assertJsonPath('meta.total', 4);
});

it('rejects invalid filters', function (string $query, string $field) {
    $this->getJson("/api/patient/kc-forms/forms?{$query}", $this->headers)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([['sale_id=abc', 'sale_id'], ['status=x', 'status']]);

it('answers 404 for an unknown patient and no 501 without stubs', function () {
    config(['patient_portal.stubs_enabled' => false]);

    $this->getJson('/api/patient/kc-forms/forms', $this->headers)->assertOk();
    $this->getJson('/api/patient/kc-unknown/forms', $this->headers)->assertNotFound();
});

it('refuses the token of another patient', function (string $route, int $status) {
    config(['api.keys' => []]);
    $subject = (string) Str::uuid();
    Person::factory()->create(['keycloak_user_id' => $subject]);

    $socialiteUser = new SocialiteUser;
    $socialiteUser->setRaw(['sub' => $subject]);
    $socialiteUser->map(['id' => $subject]);
    $provider = Mockery::mock();
    $provider->shouldReceive('userFromToken')->once()->andReturn($socialiteUser);
    Socialite::shouldReceive('driver')->with('keycloak')->once()->andReturn($provider);

    $response = $this->getJson(patientUrl($route, 'kc-forms', 'forms'), ['Authorization' => 'Bearer test-token'])->assertStatus($status);
    expect($response->json('data') ?? [])->toBe([]);
})->with([
    'patient/{id} of another patient' => ['id', 403],
    'patient/me: only the own forms'  => ['me', 200],
]);
