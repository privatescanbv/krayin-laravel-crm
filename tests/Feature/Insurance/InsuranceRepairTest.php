<?php

use App\Models\HealthInsurer;
use App\Models\InsuranceAuditLog;
use App\Models\InsuranceHistory;
use App\Models\Order;
use App\Providers\TelescopeServiceProvider;
use App\Support\EncryptedColumns;
use Database\Seeders\TestSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Telescope\EntryType;
use Laravel\Telescope\IncomingEntry;
use Laravel\Telescope\Telescope;
use Webkul\Contact\Models\Person;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');
});

function repairInsurer(string $name = 'Fictieve Verzekeraar', bool $active = true): HealthInsurer
{
    return HealthInsurer::create(['code' => str($name)->slug('_')->toString(), 'name' => $name, 'is_active' => $active]);
}

function syncUrl(Lead $lead, Person $person): string
{
    return route('admin.contacts.persons.sync_lead_to_person_update', [$lead->id, $person->id]);
}

// --- Criterium 1: lead-to-person sync screen ---------------------------------------------------------------

test('the lead sync screen shows the insurance fields and logs the view', function () {
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();

    $this->get(route('admin.contacts.persons.sync_lead_to_person', [$lead->id, $person->id]))
        ->assertOk()
        ->assertSee('name="health_insurer_id"', false)
        ->assertSee('name="insurance_policy_number"', false);

    expect(InsuranceAuditLog::where('action', 'viewed')->where('subject_type', 'person')->where('subject_id', $person->id)->count())->toBe(1);
});

test('insurer and policy number can be set and cleared explicitly on the lead sync screen', function () {
    $insurer = repairInsurer();
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();

    $this->postJson(syncUrl($lead, $person), ['insurance_submitted' => 1, 'health_insurer_id' => $insurer->id, 'insurance_policy_number' => '000987'])->assertOk();

    expect($person->fresh()->insurance_policy_number)->toBe('000987')
        ->and($person->fresh()->health_insurer_id)->toBe($insurer->id)
        ->and(InsuranceHistory::where('subject_type', 'person')->where('subject_id', $person->id)->count())->toBe(2);

    // Submitted without values: cleared explicitly.
    $this->postJson(syncUrl($lead, $person), ['insurance_submitted' => 1, 'health_insurer_id' => '', 'insurance_policy_number' => ''])->assertOk();

    expect($person->fresh()->insurance_policy_number)->toBeNull()->and($person->fresh()->health_insurer_id)->toBeNull();
});

test('a sync without the insurance section leaves insurance data untouched, and never copies it from the lead', function () {
    $insurer = repairInsurer();
    $person = Person::factory()->create(['health_insurer_id' => $insurer->id, 'insurance_policy_number' => 'KEEP-1']);
    $lead = Lead::factory()->create();

    $this->postJson(syncUrl($lead, $person), ['choice' => ['insurance_policy_number' => 'lead', 'health_insurer_id' => 'lead'], 'insurance_policy_number' => 'SNEAK-1'])->assertOk();

    expect($person->fresh()->insurance_policy_number)->toBe('KEEP-1')->and($person->fresh()->health_insurer_id)->toBe($insurer->id);
});

test('the lead sync validates insurance input like the person edit screen', function (array $input, string $field) {
    $current = repairInsurer('Huidige Verzekeraar');
    $person = Person::factory()->create(['health_insurer_id' => $current->id, 'insurance_policy_number' => 'KEEP-2']);
    $lead = Lead::factory()->create();
    $inactive = repairInsurer('Oude Verzekeraar', active: false);
    $historyBefore = InsuranceHistory::count();

    $input = array_map(fn ($value) => $value === ':inactive' ? $inactive->id : $value, $input);

    $response = $this->postJson(syncUrl($lead, $person), ['insurance_submitted' => 1, ...$input])->assertUnprocessable()->assertJsonValidationErrors($field);

    expect($person->fresh()->insurance_policy_number)->toBe('KEEP-2')
        ->and($person->fresh()->health_insurer_id)->toBe($current->id)
        ->and(InsuranceHistory::count())->toBe($historyBefore)
        ->and($response->getContent())->not->toContain(str_repeat('9', 51));
})->with([
    'unknown insurer'            => [['health_insurer_id' => 999999], 'health_insurer_id'],
    'newly chosen inactive'      => [['health_insurer_id' => ':inactive'], 'health_insurer_id'],
    'non numeric insurer'        => [['health_insurer_id' => 'abc'], 'health_insurer_id'],
    'policy number too long'     => [['insurance_policy_number' => str_repeat('9', 51)], 'insurance_policy_number'],
    'policy number as an array'  => [['insurance_policy_number' => ['x']], 'insurance_policy_number'],
]);

