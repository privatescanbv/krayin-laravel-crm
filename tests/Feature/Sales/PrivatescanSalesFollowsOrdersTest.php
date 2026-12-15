<?php

use App\Actions\Sales\DeriveSalesStageFromOrdersAction;
use App\Actions\Sales\SalesToLostAction;
use App\Enums\ActivityType;
use App\Enums\Departments;
use App\Enums\PipelineStage;
use App\Models\Department;
use App\Models\LostReason;
use App\Models\Order;
use App\Models\SalesLead;
use App\Services\OrderStatusService;
use Database\Seeders\TestSeeder;
use Illuminate\Support\Facades\DB;
use Webkul\Activity\Models\Activity;
use Webkul\Automation\Models\Workflow;
use Webkul\Core\Menu;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Group;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

beforeEach(function () {
    $this->seed(TestSeeder::class);

    LostReason::firstOrCreate(['code' => 'fictieve_reden'], ['label' => 'Fictieve reden']);
});

function salesFollowsOrdersDepartment(Departments $department): Department
{
    return Department::where('name', $department->value)->firstOrFail();
}

function privatescanSales(array $attributes = []): SalesLead
{
    return SalesLead::factory()->create(array_merge([
        'department_id'     => salesFollowsOrdersDepartment(Departments::PRIVATESCAN)->id,
        'pipeline_stage_id' => PipelineStage::SALES_IN_BEHANDELING->id(),
    ], $attributes));
}

function openOrderFor(SalesLead $sales, ?PipelineStage $stage = null): Order
{
    return Order::factory()->create([
        'sales_lead_id'     => $sales->id,
        'pipeline_stage_id' => ($stage ?? PipelineStage::ORDER_CONFIRM)->id(),
    ]);
}

function winOrder(Order $order): void
{
    $order->update(['pipeline_stage_id' => PipelineStage::ORDER_GEWONNEN->id(), 'closed_at' => now()]);
}

function loseOrder(Order $order): void
{
    $order->update(['pipeline_stage_id' => PipelineStage::ORDER_VERLOREN->id(), 'lost_reason' => 'fictieve_reden', 'closed_at' => now()]);
}

function privatescanSalesStage(SalesLead $sales): int
{
    return (int) $sales->fresh()->pipeline_stage_id;
}

function automaticSalesAudits(SalesLead $sales)
{
    return Activity::query()
        ->where('sales_lead_id', $sales->id)
        ->where('additional->audit', Activity::AUDIT_SALES_AUTO_STAGE)
        ->orderBy('id')
        ->get();
}

function salesTaskWorkflow(): Workflow
{
    return Workflow::create([
        'name'           => 'Fictieve Sales-taak',
        'description'    => 'Test',
        'entity_type'    => 'saleslead',
        'event'          => 'sale.update_stage.after',
        'condition_type' => 'and',
        'conditions'     => [],
        'actions'        => [[
            'id'         => 'create_activity',
            'attributes' => ['title' => 'Fictieve automatische taak', 'type' => ActivityType::TASK->value, 'deadline_in_days' => 1],
        ]],
    ]);
}

function userWithRolePermissions(array $permissions): User
{
    $role = Role::factory()->create(['permission_type' => 'custom', 'permissions' => $permissions]);

    return User::factory()->create(['role_id' => $role->id, 'view_permission' => 'global', 'status' => 1]);
}

