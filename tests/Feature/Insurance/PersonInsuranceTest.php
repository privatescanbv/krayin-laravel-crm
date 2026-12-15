<?php

use App\Models\HealthInsurer;
use App\Models\InsuranceHistory;
use App\Services\Insurance\InsuranceHistoryReader;
use Database\Seeders\TestSeeder;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Contact\Models\Person;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\User;

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->admin = User::factory()->create(['status' => 1]);
    $this->actingAs($this->admin, 'user');
    $this->withoutMiddleware(Authenticate::class);
});

function insurancePayload(array $overrides = []): array
{
    return array_merge([
        'first_name'  => 'Jan',
        'last_name'   => 'Fictief',
        'emails'      => [['value' => 'jan.fictief@example.com', 'label' => 'eigen', 'is_default' => true]],
        'phones'      => [],
        'entity_type' => 'persons',
    ], $overrides);
}

function insurer(string $name = 'Fictieve Verzekeraar', bool $active = true): HealthInsurer
{
    return HealthInsurer::create(['code' => str($name)->slug('_')->toString(), 'name' => $name, 'is_active' => $active]);
}

test('insurer and policy number can be set, shown again and cleared', function () {
    $person = Person::factory()->create();
    $insurer = insurer();

    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload([
        'health_insurer_id'       => $insurer->id,
        'insurance_policy_number' => '000123456',
    ]))->assertSessionHasNoErrors();

    expect($person->fresh()->insurance_policy_number)->toBe('000123456')
        ->and($person->fresh()->health_insurer_id)->toBe($insurer->id);

    $this->get(route('admin.contacts.persons.edit', $person->id))
        ->assertOk()->assertSee('Zorgverzekeraar')->assertSee('000123456');

    $this->get(route('admin.contacts.persons.view', $person->id))
        ->assertOk()->assertSee('Fictieve Verzekeraar')->assertSee('000123456');

    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload([
        'health_insurer_id'       => '',
        'insurance_policy_number' => '',
    ]))->assertSessionHasNoErrors();

    expect($person->fresh()->insurance_policy_number)->toBeNull()
        ->and($person->fresh()->health_insurer_id)->toBeNull();
});

test('a person without insurance data can still be saved', function () {
    $person = Person::factory()->create();

    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload())->assertSessionHasNoErrors();

    expect(InsuranceHistory::count())->toBe(0);
});

test('a person can be created with insurance data', function () {
    $insurer = insurer();

    $this->post(route('admin.contacts.persons.store'), insurancePayload([
        'health_insurer_id'       => $insurer->id,
        'insurance_policy_number' => '0042',
    ]))->assertSessionHasNoErrors();

    $person = Person::where('last_name', 'Fictief')->firstOrFail();

    expect($person->insurance_policy_number)->toBe('0042')
        ->and(InsuranceHistory::where('subject_type', 'person')->where('subject_id', $person->id)->count())->toBe(2);
});

test('an unknown or newly chosen inactive insurer is refused without any change', function () {
    $person = Person::factory()->create();
    $inactive = insurer('Oude Verzekeraar', active: false);

    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => 99999, 'insurance_policy_number' => '777']))
        ->assertSessionHasErrors('health_insurer_id');
    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => $inactive->id, 'insurance_policy_number' => '777']))
        ->assertSessionHasErrors('health_insurer_id');
    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => 'abc']))
        ->assertSessionHasErrors('health_insurer_id');

    expect($person->fresh()->health_insurer_id)->toBeNull()
        ->and($person->fresh()->insurance_policy_number)->toBeNull()
        ->and(InsuranceHistory::count())->toBe(0)
        ->and(insuranceAudit()->where('additional->action', 'updated')->count())->toBe(0);
});

test('an insurer deactivated afterwards stays linked, visible and kept by an unrelated edit', function () {
    $insurer = insurer();
    $person = Person::factory()->create(['health_insurer_id' => $insurer->id]);
    $insurer->update(['is_active' => false]);

    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload([
        'first_name'        => 'Piet',
        'health_insurer_id' => $insurer->id,
    ]))->assertSessionHasNoErrors();

    expect($person->fresh()->health_insurer_id)->toBe($insurer->id);

    $this->get(route('admin.contacts.persons.edit', $person->id))->assertSee('Fictieve Verzekeraar (niet meer actief)', false);
});

