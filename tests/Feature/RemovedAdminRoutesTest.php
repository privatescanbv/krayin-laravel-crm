<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Webkul\Installer\Http\Middleware\CanInstall;
use Webkul\User\Models\Role;
use Webkul\User\Models\User;

/**
 * Routes removed because nothing in the application called them (tickets/maintenance/01).
 * Their old URLs must give a clean 404 (or 405/302 where another route owns the same path), never a 500.
 */
beforeEach(function () {
    test()->withoutMiddleware(CanInstall::class);

    $role = Role::factory()->create([
        'name'            => 'Administrator',
        'permission_type' => 'all',
        'permissions'     => null,
    ]);

    $this->actingAs(User::factory()->create([
        'status'          => 1,
        'role_id'         => $role->id,
        'view_permission' => 'global',
    ]), 'user');
});

test('the removed route names no longer exist', function (string $routeName) {
    expect(Route::has($routeName))->toBeFalse();
})->with([
    'admin.activities.views',
    'admin.anamnesis.gvl-form.status',
    'admin.configuration.search',
    'admin.configuration.download',
    'admin.contacts.persons.match_breakdown',
    'admin.contacts.persons.sync_lead_to_person',
    'admin.contacts.persons.sync_lead_to_person_update',
    'admin.demo.entity-selector',
    'admin.leads.kanban.look_up',
    'admin.order_items.create',
    'admin.orders.confirmation.templates',
    'admin.planning.order_item.availability',
    'admin.planning.order_item.book',
    'admin.clinic_departments.bulk_delete',
    'admin.settings.document_types.bulk_delete',
    'admin.settings.product_types.bulk_delete',
    'admin.settings.resource_types.bulk_delete',
    'admin.settings.document_types.search',
]);

test('the removed views no longer exist', function (string $view) {
    expect(view()->exists($view))->toBeFalse();
})->with([
    'admin::activities.view',
    'admin::activities.datagrid.is-done',
    'admin::activities.partials.task-comments',
    'admin::contacts.persons.edit-with-lead',
    'admin::dashboard.index.over-all',
    'admin::dashboard.index.revenue',
    'admin::emails.users.forget-password',
    'admin::leads.common.contact',
    'admin::orders.index',
    'admin::products.view.attributes',
    'admin::products.view.inventory',
    'admin::quotes.create',
    'admin::quotes.edit',
    'admin::sessions.keycloak-logout',
    'admin::settings.marketing.campaigns.index',
    'admin::components.example',
    'admin::components.email-combobox',
    'admin::components.charts.line',
    'admin::components.media.videos',
    'admin::components.tabs.index',
    'admin::components.tabs.item',
    'admin::components.layouts.tabs',
    'admin::components.product-lookup.index',
    'admin::components.activities.status-bar',
    'admin::components.datagrid.export.temp',
    'adminc.anamnesis.diagnosis-forms-list',
    'adminc.clinics.partials.attributes',
    'adminc.clinics.partials.audit-trail',
    'adminc.components.entity-source-link',
    'adminc.components.lead-link',
    'adminc.components.lookup',
    'adminc.components.entity-selector-demo',
]);

test('the routes the screens use are still there', function (string $routeName) {
    expect(Route::has($routeName))->toBeTrue();
})->with([
    'admin.leads.sync-lead-to-person',
    'admin.leads.sync-lead-to-person-update',
    'admin.planning.monitor.order_item.book',
    'admin.planning.monitor.order.availability',
    'admin.clinic_departments.delete',
    'admin.settings.document_types.delete',
    'admin.settings.product_types.delete',
    'admin.settings.resource_types.delete',
    'admin.order_items.store',
    'admin.order_items.bulk_delete',
]);

test('an old url gives the expected status and no server error', function (string $method, string $uri, int $status) {
    $response = $this->json($method, $uri);

    expect($response->getStatusCode())->toBe($status);
})->with([
    'activities views'              => ['GET', '/admin/activities/views', 404],
    'gvl form status'               => ['GET', '/admin/leads/1/gvl-form/1/status', 404],
    'configuration download'        => ['GET', '/admin/configuration/general/general/bestand.pdf', 404],
    'person match breakdown'        => ['GET', '/admin/contacts/persons/match-breakdown/1/1', 404],
    'person sync lead (get)'        => ['GET', '/admin/contacts/persons/sync-lead-to-person/1/1', 404],
    'person sync lead (post)'       => ['POST', '/admin/contacts/persons/sync-lead-to-person/1/1', 404],
    'entity selector demo'          => ['GET', '/admin/demo/entity-selector', 404],
    'lead kanban look-up'           => ['GET', '/admin/leads/kanban/look-up', 404],
    'order confirmation templates'  => ['GET', '/admin/orders/confirmation/templates', 404],
    'order item availability'       => ['GET', '/admin/planning/order-item/1/availability', 404],
    'order item book'               => ['POST', '/admin/planning/order-item/1/book', 404],
    'document types search'         => ['GET', '/admin/settings/document-types/search', 404],
    'clinic departments bulk'       => ['DELETE', '/admin/settings/clinic-departments', 405],
    'document types bulk'           => ['DELETE', '/admin/settings/document-types', 405],
    'product types bulk'            => ['DELETE', '/admin/settings/product-types', 405],
    'resource types bulk'           => ['DELETE', '/admin/settings/resource-types', 405],
    'order item create form'        => ['GET', '/admin/order-items/create', 405],
]);

test('the old configuration search url falls through to the settings page', function () {
    $this->get('/admin/configuration/search')->assertRedirect(route('admin.settings.index'));
});