describe('beslistabel', function () {
    test('one order won makes the sales won, with closing date', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);

        winOrder($order);

        $sales->refresh();
        expect($sales->pipeline_stage_id)->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id())
            ->and($sales->closed_at)->not->toBeNull()
            ->and($sales->lost_reason)->toBeNull();
    });

    test('one order lost makes the sales lost without a lost reason or clean-up round', function () {
        $this->mock(SalesToLostAction::class)->shouldNotReceive('execute');

        $sales = privatescanSales();
        $order = openOrderFor($sales);

        loseOrder($order);

        $sales->refresh();
        expect($sales->pipeline_stage_id)->toBe(PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND->id())
            ->and($sales->closed_at)->not->toBeNull()
            ->and($sales->lost_reason)->toBeNull()
            ->and($order->fresh()->lost_reason)->toBe('fictieve_reden');
    });

    test('sales stays open until the last open order closes, in any order', function (array $outcomes, PipelineStage $expected) {
        $sales = privatescanSales();
        $orders = collect($outcomes)->map(fn () => openOrderFor($sales));

        // Close in reverse creation order: "last" means the last open order, not the newest.
        foreach ($orders->reverse()->values() as $index => $order) {
            $outcomes[$orders->count() - 1 - $index] === 'won' ? winOrder($order) : loseOrder($order);

            $isLast = $index === $orders->count() - 1;
            expect(privatescanSalesStage($sales))->toBe($isLast ? $expected->id() : PipelineStage::SALES_IN_BEHANDELING->id());
        }
    })->with([
        'two won'                   => [['won', 'won'], PipelineStage::SALES_MET_SUCCES_AFGEROND],
        'two lost'                  => [['lost', 'lost'], PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND],
        'three won'                 => [['won', 'won', 'won'], PipelineStage::SALES_MET_SUCCES_AFGEROND],
        'three lost'                => [['lost', 'lost', 'lost'], PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND],
        'won then lost closes last' => [['lost', 'won'], PipelineStage::SALES_MET_SUCCES_AFGEROND],
        'lost then won closes last' => [['won', 'lost'], PipelineStage::SALES_MET_SUCCES_AFGEROND],
    ]);

    test('intermediate order stages keep an open sales unchanged', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        openOrderFor($sales);

        $order->update(['pipeline_stage_id' => PipelineStage::ORDER_INGEPLAND->id()]);
        $order->update(['pipeline_stage_id' => PipelineStage::ORDER_UITGEVOERD->id()]);

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id())
            ->and(automaticSalesAudits($sales))->toHaveCount(0);
    });

    test('orders of another sales do not count', function () {
        $sales = privatescanSales();
        $other = privatescanSales();
        $order = openOrderFor($sales);
        openOrderFor($other);

        winOrder($order);

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id())
            ->and(privatescanSalesStage($other))->toBe(PipelineStage::SALES_IN_BEHANDELING->id());
    });
});

describe('heropenen en toevoegen', function () {
    test('reopening an order brings a closed sales back to the open start status and clears closing data', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        loseOrder($order);

        $order->update(['pipeline_stage_id' => PipelineStage::ORDER_CONFIRM->id(), 'closed_at' => null, 'lost_reason' => null]);

        $sales->refresh();
        expect($sales->pipeline_stage_id)->toBe(PipelineStage::SALES_IN_BEHANDELING->id())
            ->and($sales->closed_at)->toBeNull()
            ->and($sales->lost_reason)->toBeNull();

        winOrder($order);
        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id());
    });

    test('a new open order reopens a won sales', function () {
        $sales = privatescanSales();
        winOrder(openOrderFor($sales));

        $newOrder = openOrderFor($sales);

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id());

        loseOrder($newOrder);
        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id());
    });

    test('changing a closed order between won and lost is re-evaluated', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        winOrder($order);

        loseOrder($order);
        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND->id());

        winOrder($order);
        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id());
    });

    test('moving an order to another sales re-evaluates both sales', function () {
        $from = privatescanSales();
        $to = privatescanSales();
        $won = openOrderFor($from);
        winOrder($won);
        $moving = openOrderFor($from);

        $moving->update(['sales_lead_id' => $to->id]);

        expect(privatescanSalesStage($from))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id())
            ->and(privatescanSalesStage($to))->toBe(PipelineStage::SALES_IN_BEHANDELING->id());
    });

    test('the direct stage update of the order status service is followed too', function () {
        $sales = privatescanSales();
        winOrder(openOrderFor($sales));

        // An order that has no stage yet: the service writes its first stage directly, past the observer.
        $orderId = DB::table('orders')->insertGetId([
            'title'             => 'Fictieve order',
            'order_number'      => 'F-770-1',
            'sales_lead_id'     => $sales->id,
            'pipeline_stage_id' => null,
            'combine_order'     => true,
            'is_business'       => false,
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id());

        app(OrderStatusService::class)->recalculateAndPersist(Order::findOrFail($orderId));

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id());
    });
});

