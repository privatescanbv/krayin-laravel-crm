<?php

use App\Models\InsuranceHistory;
use App\Models\Order;
use App\Models\SalesLead;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Webkul\Activity\Models\Activity;
use Webkul\User\Models\Role;

beforeEach(function () {
    $this->seed(TestSeeder::class);
    $this->admin = makeUser();
    $this->actingAs($this->admin, 'user');
});

function orderPayload(Order $order, array $overrides = []): array
{
    return array_merge([
        'title'         => $order->title,
        'total_price'   => 0,
        'sales_lead_id' => $order->sales_lead_id,
    ], $overrides);
}

function reimbursementOf(Order $order): ?string
{
    // Through the decimal:2 cast: SQLite has no fixed scale, MySQL stores decimal(10,2) exactly.
    return Order::find($order->id)->insurance_reimbursement;
}

test('the reimbursement goes unknown, zero, an amount and unknown again', function () {
    $order = Order::factory()->create();

    expect(reimbursementOf($order))->toBeNull();
    $this->get(route('admin.orders.view', $order->id))->assertOk()->assertSee('Onbekend');

    $steps = [
        ['0', '0.00', '€ 0,00'],
        ['123,45', '123.45', '€ 123,45'],
        ['', null, 'Onbekend'],
    ];

    foreach ($steps as [$input, $stored, $shown]) {
        $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => $input]))
            ->assertSessionHasNoErrors();

        expect(reimbursementOf($order))->toBe($stored);
        $this->get(route('admin.orders.view', $order->id))->assertSee($shown);
    }

    $versions = InsuranceHistory::where('subject_type', 'order')->where('subject_id', $order->id)->orderBy('sequence')->get();

    // unknown -> 0 stays traceable as a change from NULL, and the amounts stay exact.
    expect($versions->map(fn ($v) => [$v->oldValue(), $v->newValue()])->all())
        ->toBe([[null, '0.00'], ['0.00', '123.45'], ['123.45', null]])
        ->and(InsuranceHistory::brokenRecordIds())->toBe([]);
});

test('an amount is kept exact to the cent', function () {
    $order = Order::factory()->create();

    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '1234567,89']))->assertSessionHasNoErrors();
    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '0.07']))->assertSessionHasNoErrors();

    expect(reimbursementOf($order))->toBe('0.07');
});

test('invalid amounts are refused without storage or history', function (mixed $value) {
    $order = Order::factory()->create();

    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => $value]))
        ->assertSessionHasErrors('insurance_reimbursement');

    expect(reimbursementOf($order))->toBeNull()
        ->and(InsuranceHistory::count())->toBe(0)
        ->and(insuranceAudit()->where('additional->action', 'updated')->count())->toBe(0);
})->with(['-5', '-0,01', 'abc', '12,345', '1.234,50', '12e3', '123456789']);

test('a new order can be created with a reimbursement and it shows on create and edit', function () {
    $salesLead = SalesLead::factory()->create();

    $this->get(route('admin.orders.create'))->assertOk()->assertSee('name="insurance_reimbursement"', false);

    $this->postJson(route('admin.orders.store'), ['title' => 'Nieuwe order', 'total_price' => 10, 'sales_lead_id' => $salesLead->id, 'insurance_reimbursement' => '25,5'])
        ->assertOk()->assertJsonMissingPath('data.insurance_reimbursement');

    $order = Order::where('title', 'Nieuwe order')->firstOrFail();

    expect(reimbursementOf($order))->toBe('25.50');
    $this->get(route('admin.orders.edit', $order->id))->assertOk()->assertSee('25,50', false);
});

test('registering a reimbursement does not change payments or the order total', function () {
    $order = Order::factory()->create();

    $this->put(route('admin.orders.update', $order->id), orderPayload($order))->assertSessionHasNoErrors();
    $totalBefore = $order->fresh()->total_price;

    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '50']))->assertSessionHasNoErrors();

    expect($order->fresh()->total_price)->toBe($totalBefore)
        ->and($order->payments()->count())->toBe(0);
});

test('the amount is not in generic JSON or in the request log', function () {
    Log::spy();
    $order = Order::factory()->create();

    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->putJson(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '98765,43']))
        ->assertOk()->assertDontSee('98765')->assertJsonMissingPath('data.insurance_reimbursement');

    expect(json_encode(Order::find($order->id)->toArray()))->not->toContain('98765');

    foreach (['info', 'debug', 'warning', 'error'] as $level) {
        Log::shouldNotHaveReceived($level, fn (...$args) => str_contains(json_encode($args), '98765'));
    }

    expect(json_encode(insuranceAudit()->get()))->not->toContain('98765');
    $stored = DB::table('insurance_histories')->get();
    expect($stored)->not->toBeEmpty();
    expect(json_encode($stored))->not->toContain('98765');
});

test('existing order permissions apply to direct requests', function () {
    $order = Order::factory()->create();
    $role = Role::create(['name' => 'Alleen lezen', 'permission_type' => 'custom', 'permissions' => ['orders', 'orders.view']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');

    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '10']))->assertStatus(401);

    expect(reimbursementOf($order))->toBeNull();
});

test('viewing an order is only audited during an impersonation session', function () {
    $order = Order::factory()->create();

    $this->get(route('admin.orders.view', $order->id))->assertOk();
    $this->get(route('admin.orders.edit', $order->id))->assertOk();

    expect(insuranceAudit()->whereIn('additional->action', ['viewed', 'history_viewed'])->count())->toBe(0);

    $this->withSession(['impersonating' => ['type' => 'patient', 'person_id' => 4321, 'person_name' => 'Fictief']]);
    $this->get(route('admin.orders.view', $order->id))->assertOk();
    $this->get(route('admin.orders.edit', $order->id))->assertOk();

    expect(insuranceAudit()->where('additional->subject_type', 'order')->where('additional->subject_id', $order->id)->get()->pluck('additional.action')->all())
        ->toContain('viewed')->not->toContain('history_viewed');
});

test('the order view no longer shows a reimbursement history', function () {
    $order = Order::factory()->create();
    $order->update(['insurance_reimbursement' => '10']);

    $this->get(route('admin.orders.view', $order->id))->assertOk()->assertDontSee('Historie vergoeding zorgverzekeraar');
});

test('a reimbursement change gives one logboek record, no duplicate insurance audit record', function () {
    $order = Order::factory()->create();
    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '77,70']))->assertSessionHasNoErrors();

    expect(insuranceAudit()->where('additional->subject_type', 'order')->count())->toBe(0)
        ->and(Activity::where('order_id', $order->id)->where('type', 'system')->where('title', 'like', 'Vergoeding zorgverzekeraar%')->count())->toBe(1);
});

test('a reimbursement change is in the order logboek with old and new amount', function () {
    $order = Order::factory()->create();

    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '123,45']))->assertSessionHasNoErrors();
    $this->put(route('admin.orders.update', $order->id), orderPayload($order, ['insurance_reimbursement' => '123,45']))->assertSessionHasNoErrors();

    $activities = Activity::where('order_id', $order->id)->where('type', 'system')
        ->where('title', 'Vergoeding zorgverzekeraar gewijzigd')->get();

    // Saving the same amount again is no change.
    expect($activities)->toHaveCount(1)
        ->and($activities->first()->user_id)->toBe($this->admin->id)
        ->and($activities->first()->additional['old']['label'])->toBe('Onbekend')
        ->and($activities->first()->additional['new']['label'])->toBe('€ 123,45');
});
