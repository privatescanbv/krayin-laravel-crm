<?php

use App\Casts\EncryptedString;
use App\Models\HealthInsurer;
use App\Models\InsuranceAuditLog;
use App\Models\InsuranceHistory;
use App\Models\Order;
use App\Services\Insurance\InsuranceAuditLogger;
use Database\Seeders\TestSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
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
    $entry = InsuranceAuditLog::firstOrFail();

    expect(fn () => InsuranceAuditLog::create(['actor' => 'user:999', 'channel' => 'web', 'action' => 'updated', 'subject_type' => 'person', 'occurred_at' => now()]))->toThrow(Exception::class)
        ->and(fn () => (new InsuranceAuditLog)->forceFill(['actor' => 'user:999'])->save())->toThrow(LogicException::class)
        ->and(fn () => (new InsuranceHistory)->forceFill(['actor' => 'user:999'])->save())->toThrow(LogicException::class)
        ->and(fn () => $entry->update(['actor' => 'user:999']))->toThrow(Exception::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class)
        ->and(fn () => $history->delete())->toThrow(LogicException::class);
});

test('the actor of an audit record always comes from the context', function () {
    app(InsuranceAuditLogger::class)->record('viewed', 'person', 1);

    $entry = InsuranceAuditLog::latest('id')->first();
    expect($entry->actor_id)->toBe($this->admin->id)->and($entry->actor)->toBe('user:'.$this->admin->id);

    auth()->guard('user')->logout();
    app(InsuranceAuditLogger::class)->record('viewed', 'person', 2);

    // Console/job/system work gets an explicit actor, never an empty one.
    $entry = InsuranceAuditLog::latest('id')->first();
    expect($entry->actor_id)->toBeNull()->and($entry->actor)->toStartWith('console:')->and($entry->channel)->toBe('console');
});

test('a changed, removed or reordered row is detected', function () {
    $person = personWithHistory();

    expect(InsuranceHistory::brokenRecordIds())->toBe([])->and(InsuranceAuditLog::brokenRecordIds())->toBe([]);

    $ids = InsuranceHistory::orderBy('id')->pluck('id');

    DB::table('insurance_histories')->where('id', $ids[1])->update(['actor' => 'user:999']);
    expect(InsuranceHistory::brokenRecordIds())->toBe([$ids[1]]);

    DB::table('insurance_histories')->where('id', $ids[0])->delete();
    expect(InsuranceHistory::brokenRecordIds())->not->toBeEmpty();

    $log = InsuranceAuditLog::orderBy('id')->get();
    DB::table('insurance_audit_logs')->where('id', $log[0]->id)->delete();
    expect(InsuranceAuditLog::brokenRecordIds())->not->toBeEmpty();
});

test('the sequence of a record is unique so concurrent writers get one consistent series', function () {
    $person = personWithHistory();
    $row = DB::table('insurance_histories')->where('subject_id', $person->id)->orderByDesc('sequence')->first();

    expect(fn () => DB::table('insurance_histories')->insert(['subject_type' => 'person', 'subject_id' => $person->id, 'sequence' => $row->sequence, 'field' => 'policy_number', 'actor' => 'x', 'channel' => 'web', 'occurred_at' => now(), 'previous_hash' => $row->hash, 'hash' => 'x']))
        ->toThrow(UniqueConstraintViolationException::class);

    $sequences = InsuranceHistory::where('subject_id', $person->id)->orderBy('sequence')->pluck('sequence')->all();
    expect($sequences)->toBe(range(1, count($sequences)));
});

test('a failed change leaves no audit record behind and a successful one leaves exactly one', function () {
    $person = Person::factory()->create();
    $before = InsuranceAuditLog::count();

    try {
        DB::transaction(function () use ($person) {
            $person->update(['insurance_policy_number' => 'ROLL-1']);
            expect(InsuranceAuditLog::count())->toBe(1 + (int) InsuranceAuditLog::where('action', '!=', 'updated')->count());

            throw new RuntimeException('afgebroken');
        });
    } catch (RuntimeException) {
    }

    expect(InsuranceAuditLog::count())->toBe($before);

    $person->update(['insurance_policy_number' => 'OK-1']);
    expect(InsuranceAuditLog::count())->toBe($before + 1);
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

test('only the audit role can read the audit log, and reading it is logged', function () {
    personWithHistory();

    $this->get(route('admin.settings.insurance_audit.index'))->assertOk()->assertSee('updated')->assertSee('policy_number');
    expect(InsuranceAuditLog::where('action', 'audit_viewed')->count())->toBe(1);

    $role = Role::create(['name' => 'Beheer zonder audit', 'permission_type' => 'custom', 'permissions' => ['settings', 'settings.health_insurers', 'settings.lead']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');

    $this->get(route('admin.settings.insurance_audit.index'))->assertForbidden();
    expect(InsuranceAuditLog::where('action', 'audit_viewed')->count())->toBe(1);
});

test('the audit log page never shows values of the policy number or the amount', function () {
    $person = Person::factory()->create();
    $person->update(['insurance_policy_number' => 'GEHEIM-9911']);
    $order = Order::factory()->create();
    $order->update(['insurance_reimbursement' => '4321,09']);

    $this->get(route('admin.settings.insurance_audit.index'))->assertOk()->assertDontSee('GEHEIM-9911')->assertDontSee('4321');
    expect(json_encode(DB::table('insurance_audit_logs')->get()))->not->toContain('GEHEIM-9911')->not->toContain('4321');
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

    config(['app.previous_keys' => [$oldKey], 'app.key' => $newKey]);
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