describe('geen orders of ontbrekende gegevens', function () {
    test('a sales without orders keeps its status', function () {
        $sales = privatescanSales(['pipeline_stage_id' => PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND->id()]);

        app(DeriveSalesStageFromOrdersAction::class)->execute($sales->id, deriveContext());

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND->id())
            ->and(automaticSalesAudits($sales))->toHaveCount(0);
    });

    test('an order without (existing) sales causes no error and no change', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        $action = app(DeriveSalesStageFromOrdersAction::class);

        $action->dispatchFor(null, $order, null);
        $action->execute(SalesLead::max('id') + 1000, deriveContext($order->id));

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id())
            ->and(automaticSalesAudits($sales))->toHaveCount(0);
    });

    test('an order without a known stage counts as open', function () {
        $sales = privatescanSales();
        $unknown = openOrderFor($sales);
        DB::table('orders')->where('id', $unknown->id)->update(['pipeline_stage_id' => null]);

        winOrder(openOrderFor($sales));

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id());
    });

    test('the lead department applies when the sales has none', function () {
        $lead = Lead::factory()->create(['department_id' => salesFollowsOrdersDepartment(Departments::PRIVATESCAN)->id]);
        $sales = privatescanSales(['department_id' => null, 'lead_id' => $lead->id]);

        winOrder(openOrderFor($sales));

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id());
    });

    test('an undetermined department is not treated as PrivateScan', function () {
        $sales = privatescanSales(['department_id' => null, 'lead_id' => null]);

        winOrder(openOrderFor($sales));

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id());
    });

    test('a user in several departments does not change the scope', function () {
        $user = makeUser();
        $user->groups()->sync(Group::whereIn('department_id', Department::pluck('id'))->pluck('id'));
        $this->actingAs($user, 'user');

        $hernia = SalesLead::factory()->create([
            'department_id'     => salesFollowsOrdersDepartment(Departments::HERNIA)->id,
            'pipeline_stage_id' => PipelineStage::SALES_ORDER_PREVENTIE_HERNIA->id(),
        ]);
        $privatescan = privatescanSales();

        winOrder(openOrderFor($hernia, PipelineStage::ORDER_VOORBEREIDEN_HERNIA));
        winOrder(openOrderFor($privatescan));

        expect(privatescanSalesStage($hernia))->toBe(PipelineStage::SALES_ORDER_PREVENTIE_HERNIA->id())
            ->and(privatescanSalesStage($privatescan))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id());
    });
});