test('an insurer that was linked earlier and is inactive now can be kept on the lead sync screen', function () {
    $old = repairInsurer('Oude Verzekeraar', active: false);
    $person = Person::factory()->create(['health_insurer_id' => $old->id]);
    $lead = Lead::factory()->create();

    $this->postJson(syncUrl($lead, $person), ['insurance_submitted' => 1, 'health_insurer_id' => $old->id, 'insurance_policy_number' => 'NEW-1'])->assertOk();

    expect($person->fresh()->health_insurer_id)->toBe($old->id)->and($person->fresh()->insurance_policy_number)->toBe('NEW-1');
});

test('without the person edit right the lead sync neither shows nor accepts insurance data', function () {
    $person = Person::factory()->create(['insurance_policy_number' => 'KEEP-3']);
    $lead = Lead::factory()->create();
    $role = Role::create(['name' => 'Alleen lezen', 'permission_type' => 'custom', 'permissions' => ['contacts', 'contacts.persons', 'contacts.persons.view', 'leads']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');
    $viewsBefore = InsuranceAuditLog::count();

    $this->get(route('admin.contacts.persons.sync_lead_to_person', [$lead->id, $person->id]))->assertDontSee('name="insurance_policy_number"', false);
    $this->postJson(syncUrl($lead, $person), ['insurance_submitted' => 1, 'insurance_policy_number' => 'HACK-1'])->assertForbidden();

    expect($person->fresh()->insurance_policy_number)->toBe('KEEP-3')->and(InsuranceAuditLog::count())->toBe($viewsBefore);
});

test('the lead sync never logs the policy number', function () {
    Log::spy();
    $person = Person::factory()->create();
    $lead = Lead::factory()->create();

    $this->postJson(syncUrl($lead, $person), ['insurance_submitted' => 1, 'insurance_policy_number' => 'GEHEIM-5566', 'choice' => ['nope' => 'lead']]);

    Log::shouldNotHaveReceived('error', fn ($message, $context = []) => str_contains(json_encode($context), 'GEHEIM'));
    Log::shouldNotHaveReceived('warning', fn ($message, $context = []) => str_contains(json_encode($context), 'GEHEIM'));
    expect(json_encode(DB::table('insurance_audit_logs')->get()))->not->toContain('GEHEIM-5566');
});

// --- Criterium 5: previous value under a lock ---------------------------------------------------------------

test('two writers with the same stale model get a consistent history (the second old value is the first new value)', function () {
    $first = Person::factory()->create();
    $a = Person::find($first->id);
    $b = Person::find($first->id);

    $b->update(['insurance_policy_number' => 'B-1']);
    $a->update(['insurance_policy_number' => 'A-2']);

    $versions = InsuranceHistory::where('subject_type', 'person')->where('subject_id', $first->id)->orderBy('sequence')->get();

    expect($versions->map->oldValue()->all())->toBe([null, 'B-1'])
        ->and($versions->map->newValue()->all())->toBe(['B-1', 'A-2'])
        ->and($versions->pluck('sequence')->all())->toBe([1, 2])
        ->and(InsuranceHistory::brokenRecordIds())->toBe([]);
});

test('the same holds for the reimbursement and a write that equals the stored value leaves no version', function () {
    $created = Order::factory()->create();
    $a = Order::find($created->id);
    $b = Order::find($created->id);

    $b->update(['insurance_reimbursement' => '10']);
    $a->update(['insurance_reimbursement' => '0']);

    $versions = InsuranceHistory::where('subject_type', 'order')->where('subject_id', $created->id)->orderBy('sequence')->get();
    expect($versions->map->oldValue()->all())->toBe([null, '10.00'])->and($versions->map->newValue()->all())->toBe(['10.00', '0.00']);

    // A stale model that writes what is already stored changes nothing.
    $c = Order::find($created->id);
    Order::whereKey($created->id)->first()->update(['insurance_reimbursement' => '55.50']);
    $c->update(['insurance_reimbursement' => '55,50']);

    expect(InsuranceHistory::where('subject_type', 'order')->where('subject_id', $created->id)->count())->toBe(3);
});

test('the previous value is read from the row inside the transaction of the save, before the update', function () {
    $person = Person::factory()->create();
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = [$query->sql, DB::transactionLevel()];
    });

    $person->update(['insurance_policy_number' => 'LOCK-1']);

    $select = collect($queries)->search(fn ($q) => str_starts_with($q[0], 'select') && str_contains($q[0], 'from "persons"') && $q[1] > 0);
    $update = collect($queries)->search(fn ($q) => str_starts_with($q[0], 'update "persons"'));

    expect($select)->not->toBeFalse()->and($update)->not->toBeFalse()->and($select)->toBeLessThan($update);
});

