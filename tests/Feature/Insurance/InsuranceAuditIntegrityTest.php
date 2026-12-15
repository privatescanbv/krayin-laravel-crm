<?php

use App\Casts\EncryptedString;
use App\Models\HealthInsurer;
use App\Models\InsuranceHistory;
use App\Models\Order;
use App\Services\Insurance\InsuranceAuditLogger;
use Database\Seeders\TestSeeder;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;
use Webkul\Contact\Models\Person;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');
});

function personWithHistory(): Person
{
    $person = Person::factory()->create();
    $person->update(['insurance_policy_number' => 'AUD-001']);
    $person->update(['insurance_policy_number' => 'AUD-002']);

    return $person;
}

test('audit and history rows cannot be created directly, changed or deleted', function () {
    $person = personWithHistory();
    $history = InsuranceHistory::firstOrFail();
    $entry = app(InsuranceAuditLogger::class)->record('updated', 'health_insurer', 1, ['name']);

    expect(fn () => Activity::create(['type' => 'system', 'title' => 'nep', 'additional' => ['audit' => Activity::AUDIT_INSURANCE]]))->toThrow(Exception::class)
        ->and(fn () => (new InsuranceHistory)->forceFill(['actor' => 'user:999'])->save())->toThrow(LogicException::class)
        ->and(fn () => $entry->update(['title' => 'anders']))->toThrow(Exception::class)
        ->and(fn () => $entry->update(['user_id' => null]))->toThrow(Exception::class)
        ->and(fn () => $entry->delete())->toThrow(Exception::class)
        ->and(fn () => $history->delete())->toThrow(LogicException::class);
});

test('the actor of an audit record always comes from the context', function () {
    app(InsuranceAuditLogger::class)->record('updated', 'person', 1, ['policy_number']);

    $entry = insuranceAudit()->latest('id')->first();
    expect($entry->user_id)->toBe($this->admin->id)->and($entry->additional['actor'])->toBe('user:'.$this->admin->id)
        ->and($entry->person_id)->toBeNull()
        ->and($entry->additional['subject_type'])->toBe('person')->and($entry->additional['subject_id'])->toBe(1);

    auth()->guard('user')->logout();
    app(InsuranceAuditLogger::class)->record('updated', 'person', 2, ['policy_number']);

    // Console/job/system work gets an explicit actor, never an empty one.
    $entry = insuranceAudit()->latest('id')->first();
    expect($entry->user_id)->toBeNull()->and($entry->additional['actor'])->toStartWith('console:')->and($entry->additional['channel'])->toBe('console');
});

test('a changed, removed or reordered row is detected', function () {
    $person = personWithHistory();

    expect(InsuranceHistory::brokenRecordIds())->toBe([]);

    $ids = InsuranceHistory::orderBy('id')->pluck('id');

    DB::table('insurance_histories')->where('id', $ids[1])->update(['actor' => 'user:999']);
    expect(InsuranceHistory::brokenRecordIds())->toBe([$ids[1]]);

    DB::table('insurance_histories')->where('id', $ids[0])->delete();
    expect(InsuranceHistory::brokenRecordIds())->not->toBeEmpty();

});

test('the sequence of a record is unique so concurrent writers get one consistent series', function () {
    $person = personWithHistory();
    $row = DB::table('insurance_histories')->where('subject_id', $person->id)->orderByDesc('sequence')->first();

    expect(fn () => DB::table('insurance_histories')->insert(['subject_type' => 'person', 'subject_id' => $person->id, 'sequence' => $row->sequence, 'field' => 'policy_number', 'actor' => 'x', 'channel' => 'web', 'occurred_at' => now(), 'previous_hash' => $row->hash, 'hash' => 'x']))
        ->toThrow(UniqueConstraintViolationException::class);

    $sequences = InsuranceHistory::where('subject_id', $person->id)->orderBy('sequence')->pluck('sequence')->all();
    expect($sequences)->toBe(range(1, count($sequences)));
});

test('a failed change leaves no history behind, and a change adds no separate insurance audit record', function () {
    $person = Person::factory()->create();
    $before = [InsuranceHistory::count(), insuranceAudit()->count()];

    try {
        DB::transaction(function () use ($person, $before) {
            $person->update(['insurance_policy_number' => 'ROLL-1']);
            expect(InsuranceHistory::count())->toBe($before[0] + 1);

            throw new RuntimeException('afgebroken');
        });
    } catch (RuntimeException) {
    }

    expect([InsuranceHistory::count(), insuranceAudit()->count()])->toBe($before);

    $person->update(['insurance_policy_number' => 'OK-1']);
    expect([InsuranceHistory::count(), insuranceAudit()->count()])->toBe([$before[0] + 1, $before[1]]);
});