describe('Herniapoli en automatische taken', function () {
    test('Herniapoli sales do not follow their orders', function () {
        $sales = SalesLead::factory()->create([
            'department_id'     => salesFollowsOrdersDepartment(Departments::HERNIA)->id,
            'pipeline_stage_id' => PipelineStage::SALES_ORDER_PREVENTIE_HERNIA->id(),
        ]);
        $order = openOrderFor($sales, PipelineStage::ORDER_VOORBEREIDEN_HERNIA);

        $order->update(['pipeline_stage_id' => PipelineStage::ORDER_GEWONNEN_HERNIA->id(), 'closed_at' => now()]);

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_ORDER_PREVENTIE_HERNIA->id())
            ->and(automaticSalesAudits($sales))->toHaveCount(0);
    });

    test('an active Sales workflow creates no tasks on PrivateScan sales', function () {
        salesTaskWorkflow();

        $sales = privatescanSales();
        $order = openOrderFor($sales);
        winOrder($order);
        $order->update(['pipeline_stage_id' => PipelineStage::ORDER_CONFIRM->id(), 'closed_at' => null]);
        $sales->refresh()->update(['description' => 'Fictief gewijzigd']);

        expect(Activity::where('sales_lead_id', $sales->id)->where('type', '!=', ActivityType::SYSTEM->value)->count())->toBe(0)
            ->and(automaticSalesAudits($sales))->toHaveCount(2);
    });

    test('the same workflow keeps creating tasks on Herniapoli sales', function () {
        salesTaskWorkflow();

        $sales = SalesLead::factory()->create([
            'department_id'     => salesFollowsOrdersDepartment(Departments::HERNIA)->id,
            'pipeline_stage_id' => PipelineStage::SALES_ORDER_PREVENTIE_HERNIA->id(),
        ]);

        expect(Activity::where('sales_lead_id', $sales->id)->where('type', ActivityType::TASK->value)->count())->toBe(1);
    });

    test('manual activities and existing tasks on PrivateScan sales are kept', function () {
        $sales = privatescanSales();
        $existing = Activity::create(['title' => 'Bestaande fictieve taak', 'type' => ActivityType::TASK, 'sales_lead_id' => $sales->id, 'is_done' => 0]);

        winOrder(openOrderFor($sales));

        expect(Activity::whereKey($existing->id)->exists())->toBeTrue();
    });
});

describe('geen opruimactie', function () {
    test('automatic lost leaves orders and their data untouched', function () {
        $sales = privatescanSales();
        $first = openOrderFor($sales);
        $second = openOrderFor($sales);
        loseOrder($first);
        $firstBefore = $first->fresh()->only(['pipeline_stage_id', 'lost_reason', 'closed_at']);

        loseOrder($second);

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND->id())
            ->and($first->fresh()->only(['pipeline_stage_id', 'lost_reason', 'closed_at']))->toEqual($firstBefore)
            ->and(Order::where('sales_lead_id', $sales->id)->count())->toBe(2);
    });

    test('a manual sales lost still runs the existing clean-up', function () {
        $this->mock(SalesToLostAction::class)->shouldReceive('execute')->once();

        $sales = privatescanSales();
        $sales->update(['pipeline_stage_id' => PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND->id(), 'lost_reason' => 'fictieve_reden']);
    });
});

describe('herhaalbaar, gelijktijdig en transacties', function () {
    test('processing the same change again changes nothing and writes no second record', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        winOrder($order);

        app(DeriveSalesStageFromOrdersAction::class)->execute($sales->id, deriveContext($order->id));
        $order->update(['pipeline_stage_id' => PipelineStage::ORDER_GEWONNEN->id()]);

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id())
            ->and(automaticSalesAudits($sales))->toHaveCount(1)
            ->and(Activity::where('sales_lead_id', $sales->id)->where('title', 'Status gewijzigd')->count())->toBe(1);
    });

    test('closing the last two orders in one transaction ends in the status of all saved orders', function () {
        $sales = privatescanSales();
        $first = openOrderFor($sales);
        $second = openOrderFor($sales);

        DB::transaction(function () use ($first, $second) {
            loseOrder($first);
            winOrder($second);
        });

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id())
            ->and(automaticSalesAudits($sales))->toHaveCount(1);
    });

    test('a rolled back order change leaves no sales change or audit record', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);

        try {
            DB::transaction(function () use ($order) {
                winOrder($order);

                throw new RuntimeException('fictieve fout');
            });
        } catch (RuntimeException) {
        }

        expect($order->fresh()->pipeline_stage_id)->toBe(PipelineStage::ORDER_CONFIRM->id())
            ->and(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id())
            ->and(automaticSalesAudits($sales))->toHaveCount(0);
    });
});