test('the history keeps the original and changed values with UTC time and actor', function () {
    $this->travelTo(now()->setTimezone('UTC')->startOfSecond());
    $first = insurer('Eerste Verzekeraar');
    $second = insurer('Tweede Verzekeraar');
    $person = Person::factory()->create();

    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => $first->id, 'insurance_policy_number' => 'AAA-1']));
    $first->update(['name' => 'Hernoemde Verzekeraar']);
    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => $second->id, 'insurance_policy_number' => 'BBB-2']));

    $insurers = InsuranceHistory::where('subject_type', 'person')->where('subject_id', $person->id)->where('field', 'health_insurer')->orderBy('sequence')->get();
    $policies = InsuranceHistory::where('subject_type', 'person')->where('subject_id', $person->id)->where('field', 'policy_number')->orderBy('sequence')->get();

    // Renaming does not rewrite the name as it was when the version was written.
    expect($insurers)->toHaveCount(2)
        ->and($insurers[0]->newValue()['name'])->toBe('Eerste Verzekeraar')
        ->and($insurers[1]->oldValue()['name'])->toBe('Eerste Verzekeraar')
        ->and($insurers[1]->newValue()['name'])->toBe('Tweede Verzekeraar')
        ->and($policies->map->newValue()->all())->toBe(['AAA-1', 'BBB-2'])
        ->and($policies[1]->oldValue())->toBe('AAA-1')
        ->and($policies[1]->actor_id)->toBe($this->admin->id)
        ->and($policies[1]->channel)->toBe('web')
        ->and($policies[1]->occurred_at)->toStartWith(now('UTC')->format('Y-m-d H:i:s'));

    $this->get(route('admin.contacts.persons.view', $person->id))
        ->assertSee('Tweede Verzekeraar')->assertSee('BBB-2');

    expect(InsuranceHistory::brokenRecordIds())->toBe([]);
});

test('saving identical values adds no version and no audit record', function () {
    $insurer = insurer();
    $person = Person::factory()->create();
    $payload = insurancePayload(['health_insurer_id' => $insurer->id, 'insurance_policy_number' => '123']);

    $this->put(route('admin.contacts.persons.update', $person->id), $payload);
    $versions = InsuranceHistory::count();
    $audits = insuranceAudit()->where('additional->action', 'updated')->count();

    $this->put(route('admin.contacts.persons.update', $person->id), $payload);

    expect(InsuranceHistory::count())->toBe($versions)
        ->and(insuranceAudit()->where('additional->action', 'updated')->count())->toBe($audits);
});

test('a rolled back change leaves no version and no audit record', function () {
    $person = Person::factory()->create();

    try {
        DB::transaction(function () use ($person) {
            $person->update(['insurance_policy_number' => 'ROLLBACK-1']);

            throw new RuntimeException('fail');
        });
    } catch (RuntimeException) {
    }

    expect(InsuranceHistory::count())->toBe(0)
        ->and(insuranceAudit()->where('additional->subject_type', 'person')->count())->toBe(0)
        ->and($person->fresh()->insurance_policy_number)->toBeNull();
});

test('the policy number is stored encrypted like the BSN, also in the history', function () {
    $person = Person::factory()->create(['national_identification_number' => '123456782', 'insurance_policy_number' => 'POL-0099']);
    $person->update(['insurance_policy_number' => 'POL-0100']);

    $stored = DB::table('persons')->where('id', $person->id)->value('insurance_policy_number');
    $history = DB::table('insurance_histories')->get();

    expect($stored)->toStartWith('eyJpdiI6')->not->toContain('POL-0100')
        ->and(Crypt::decryptString($stored))->toBe('POL-0100')
        ->and($history)->not->toBeEmpty();

    foreach ($history as $row) {
        foreach ([$row->old_value, $row->new_value] as $value) {
            if ($value !== null) {
                expect($value)->toStartWith('eyJpdiI6');
            }
        }
    }
});

test('the policy number is not in generic JSON, the activity log or the audit log', function () {
    $insurer = insurer();
    $person = Person::factory()->create();

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->putJson(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => $insurer->id, 'insurance_policy_number' => 'GEHEIM-7788']))
        ->assertOk()->assertDontSee('GEHEIM-7788')->assertJsonMissingPath('data.insurance_policy_number');

    expect(json_encode($person->fresh()->toArray()))->not->toContain('GEHEIM-7788')
        ->and(json_encode(insuranceAudit()->get()))->not->toContain('GEHEIM-7788')
        ->and(json_encode(insuranceAudit()->get()))->not->toContain('GEHEIM-7788');

    $activity = DB::table('activities')->where('person_id', $person->id)->where('title', 'like', '%Polisnummer%')->first();
    expect($activity)->not->toBeNull();
});

