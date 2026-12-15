<?php

use App\Models\Order;
use App\Services\Insurance\InsuranceAuditLogger;
use Database\Seeders\TestSeeder;
use Illuminate\Testing\TestResponse;
use Webkul\Activity\Models\Activity;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\Lead\Models\Lead;
use Webkul\User\Models\Role;

beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);
    $this->seed(TestSeeder::class);
    $this->admin = getDefaultAdmin();
    $this->actingAs($this->admin, 'user');
});

function auditLog(array $filters = []): TestResponse
{
    return test()->getJson(
        route('admin.settings.audit_log.index', ['filters' => $filters]),
        ['X-Requested-With' => 'XMLHttpRequest'],
    )->assertOk();
}

function systemActivity(array $attributes): Activity
{
    return Activity::create(['type' => 'system', 'title' => 'Status gewijzigd', 'is_done' => 1, ...$attributes]);
}

test('the logboek lists system activities of every entity and the restricted audits, but no other activities', function () {
    $onLead = systemActivity(['lead_id' => Lead::factory()->create()->id]);
    $onOrder = systemActivity(['order_id' => Order::factory()->create()->id]);
    $insurance = app(InsuranceAuditLogger::class)->record(InsuranceAuditLogger::ACTION_UPDATED, InsuranceAuditLogger::SUBJECT_INSURER, 7, ['name']);
    $note = Activity::create(['type' => 'note', 'title' => 'Gewone notitie', 'lead_id' => $onLead->lead_id]);

    $ids = getDatagridIds(auditLog());

    expect($ids)->toContain($onLead->id, $onOrder->id, $insurance->id)
        ->and($ids)->not->toContain($note->id);

    $orderRow = collect(auditLog()->json('records'))->firstWhere('id', $onOrder->id);
    expect($orderRow['entity_type'])->toBe('Order')
        ->and($orderRow['entity_id'])->toContain(route('admin.orders.view', $onOrder->order_id));
});

test('the logboek filters on entity type, entity id, kind and user', function () {
    $lead = Lead::factory()->create();
    $order = Order::factory()->create();
    $other = makeUser();

    $onLead = systemActivity(['lead_id' => $lead->id, 'user_id' => $other->id]);
    $onOrder = systemActivity(['order_id' => $order->id]);
    $insurer = app(InsuranceAuditLogger::class)->record(InsuranceAuditLogger::ACTION_UPDATED, InsuranceAuditLogger::SUBJECT_INSURER, 7, ['name']);

    expect(getDatagridIds(auditLog(['entity_type' => ['order']])))->toContain($onOrder->id)->not->toContain($onLead->id, $insurer->id)
        ->and(getDatagridIds(auditLog(['entity_type' => ['health_insurer']])))->toContain($insurer->id)->not->toContain($onOrder->id)
        ->and(getDatagridIds(auditLog(['entity_id' => [(string) $lead->id], 'entity_type' => ['lead']])))->toContain($onLead->id)->not->toContain($onOrder->id, $insurer->id)
        ->and(getDatagridIds(auditLog(['audit' => ['insurance']])))->toContain($insurer->id)->not->toContain($onLead->id, $onOrder->id)
        ->and(getDatagridIds(auditLog(['audit' => ['log']])))->toContain($onLead->id, $onOrder->id)->not->toContain($insurer->id)
        ->and(getDatagridIds(auditLog(['user_name' => [(string) $other->id]])))->toBe([$onLead->id]);
});

test('the logboek filters on period and shows the newest first', function () {
    $this->travelTo(now()->subDays(10));
    $old = systemActivity(['title' => 'Oud']);
    $this->travelBack();
    $new = systemActivity(['title' => 'Nieuw']);

    $from = now()->subDays(2)->format('Y-m-d');
    $to = now()->addDay()->format('Y-m-d');

    $ids = getDatagridIds(auditLog());

    expect(array_search($new->id, $ids))->toBeLessThan(array_search($old->id, $ids))
        ->and(getDatagridIds(auditLog(['created_at' => [[$from, $to]]])))->toContain($new->id)->not->toContain($old->id);
});

test('only global admins see the logboek, in the menu and in the configuration', function () {
    $menuKeys = function ($items = null) use (&$menuKeys): array {
        return collect($items ?? menu()->getItems('admin'))->flatMap(fn ($item) => [$item->getKey(), ...$menuKeys($item->getChildren())])->all();
    };
    $configKeys = fn () => system_config()->getItems()->flatMap(fn ($item) => $item->getChildren()->map->getKey())->all();

    expect($menuKeys())->toContain('settings.other_settings.audit_log')
        ->and($configKeys())->toContain('report.audit-log');

    // The configuration card opens the logboek itself, not an empty settings page.
    $this->get(route('admin.configuration.index'))->assertOk()->assertSee('href="'.route('admin.settings.audit_log.index').'"', false);

    $role = Role::create(['name' => 'Beheer', 'permission_type' => 'custom', 'permissions' => ['settings', 'settings.other_settings', 'configuration']]);
    $this->actingAs(makeUser(['role_id' => $role->id, 'view_permission' => 'global']), 'user');
    app()->forgetInstance('system_config');

    $this->get(route('admin.settings.audit_log.index'))->assertForbidden();
    expect($configKeys())->not->toContain('report.audit-log');
});