describe('historie', function () {
    test('an automatic transition by an employee writes exactly one traceable audit record', function () {
        $employee = makeUser();
        $this->actingAs($employee, 'user');
        $sales = privatescanSales();
        $order = openOrderFor($sales);

        winOrder($order);

        $records = automaticSalesAudits($sales);
        expect($records)->toHaveCount(1)
            ->and(Activity::where('sales_lead_id', $sales->id)->where('title', 'Status gewijzigd')->count())->toBe(1);

        $record = $records->first();
        expect($record->type)->toBe(ActivityType::SYSTEM)
            ->and($record->user_id)->toBe($employee->id)
            ->and($record->additional['automatic'])->toBeTrue()
            ->and($record->additional['actor'])->toBe(['type' => 'user', 'id' => $employee->id, 'name' => $employee->name])
            ->and($record->additional['sales_lead_id'])->toBe($sales->id)
            ->and($record->additional['order']['id'])->toBe($order->id)
            ->and($record->additional['link'])->toBe(route('admin.orders.view', $order->id))
            ->and($record->additional['link_label'])->toContain('Automatisch')
            ->and($record->additional['order']['stage_id_new'])->toBe(PipelineStage::ORDER_GEWONNEN->id())
            ->and($record->additional['old']['value'])->toBe(PipelineStage::SALES_IN_BEHANDELING->id())
            ->and($record->additional['new']['value'])->toBe(PipelineStage::SALES_MET_SUCCES_AFGEROND->id())
            ->and($record->additional['occurred_at'])->toEndWith('+00:00')
            ->and($record->additional['correlation_id'])->not->toBeEmpty();
    });

    test('without an employee the record names an explicit system actor, never a fallback user', function () {
        $sales = privatescanSales();

        winOrder(openOrderFor($sales));

        $record = automaticSalesAudits($sales)->first();
        expect($record->user_id)->toBeNull()
            ->and($record->additional['actor']['type'])->toBe('system')
            ->and($record->additional['actor']['id'])->toBeNull()
            ->and($record->additional['actor']['name'])->not->toBeEmpty();
    });

    test('the audit record cannot be changed, deleted or forged', function () {
        $sales = privatescanSales();
        winOrder(openOrderFor($sales));
        $record = automaticSalesAudits($sales)->first();

        expect(fn () => $record->update(['title' => 'Vervalst']))->toThrow(Exception::class)
            ->and(fn () => $record->update(['user_id' => null, 'is_done' => 0]))->toThrow(Exception::class)
            ->and(fn () => $record->delete())->toThrow(Exception::class)
            ->and(fn () => Activity::create([
                'title'         => 'Status gewijzigd',
                'type'          => ActivityType::SYSTEM,
                'sales_lead_id' => $sales->id,
                'additional'    => ['audit' => Activity::AUDIT_SALES_AUTO_STAGE],
            ]))->toThrow(Exception::class);

        $this->actingAs(getDefaultAdmin(), 'user')
            ->putJson(route('admin.activities.update', $record->id), ['title' => 'Vervalst'])
            ->assertForbidden();
        $this->deleteJson(route('admin.activities.delete', $record->id))->assertForbidden();

        expect(automaticSalesAudits($sales))->toHaveCount(1)
            ->and($record->fresh()->title)->toBe('Status gewijzigd');
    });

    test('history is kept when the sales is removed via the delete action', function () {
        $this->actingAs(getDefaultAdmin(), 'user');
        $sales = privatescanSales();
        winOrder(openOrderFor($sales));

        $this->deleteJson(route('admin.sales-leads.delete', $sales->id), ['lost_reason' => 'fictieve_reden'])->assertOk();

        expect(automaticSalesAudits($sales))->toHaveCount(1);
    });
});