test('validation errors and logs never contain the policy number', function () {
    Log::spy();
    $person = Person::factory()->create();

    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['last_name' => '', 'insurance_policy_number' => 'GEHEIM-1122']))
        ->assertSessionHasErrors('last_name');
    $this->post(route('admin.contacts.persons.store'), insurancePayload(['insurance_policy_number' => 'GEHEIM-3344']));

    Log::shouldHaveReceived('info')->withArgs(fn (...$args) => ! str_contains(json_encode($args), 'GEHEIM-3344'))->atLeast()->once();
    Log::shouldNotHaveReceived('info', fn ($message, $context = []) => str_contains(json_encode($context), 'GEHEIM'));
    Log::shouldNotHaveReceived('warning', fn ($message, $context = []) => str_contains(json_encode($context), 'GEHEIM'));

    $errors = session('errors')?->getBag('default')->all() ?? [];
    expect(json_encode($errors))->not->toContain('GEHEIM-1122');
});

test('the lead sync never copies insurance data', function () {
    $insurer = insurer();
    $person = Person::factory()->create(['health_insurer_id' => $insurer->id, 'insurance_policy_number' => 'KEEP-1']);
    $lead = Lead::factory()->create();

    $this->post(route('admin.contacts.persons.sync_lead_to_person_update', [$lead->id, $person->id]), [
        'choice' => ['health_insurer_id' => 'lead', 'insurance_policy_number' => 'lead'],
    ]);

    expect($person->fresh()->insurance_policy_number)->toBe('KEEP-1')
        ->and($person->fresh()->health_insurer_id)->toBe($insurer->id);
});

test('viewing insurance data and its history is only audited during an impersonation session', function () {
    $person = Person::factory()->create();

    $this->get(route('admin.contacts.persons.view', $person->id))->assertOk();
    $this->get(route('admin.contacts.persons.edit', $person->id))->assertOk();

    expect(insuranceAudit()->whereIn('additional->action', ['viewed', 'history_viewed'])->count())->toBe(0);

    $this->withSession(['impersonating' => ['type' => 'patient', 'person_id' => 4321, 'person_name' => 'Fictief Persoon']]);
    $this->get(route('admin.contacts.persons.view', $person->id))->assertOk();
    $this->get(route('admin.contacts.persons.edit', $person->id))->assertOk();

    $actions = insuranceAudit()->where('additional->subject_type', 'person')->where('additional->subject_id', $person->id)->get()->pluck('additional.action')->all();
    $entry = insuranceAudit()->where('additional->action', 'viewed')->first();

    expect($actions)->toContain('viewed', 'history_viewed')
        ->and($entry->user_id)->toBe($this->admin->id)
        ->and($entry->additional['channel'])->toBe('web')
        ->and($entry->additional['occurred_at'])->not->toBeNull()
        ->and($entry->additional['impersonating'])->toBe(['type' => 'patient', 'person_id' => 4321])
        ->and(json_encode($entry->additional))->not->toContain('Fictief Persoon');
});

test('the person edit form shows both fields next to each other', function () {
    $person = Person::factory()->create();

    $this->get(route('admin.contacts.persons.edit', $person->id))
        ->assertOk()
        ->assertSee('name="health_insurer_id"', false)
        ->assertSee('name="insurance_policy_number"', false);
});

test('the person view shows earlier insurer and policy number per period, without the current one', function () {
    $first = insurer('Eerste Verzekeraar');
    $second = insurer('Tweede Verzekeraar');
    $person = Person::factory()->create();

    $this->travelTo('2025-01-10 12:00:00');
    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => $first->id, 'insurance_policy_number' => 'AAA-1']));
    $this->travelTo('2025-06-01 12:00:00');
    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => $first->id, 'insurance_policy_number' => 'AAA-2']));
    $this->travelTo('2026-01-01 12:00:00');
    $this->put(route('admin.contacts.persons.update', $person->id), insurancePayload(['health_insurer_id' => $second->id, 'insurance_policy_number' => 'BBB-1']));

    $periods = app(InsuranceHistoryReader::class)->previousPeriodsForPerson($person->fresh())
        ->map(fn (array $period) => [$period['insurer'], $period['policy_number'], $period['from']?->toDateString(), $period['until']->toDateString()])
        ->all();

    // The empty state before the first entry is not a period.
    expect($periods)->toBe([
        ['Eerste Verzekeraar', 'AAA-2', '2025-06-01', '2026-01-01'],
        ['Eerste Verzekeraar', 'AAA-1', '2025-01-10', '2025-06-01'],
    ]);

    $this->get(route('admin.contacts.persons.view', $person->id))
        ->assertSee('01-06-2025 – 01-01-2026')->assertSee('AAA-1');
});

test('the history toggle is disabled for a person without earlier insurance data', function () {
    $person = Person::factory()->create();

    $this->get(route('admin.contacts.persons.view', $person->id))
        ->assertOk()->assertSee('Nog geen wijzigingen vastgelegd')->assertDontSee('data-testid="insurance-history"', false);
});