test('a failed save leaves no version and no audit record', function () {
    $person = Person::factory()->create();
    $before = [InsuranceHistory::count(), InsuranceAuditLog::count()];

    try {
        DB::transaction(function () use ($person) {
            $person->update(['insurance_policy_number' => 'ROLL-1']);

            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect([InsuranceHistory::count(), InsuranceAuditLog::count()])->toBe($before);
});

// --- Criteria 6: the reimbursement is encrypted --------------------------------------------------------------

test('the reimbursement is encrypted at rest and keeps null, zero and the exact cents', function () {
    $order = Order::factory()->create();
    $raw = fn () => DB::table('orders')->where('id', $order->id)->value('insurance_reimbursement');

    expect($raw())->toBeNull();

    foreach (['0' => '0.00', '0,10' => '0.10', '123.45' => '123.45', '12345678.99' => '12345678.99'] as $input => $expected) {
        $order->update(['insurance_reimbursement' => $input]);

        expect(str_starts_with($raw(), 'eyJpdiI6'))->toBeTrue()
            ->and(Crypt::decryptString($raw()))->toBe($expected)
            ->and(Order::find($order->id)->insurance_reimbursement)->toBe($expected)
            ->and(str_replace('.', '', $raw()))->not->toContain(str_replace('.', '', $expected));
    }

    $order->update(['insurance_reimbursement' => '']);
    expect($raw())->toBeNull()->and(Order::find($order->id)->insurance_reimbursement)->toBeNull();
});

test('every insurance column that holds patient data is registered for encryption', function () {
    expect(EncryptedColumns::COLUMNS['orders'])->toContain('insurance_reimbursement')
        ->and(EncryptedColumns::COLUMNS['persons'])->toContain('insurance_policy_number')
        ->and(EncryptedColumns::COLUMNS['insurance_histories'])->toBe(['old_value', 'new_value']);
});

test('a legacy readable reimbursement is encrypted by crm:encrypt-data and stays exact, also after key rotation', function () {
    $zero = Order::factory()->create();
    $amount = Order::factory()->create();
    $unknown = Order::factory()->create();
    DB::table('orders')->where('id', $zero->id)->update(['insurance_reimbursement' => '0.00']);
    DB::table('orders')->where('id', $amount->id)->update(['insurance_reimbursement' => '1234.50']);

    $this->artisan('crm:encrypt-data', ['--force' => true])->assertSuccessful();

    expect(str_starts_with(DB::table('orders')->where('id', $zero->id)->value('insurance_reimbursement'), 'eyJpdiI6'))->toBeTrue()
        ->and(DB::table('orders')->where('id', $unknown->id)->value('insurance_reimbursement'))->toBeNull();

    $oldKey = config('app.key');
    $newKey = 'base64:'.base64_encode(random_bytes(32));
    config(['insurance.chain_key' => $oldKey, 'app.previous_keys' => [$oldKey], 'app.key' => $newKey]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');

    $this->artisan('crm:encrypt-data', ['--reencrypt' => true, '--force' => true])->assertSuccessful();

    config(['app.previous_keys' => []]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');

    expect(Order::find($zero->id)->insurance_reimbursement)->toBe('0.00')
        ->and(Order::find($amount->id)->insurance_reimbursement)->toBe('1234.50')
        ->and(Order::find($unknown->id)->insurance_reimbursement)->toBeNull();
});

// --- Criterium 6: Telescope -----------------------------------------------------------------------------------

test('telescope does not record insurance values: request and response fields are hidden in every environment', function () {
    config(['telescope.enabled' => true]);
    $provider = new TelescopeServiceProvider(app());

    foreach (['local', 'production'] as $environment) {
        Telescope::$hiddenRequestParameters = [];
        Telescope::$hiddenResponseParameters = [];
        app()['env'] = $environment;

        $provider->register();

        expect(Telescope::$hiddenRequestParameters)->toContain('insurance_policy_number', 'insurance_reimbursement', 'health_insurer_id')
            ->and(Telescope::$hiddenResponseParameters)->toContain('insurance_policy_number', 'insurance_reimbursement');
    }

    app()['env'] = 'testing';
});

test('telescope drops insurance queries and history models and removes insurance fields from model changes', function () {
    $query = IncomingEntry::make(['sql' => "update \"persons\" set \"insurance_policy_number\" = 'GEHEIM-1' where id = 1"])->type(EntryType::QUERY);
    $other = IncomingEntry::make(['sql' => 'select * from "persons" where id = 1'])->type(EntryType::QUERY);
    $history = IncomingEntry::make(['model' => InsuranceHistory::class, 'action' => 'created'])->type(EntryType::MODEL);
    $audit = IncomingEntry::make(['sql' => 'insert into "insurance_audit_logs" ("fields") values (\'x\')'])->type(EntryType::QUERY);
    $model = IncomingEntry::make(['model' => Person::class, 'changes' => ['first_name' => 'Jan', 'insurance_policy_number' => 'GEHEIM-2', 'health_insurer_id' => 3]])->type(EntryType::MODEL);
    $order = IncomingEntry::make(['model' => Order::class, 'changes' => ['insurance_reimbursement' => 'GEHEIM-3', 'title' => 'x']])->type(EntryType::MODEL);

    expect(TelescopeServiceProvider::screenInsuranceData($query))->toBeFalse()
        ->and(TelescopeServiceProvider::screenInsuranceData($audit))->toBeFalse()
        ->and(TelescopeServiceProvider::screenInsuranceData($history))->toBeFalse()
        ->and(TelescopeServiceProvider::screenInsuranceData($other))->toBeTrue()
        ->and(TelescopeServiceProvider::screenInsuranceData($model))->toBeTrue()
        ->and(TelescopeServiceProvider::screenInsuranceData($order))->toBeTrue()
        ->and(json_encode([$model->content, $order->content]))->not->toContain('GEHEIM')
        ->and($model->content['changes'])->toBe(['first_name' => 'Jan']);
});

// --- Criterium 7: actor and channel enforced when writing ----------------------------------------------------

test('the public append method ignores actor, channel and time given by the caller', function () {
    $record = InsuranceAuditLog::appendRecord([
        'actor_id' => 4242, 'actor' => 'user:4242', 'channel' => 'api', 'ip' => '203.0.113.9', 'occurred_at' => '2001-01-01 00:00:00.000000',
        'action'   => 'viewed', 'subject_type' => 'person', 'subject_id' => 1, 'previous_hash' => 'x', 'hash' => 'y',
    ]);

    expect($record->actor_id)->toBe($this->admin->id)->and($record->actor)->toBe('user:'.$this->admin->id)
        ->and($record->channel)->toBe('web')->and($record->occurred_at)->not->toStartWith('2001')
        ->and($record->ip)->not->toBe('203.0.113.9')
        ->and(InsuranceAuditLog::brokenRecordIds())->toBe([]);

    $history = InsuranceHistory::appendRecord([
        'subject_type' => 'person', 'subject_id' => 1, 'field' => 'policy_number', 'old_value' => null, 'new_value' => '"A"',
        'actor_id'     => 4242, 'actor' => 'user:4242', 'channel' => 'api', 'occurred_at' => '2001-01-01 00:00:00.000000',
    ]);

    expect($history->actor_id)->toBe($this->admin->id)->and($history->channel)->toBe('web')->and($history->occurred_at)->not->toStartWith('2001')
        ->and(InsuranceHistory::brokenRecordIds())->toBe([]);
});

test('the public append method writes console as the channel and no actor outside a request', function () {
    auth()->guard('user')->logout();

    $record = InsuranceAuditLog::appendRecord(['actor_id' => 1, 'actor' => 'user:1', 'channel' => 'web', 'action' => 'viewed', 'subject_type' => 'person', 'subject_id' => 1]);

    expect($record->actor_id)->toBeNull()->and($record->channel)->toBe('console')->and($record->actor)->toStartWith('console:');
});

// --- Criteria 5 and 7: retention ------------------------------------------------------------------------------

test('retention removes only expired rows from the start of a chain and the remaining chains still verify', function () {
    $this->travelTo(now()->subYears(16));
    $old = Person::factory()->create();
    $old->update(['insurance_policy_number' => 'OLD-1']);
    $this->travelTo(now()->addYears(10));
    $old->update(['insurance_policy_number' => 'MID-2']);
    $this->travelTo(now()->addYears(6));
    $old->update(['insurance_policy_number' => 'NEW-3']);

    $order = Order::factory()->create();
    $this->travelBack();
    $this->travelTo(now()->subYears(8));
    $order->update(['insurance_reimbursement' => '5']);
    $this->travelBack();
    $order->update(['insurance_reimbursement' => '7']);

    expect(InsuranceHistory::brokenRecordIds())->toBe([]);
    $personRowsBefore = InsuranceHistory::where('subject_type', 'person')->count();

    $this->artisan('crm:purge-insurance-history')->assertSuccessful();

    $personRows = InsuranceHistory::where('subject_type', 'person')->where('field', 'policy_number')->orderBy('sequence')->get();
    $orderRows = InsuranceHistory::where('subject_type', 'order')->orderBy('sequence')->get();

    // Person history: 15 years, so the 16 years old versions are gone and the 6 and 0 years old versions stay.
    expect(InsuranceHistory::where('subject_type', 'person')->count())->toBeLessThan($personRowsBefore)
        ->and($personRows->map->newValue()->all())->toBe(['MID-2', 'NEW-3'])
        // Order history: 7 years, so the 8 years old version is gone and the recent one stays.
        ->and($orderRows->map->newValue()->all())->toBe(['7.00'])
        ->and(InsuranceHistory::brokenRecordIds())->toBe([])
        ->and(InsuranceHistory::brokenChains())->toBe([])
        ->and(InsuranceAuditLog::brokenRecordIds())->toBe([])
        ->and(InsuranceAuditLog::brokenChains())->toBe([])
        ->and(InsuranceAuditLog::where('action', 'retention_purged')->count())->toBe(1);

    // New versions continue the chain, and tampering after a purge is still detected.
    $old->update(['insurance_policy_number' => 'NEW-4']);
    expect(InsuranceHistory::brokenRecordIds())->toBe([]);

    DB::table('insurance_histories')->where('id', $personRows->last()->id)->update(['actor' => 'user:999']);
    expect(InsuranceHistory::brokenRecordIds())->toContain($personRows->last()->id);
});

test('a chain whose rows all expired keeps verifying and continues after the purge', function () {
    $this->travelTo(now()->subYears(20));
    $person = Person::factory()->create();
    $person->update(['insurance_policy_number' => 'ANCIENT-1']);
    $this->travelBack();

    $this->artisan('crm:purge-insurance-history')->assertSuccessful();

    expect(InsuranceHistory::where('subject_type', 'person')->where('subject_id', $person->id)->count())->toBe(0)
        ->and(InsuranceHistory::brokenChains())->toBe([])
        ->and(InsuranceHistory::brokenRecordIds())->toBe([]);

    $person->update(['insurance_policy_number' => 'AGAIN-2']);

    $row = InsuranceHistory::where('subject_type', 'person')->where('subject_id', $person->id)->first();
    expect($row->sequence)->toBeGreaterThan(1)->and(InsuranceHistory::brokenRecordIds())->toBe([])->and(InsuranceHistory::brokenChains())->toBe([]);
});

test('retention keeps everything that is not expired and refuses to run on a broken chain', function () {
    $person = Person::factory()->create();
    $person->update(['insurance_policy_number' => 'FRESH-1']);
    $rows = InsuranceHistory::count();
    $audit = InsuranceAuditLog::count();

    $this->artisan('crm:purge-insurance-history')->assertSuccessful();
    expect(InsuranceHistory::count())->toBe($rows)->and(InsuranceAuditLog::count())->toBeGreaterThanOrEqual($audit);

    DB::table('insurance_histories')->where('subject_id', $person->id)->limit(1)->update(['actor' => 'user:999']);
    $this->travelTo(now()->addYears(30));
    $this->artisan('crm:purge-insurance-history')->assertFailed();
    expect(InsuranceHistory::count())->toBe($rows);
});

test('the retention terms are configured and the purge is scheduled', function () {
    expect(config('insurance.retention_years'))->toBe(['person_history' => 15, 'order_history' => 7, 'audit_log' => 15]);

    $events = collect(app(Schedule::class)->events())->map->command->implode(' ');
    expect($events)->toContain('crm:purge-insurance-history')->toContain('crm:verify-insurance-integrity');
});