describe('rechten', function () {
    test('without Sales right the menu, overview, detail and data routes are refused', function () {
        $sales = privatescanSales();
        $this->actingAs(userWithRolePermissions(['dashboard', 'orders', 'orders.view', 'orders.edit']), 'user');

        $menuKeys = (new Menu)->getItems(Menu::ADMIN)->map(fn ($item) => $item->getKey())->all();
        expect($menuKeys)->not->toContain('sales-leads');

        $this->get(route('admin.sales-leads.index'))->assertUnauthorized();
        $this->getJson(route('admin.sales-leads.get'))->assertUnauthorized();
        $this->get(route('admin.sales-leads.view', $sales->id))->assertUnauthorized();
        $this->getJson(route('admin.sales-leads.search', ['search' => 'name:x;', 'searchFields' => 'name:like;']))->assertForbidden();
    });

    test('with Sales right the overview, detail and search remain usable', function () {
        $sales = privatescanSales();
        $this->actingAs(userWithRolePermissions(['dashboard', 'sales-leads', 'sales-leads.view']), 'user');

        $menuKeys = (new Menu)->getItems(Menu::ADMIN)->map(fn ($item) => $item->getKey())->all();
        expect($menuKeys)->toContain('sales-leads');

        $this->get(route('admin.sales-leads.index'))->assertOk();
        $this->get(route('admin.sales-leads.view', $sales->id))->assertOk();
        $this->getJson(route('admin.sales-leads.search', ['search' => 'name:x;', 'searchFields' => 'name:like;']))->assertOk();
    });

    test('an order creator without Sales right can still pick the sales of a new order', function () {
        $this->actingAs(userWithRolePermissions(['dashboard', 'orders', 'orders.create']), 'user');

        $this->getJson(route('admin.sales-leads.search', ['search' => 'name:x;', 'searchFields' => 'name:like;']))->assertOk();
    });

    test('order handling without Sales right updates the sales and shows no Sales link', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        $employee = userWithRolePermissions(['dashboard', 'orders', 'orders.view', 'orders.edit']);
        $this->actingAs($employee, 'user');

        $this->putJson(route('admin.orders.stage.update', $order->id), [
            'lead_pipeline_stage_id' => PipelineStage::ORDER_VERLOREN->id(),
            'lost_reason'            => 'fictieve_reden',
            'closed_at'              => now()->format('d-m-Y'),
        ])->assertOk();

        expect(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_NIET_SUCCESVOL_AFGEROND->id())
            ->and(automaticSalesAudits($sales)->first()->additional['actor']['id'])->toBe($employee->id);

        foreach (['admin.orders.view', 'admin.orders.edit'] as $route) {
            $this->get(route($route, $order->id))->assertOk()->assertDontSee(route('admin.sales-leads.view', $sales->id));
        }
    });

    test('without order edit right the stage change is refused and nothing changes', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        $this->actingAs(userWithRolePermissions(['dashboard', 'orders', 'orders.view']), 'user');

        $this->putJson(route('admin.orders.stage.update', $order->id), [
            'lead_pipeline_stage_id' => PipelineStage::ORDER_GEWONNEN->id(),
            'closed_at'              => now()->format('d-m-Y'),
        ])->assertUnauthorized();

        expect($order->fresh()->pipeline_stage_id)->toBe(PipelineStage::ORDER_CONFIRM->id())
            ->and(privatescanSalesStage($sales))->toBe(PipelineStage::SALES_IN_BEHANDELING->id());
    });

    test('the order view links to the sales for users with Sales right', function () {
        $sales = privatescanSales();
        $order = openOrderFor($sales);
        $this->actingAs(userWithRolePermissions(['dashboard', 'orders', 'orders.view', 'sales-leads', 'sales-leads.view']), 'user');

        $this->get(route('admin.orders.view', $order->id))
            ->assertOk()
            ->assertSee(route('admin.sales-leads.view', $sales->id));
    });
});

/**
 * @return array{order_id: int, order_number: string, order_stage_id_old: int|null, order_stage_id_new: int|null, actor: array{type: string, id: int|null, name: string}, channel: string, correlation_id: string}
 */
function deriveContext(int $orderId = 0): array
{
    return [
        'order_id'           => $orderId,
        'order_number'       => 'F-770',
        'order_stage_id_old' => null,
        'order_stage_id_new' => null,
        'actor'              => ['type' => 'system', 'id' => null, 'name' => 'test'],
        'channel'            => 'console',
        'correlation_id'     => 'test',
    ];
}