test('history survives editing, deactivation of the insurer and deletion of the person', function () {
    $insurer = HealthInsurer::where('code', 'cz')->firstOrFail();
    $person = Person::factory()->create(['health_insurer_id' => $insurer->id]);
    $count = InsuranceHistory::count();

    $insurer->update(['is_active' => false]);
    $person->update(['first_name' => 'Anders']);
    $person->delete();

    expect(InsuranceHistory::where('subject_id', $person->id)->count())->toBe($count)->and($count)->toBeGreaterThan(0);

    $order = Order::factory()->create();
    $order->update(['insurance_reimbursement' => '10']);
    $order->forceDelete();

    expect(InsuranceHistory::where('subject_type', 'order')->where('subject_id', $order->id)->count())->toBe(1);
});

test('only global admins can read the logboek, and opening it is not logged', function () {
    personWithHistory();

    $this->get(route('admin.settings.audit_log.index'))->assertOk();
    $this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Polisnummer');
    expect(insuranceAudit()->where('additional->subject_type', 'audit_log')->count())->toBe(0);

    $role = Role::create(['name' => 'Beheer zonder audit', 'permission_type' => 'custom', 'permissions' => ['settings', 'settings.health_insurers', 'settings.lead']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');

    $this->get(route('admin.settings.audit_log.index'))->assertForbidden();
    $this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    expect(insuranceAudit()->where('additional->subject_type', 'audit_log')->count())->toBe(0);
});

test('the audit log page never shows values of the policy number or the amount', function () {
    $person = Person::factory()->create();
    $person->update(['insurance_policy_number' => 'GEHEIM-9911']);
    $order = Order::factory()->create();
    $order->update(['insurance_reimbursement' => '4321,09']);

    $this->getJson(route('admin.settings.audit_log.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertDontSee('GEHEIM-9911')->assertDontSee('4321');
    expect(json_encode(insuranceAudit()->get()))->not->toContain('GEHEIM-9911')->not->toContain('4321');
});

test('the generic activity routes do not expose the audit log or the history', function () {
    $person = personWithHistory();

    $this->getJson(route('admin.contacts.persons.activities.index', $person->id))->assertOk()
        ->assertDontSee('AUD-001')->assertDontSee('AUD-002')->assertDontSee('history_viewed');
});

test('actual and historical values are readable with only the new key after reencrypt', function () {
    $person = personWithHistory();
    $order = Order::factory()->create();
    $order->update(['insurance_reimbursement' => '321,10']);
    $order->update(['insurance_reimbursement' => '0']);

    $oldKey = config('app.key');
    $newKey = 'base64:'.base64_encode(random_bytes(32));

    // Rotation: the chain key is pinned to the old APP_KEY (INSURANCE_CHAIN_KEY), so the chain keeps verifying.
    config(['insurance.chain_key' => $oldKey, 'app.previous_keys' => [$oldKey], 'app.key' => $newKey]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');

    $this->artisan('crm:encrypt-data', ['--reencrypt' => true, '--force' => true])->assertSuccessful();

    config(['app.previous_keys' => []]);
    app()->forgetInstance('encrypter');
    Crypt::clearResolvedInstance('encrypter');

    $versions = InsuranceHistory::where('subject_type', 'person')->where('subject_id', $person->id)->where('field', 'policy_number')->orderBy('sequence')->get();
    $amounts = InsuranceHistory::where('subject_type', 'order')->where('subject_id', $order->id)->orderBy('sequence')->get();

    expect(Person::find($person->id)->insurance_policy_number)->toBe('AUD-002')
        ->and($versions->map->newValue()->all())->toBe(['AUD-001', 'AUD-002'])
        ->and($amounts->map->newValue()->all())->toBe(['321.10', '0.00'])
        ->and(InsuranceHistory::brokenRecordIds())->toBe([]);

    foreach (DB::table('insurance_histories')->get() as $row) {
        foreach ([$row->old_value, $row->new_value] as $stored) {
            if ($stored !== null) {
                expect($stored)->toStartWith(EncryptedString::ENCRYPTED_PREFIX);
            }
        }
    }
});

function orderWithReimbursementHistory(): Order
{
    $order = Order::factory()->create();

    foreach ([0, '10.50', '20.75'] as $amount) {
        $order->update(['insurance_reimbursement' => $amount]);
    }

    return $order;
}

test('a replaced old or new value of the history is detected', function () {
    $order = orderWithReimbursementHistory();
    $rows = InsuranceHistory::where('subject_type', 'order')->where('subject_id', $order->id)->orderBy('sequence')->get();

    expect($rows)->toHaveCount(3)->and(InsuranceHistory::brokenRecordIds())->toBe([]);

    // Copy the (valid, encrypted) new value of row 3 into row 2 and empty the old value of row 3.
    $valid = DB::table('insurance_histories')->where('id', $rows[2]->id)->value('new_value');
    DB::table('insurance_histories')->where('id', $rows[1]->id)->update(['new_value' => $valid]);
    expect(InsuranceHistory::brokenRecordIds())->toBe([(int) $rows[1]->id]);

    DB::table('insurance_histories')->where('id', $rows[1]->id)->update(['new_value' => DB::table('insurance_histories')->where('id', $rows[0]->id)->value('new_value')]);
    DB::table('insurance_histories')->where('id', $rows[2]->id)->update(['old_value' => null]);
    expect(InsuranceHistory::brokenRecordIds())->toContain((int) $rows[2]->id);
});

test('an unreadable value counts as a broken row', function () {
    $person = personWithHistory();
    $row = InsuranceHistory::where('subject_id', $person->id)->orderByDesc('sequence')->firstOrFail();

    DB::table('insurance_histories')->where('id', $row->id)->update(['new_value' => EncryptedString::ENCRYPTED_PREFIX.'garbage']);

    expect(InsuranceHistory::brokenRecordIds())->toContain((int) $row->id);
});

test('the hash does not reveal the values and changes with them', function () {
    $order = orderWithReimbursementHistory();
    $row = DB::table('insurance_histories')->where('subject_id', $order->id)->where('subject_type', 'order')->orderByDesc('sequence')->first();

    $plain = hash('sha256', $row->previous_hash.'"20.75"');
    expect($row->hash)->not->toContain('20.75')->and($row->hash)->not->toBe($plain);

    config(['insurance.chain_key' => 'another key']);
    expect(InsuranceHistory::brokenRecordIds())->not->toBeEmpty();
});

test('removing the last row of a chain is detected', function () {
    $order = orderWithReimbursementHistory();
    expect(InsuranceHistory::brokenChains())->toBe([]);

    $last = InsuranceHistory::where('subject_id', $order->id)->where('subject_type', 'order')->orderByDesc('sequence')->firstOrFail();
    DB::table('insurance_histories')->where('id', $last->id)->delete();

    // The remaining rows still fit together; the chain head shows the missing end.
    expect(InsuranceHistory::brokenRecordIds())->toBe([])
        ->and(InsuranceHistory::brokenChains())->toBe(['insurance_histories:order:'.$order->id]);
});

test('a chain that is removed completely is detected', function () {
    $person = personWithHistory();
    DB::table('insurance_histories')->where('subject_id', $person->id)->delete();

    expect(InsuranceHistory::brokenChains())->toHaveCount(1);
});

test('a rolled back change leaves no chain head behind', function () {
    $person = Person::factory()->create();

    try {
        DB::transaction(function () use ($person) {
            $person->update(['insurance_policy_number' => 'ROLL-1']);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(DB::table('insurance_chain_heads')->where('chain', 'like', 'insurance_histories:person:'.$person->id)->count())->toBe(0)
        ->and(InsuranceHistory::brokenChains())->toBe([]);
});

test('the integrity command passes, and reports and logs manipulation without values', function () {
    $order = orderWithReimbursementHistory();
    Log::spy();

    $this->artisan('crm:verify-insurance-integrity')->assertSuccessful();

    $row = InsuranceHistory::where('subject_id', $order->id)->where('subject_type', 'order')->orderBy('sequence')->firstOrFail();
    DB::table('insurance_histories')->where('id', $row->id)->update(['new_value' => Crypt::encryptString('"99.99"')]);

    $this->artisan('crm:verify-insurance-integrity')->assertFailed();

    Log::shouldHaveReceived('log')->withArgs(fn ($level, $message, $context = []) => $level === 'critical' && ! str_contains(json_encode($context), '99.99'))->once();
    expect(insuranceAudit()->where('additional->action', 'integrity_checked')->count())->toBe(2);
});

test('the integrity check is scheduled daily', function () {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn ($event) => str_contains($event->command, 'crm:verify-insurance-integrity'));

    expect($events)->toHaveCount(1);
});
