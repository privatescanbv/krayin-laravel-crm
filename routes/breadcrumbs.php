<?php

use App\Enums\PipelineType;
use App\Services\PipelineCookieService;
use Diglactic\Breadcrumbs\Breadcrumbs;
use Diglactic\Breadcrumbs\Generator as BreadcrumbTrail;
use Webkul\Email\Enums\EmailFolderEnum;

// Dashboard
Breadcrumbs::for('dashboard', function (BreadcrumbTrail $trail) {
    $trail->push(trans('admin::app.layouts.dashboard'), route('admin.dashboard.index'));
});

// Werkbakken (Operational dashboard)
Breadcrumbs::for('operational-dashboard', function (BreadcrumbTrail $trail) {
    $trail->push('Werkbakken', route('admin.operational-dashboard.index'));
});

// Leads
Breadcrumbs::for('leads', function (BreadcrumbTrail $trail) {
    // Get last selected pipeline from cookie to preserve selection
    $pipelineCookieService = app(PipelineCookieService::class);
    $lastPipelineId = $pipelineCookieService->getLastSelectedPipelineId(PipelineType::LEAD);

    $routeParams = [];
    if ($lastPipelineId) {
        $routeParams['pipeline_id'] = $lastPipelineId;
    }

    $trail->push(trans('admin::app.layouts.leads'), route('admin.leads.index', $routeParams));
});

// Leads > Create
Breadcrumbs::for('leads.create', function (BreadcrumbTrail $trail) {
    $trail->parent('leads');
    $trail->push(trans('admin::app.leads.create.title'), route('admin.leads.create'));
});

// Leads Edit
Breadcrumbs::for('leads.edit', function (BreadcrumbTrail $trail, $lead) {
    $trail->parent('leads');
    $trail->push(trans('admin::app.leads.edit.title'), route('admin.leads.edit', $lead->id));
});

// Leads > Title
Breadcrumbs::for('leads.view', function (BreadcrumbTrail $trail, $lead) {
    $trail->parent('leads');
    $trail->push('#'.$lead->id, route('admin.leads.view', $lead->id));
});

// Leads > Sync Lead to Person
Breadcrumbs::for('leads.sync_lead_to_person', function (BreadcrumbTrail $trail, $lead) {
    $trail->parent('leads.view', $lead);
    $trail->push('Gegevens overnemen', route('admin.leads.sync-lead-to-person', ['leadId' => $lead->id, 'personId' => request()->route('personId')]));
});
// Mail
Breadcrumbs::for('mail', function (BreadcrumbTrail $trail) {
    $trail->push('E-mail', route('admin.mail.index', ['route' => EmailFolderEnum::INBOX->value]));
});

// Mail > [Compose | Inbox | Outbox | Draft | Sent | Trash]
Breadcrumbs::for('mail.route', function (BreadcrumbTrail $trail, $route) {
    $trail->parent('mail');
    $trail->push('', route('admin.mail.index', ['route' => $route]));
});

// Mail > [Inbox | Outbox | Draft | Sent | Trash] > Title
Breadcrumbs::for('mail.route.view', function (BreadcrumbTrail $trail, $route, $email) {
    $trail->parent('mail.route', $route);
    // Volledige parent chain
    foreach ($email->getThreadChain() as $threadEmail) {
        $trail->push(
            $threadEmail->subject ?? '(geen onderwerp)',
            route('admin.mail.view', [
                'route' => $route,
                'id'    => $threadEmail->id,
            ])
        );
    }
});

// Activities
Breadcrumbs::for('activities', function (BreadcrumbTrail $trail) {
    $trail->push(trans('admin::app.layouts.activities'), route('admin.activities.index'));
});

// activities > Edit Activity
Breadcrumbs::for('activities.edit', function (BreadcrumbTrail $trail, $activity) {
    $trail->parent('activities');
    $trail->push(trans('admin::app.activities.edit.title'), route('admin.activities.edit', $activity->id));
});

// activities > View Activity
Breadcrumbs::for('activities.view', function (BreadcrumbTrail $trail, $activity) {
    $trail->parent('activities');
    $trail->push('#'.$activity->id, route('admin.activities.view', $activity->id));
});

// Contacts
Breadcrumbs::for('contacts', function (BreadcrumbTrail $trail) {
    $trail->push(trans('admin::app.layouts.contacts'), route('admin.contacts.persons.index'));
});

// Contacts > Persons
Breadcrumbs::for('contacts.persons', function (BreadcrumbTrail $trail) {
    $trail->parent('contacts');
    $trail->push(trans('admin::app.layouts.persons'), route('admin.contacts.persons.index'));
});

// Contacts > Persons > Create
Breadcrumbs::for('contacts.persons.create', function (BreadcrumbTrail $trail) {
    $trail->parent('contacts.persons');
    $trail->push(trans('admin::app.contacts.persons.create.title'), route('admin.contacts.persons.create'));
});

// Contacts > Persons > Edit
Breadcrumbs::for('contacts.persons.edit', function (BreadcrumbTrail $trail, $person) {
    $trail->parent('contacts.persons');
    $trail->push(trans('admin::app.contacts.persons.edit.title'), route('admin.contacts.persons.edit', $person->id));
});

// Contacts > Persons > View
Breadcrumbs::for('contacts.persons.view', function (BreadcrumbTrail $trail, $person) {
    $trail->parent('contacts.persons');
    $trail->push('#'.$person->id, route('admin.contacts.persons.view', $person->id));
});

// Removed: contacts.persons.edit_with_lead (replaced by admin.leads.sync-lead-to-person)

// Contacts > Organizations
Breadcrumbs::for('contacts.organizations', function (BreadcrumbTrail $trail) {
    $trail->parent('contacts');
    $trail->push(trans('admin::app.layouts.organizations'), route('admin.contacts.organizations.index'));
});

// Contacts > Organizations > Create
Breadcrumbs::for('contacts.organizations.create', function (BreadcrumbTrail $trail) {
    $trail->parent('contacts.organizations');
    $trail->push(trans('admin::app.contacts.organizations.create.title'), route('admin.contacts.organizations.create'));
});

// Contacts > Organizations > Edit
Breadcrumbs::for('contacts.organizations.edit', function (BreadcrumbTrail $trail, $organization) {
    $trail->parent('contacts.organizations');
    $trail->push(trans('admin::app.contacts.organizations.edit.title'), route('admin.contacts.organizations.edit', $organization->id));
});

// Contacts > Organizations > View
Breadcrumbs::for('contacts.organizations.view', function (BreadcrumbTrail $trail, $organization) {
    $trail->parent('contacts.organizations');
    $trail->push(
        $organization->name ?? trans('admin::app.contacts.organizations.view.title'),
        route('admin.contacts.organizations.view', $organization->id)
    );
});

// Products group
Breadcrumbs::for('productgroups', function (BreadcrumbTrail $trail) {
    $trail->parent('products');
    $trail->push(trans('admin::app.layouts.products'), route('admin.productgroups.index'));
});
// productgroups > Create Product
Breadcrumbs::for('productgroups.create', function (BreadcrumbTrail $trail) {
    $trail->parent('productgroups');
    $trail->push(trans('admin::app.products.create.title'), route('admin.productgroups.create'));
});
// productgroups > View Product
Breadcrumbs::for('productgroups.view', function (BreadcrumbTrail $trail, $product) {
    $trail->parent('productgroups');
    $trail->push('#'.$product->id, route('admin.productgroups.view', $product->id));
});
// productgroups > Edit Product
Breadcrumbs::for('productgroups.edit', function (BreadcrumbTrail $trail, $product) {
    $trail->parent('productgroups');
    $trail->push(trans('admin::app.products.edit.title'), route('admin.productgroups.edit', $product->id));
});

// Products
Breadcrumbs::for('products', function (BreadcrumbTrail $trail) {
    $trail->push(trans('admin::app.layouts.products'), route('admin.products.index'));
});

// Products > Create Product
Breadcrumbs::for('products.create', function (BreadcrumbTrail $trail) {
    $trail->parent('products');
    $trail->push(trans('admin::app.products.create.title'), route('admin.products.create'));
});

// Products > Edit Product
Breadcrumbs::for('products.edit', function (BreadcrumbTrail $trail, $product) {
    $trail->parent('products');
    $trail->push(trans('admin::app.products.edit.title'), route('admin.products.edit', $product->id));
});

// Orders (top-level)
Breadcrumbs::for('orders', function (BreadcrumbTrail $trail) {
    $trail->push('Orders', route('admin.orders.index'));
});

// Orders > Create
Breadcrumbs::for('orders.create', function (BreadcrumbTrail $trail) {
    $trail->parent('orders');
    $trail->push('Order aanmaken', route('admin.orders.create'));
});

// Orders > View (zonder Dashboard)
Breadcrumbs::for('orders.view', function (BreadcrumbTrail $trail, $order) {
    $trail->push('Orders', route('admin.orders.index'));
    if ($order->salesLead && bouncer()->hasPermission('sales-leads.view')) {
        $trail->push($order->salesLead->name, route('admin.sales-leads.view', $order->salesLead->id));
    }
    $trail->push($order->order_number, route('admin.orders.view', $order->id));
});

// Orders > Edit
Breadcrumbs::for('orders.edit', function (BreadcrumbTrail $trail, $order) {
    $trail->parent('orders');
    if ($order->salesLead && bouncer()->hasPermission('sales-leads.view')) {
        $trail->push($order->salesLead->name, route('admin.sales-leads.view', $order->salesLead->id));
    }
    $trail->push('Order bewerken', route('admin.orders.edit', $order->id));
});

// Orders > AFB Send
Breadcrumbs::for('orders.afb-send', function (BreadcrumbTrail $trail, $order) {
    $trail->parent('orders');
    if ($order->salesLead && bouncer()->hasPermission('sales-leads.view')) {
        $trail->push($order->salesLead->name, route('admin.sales-leads.view', $order->salesLead->id));
    }
    $trail->push('Order bewerken', route('admin.orders.edit', $order->id));
    $trail->push('AFB handmatig verzenden', route('admin.orders.afb_send', $order->id));
});

// Orders > Confirm
Breadcrumbs::for('orders.confirm', function (BreadcrumbTrail $trail, $order) {
    $trail->parent('orders');
    if ($order->salesLead && bouncer()->hasPermission('sales-leads.view')) {
        $trail->push($order->salesLead->name, route('admin.sales-leads.view', $order->salesLead->id));
    }
    $trail->push('Order bewerken', route('admin.orders.edit', $order->id));
    $trail->push('Afspraak bevestigen', route('admin.orders.confirm', $order->id));
});

// Settings
Breadcrumbs::for('settings', function (BreadcrumbTrail $trail) {
    $trail->push(trans('admin::app.layouts.settings'), route('admin.settings.index'));
});

// Settings > Groups
Breadcrumbs::for('settings.groups', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.groups'), route('admin.settings.groups.index'));
});

// Settings > Clinics
Breadcrumbs::for('settings.clinics', function (BreadcrumbTrail $trail) {
    $trail->push(trans('admin::app.layouts.clinics'), route('admin.clinics.index'));
});

// Settings > Clinics > Create
Breadcrumbs::for('settings.clinics.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.clinics');
    $trail->push('', route('admin.clinics.create'));
});

// Settings > Clinics > Edit
Breadcrumbs::for('settings.clinics.edit', function (BreadcrumbTrail $trail, $clinic) {
    $trail->parent('settings.clinics');
    $trail->push('', route('admin.clinics.edit', $clinic->id));
});

// Settings > Clinics > View
Breadcrumbs::for('settings.clinics.view', function (BreadcrumbTrail $trail, $clinic) {
    $trail->parent('settings.clinics');
    $trail->push($clinic->name, route('admin.clinics.view', $clinic->id));
});

// Settings > Import Runs
Breadcrumbs::for('settings.import-runs', function (BreadcrumbTrail $trail) {
    $trail->parent('configuration');
    $trail->push('Import Runs', route('admin.settings.import-runs.index'));
});

// Settings > Import Runs > View
Breadcrumbs::for('settings.import-runs.view', function (BreadcrumbTrail $trail, $importRun) {
    $trail->parent('settings.import-runs');
    $trail->push('#'.$importRun->id, route('admin.settings.import-runs.view', $importRun->id));
});

// Settings > Import Logs
Breadcrumbs::for('settings.import-logs', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push('Import Logs', route('admin.settings.import-logs.index'));
});

// Settings > Import Logs > View
Breadcrumbs::for('settings.import-logs.view', function (BreadcrumbTrail $trail, $importLog) {
    $trail->parent('settings.import-logs');
    $trail->push('#'.$importLog->id, route('admin.settings.import-logs.view', $importLog->id));
});

// Settings > Partner Products
Breadcrumbs::for('partner_products', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.clinics');
    $trail->push(trans('admin::app.layouts.partner_products'), route('admin.partner_products.index'));
});

// Settings > Partner Products > Create
Breadcrumbs::for('partner_products.create', function (BreadcrumbTrail $trail) {
    $trail->parent('partner_products');
    $trail->push(trans('admin::app.partner_products.index.create.title'), route('admin.partner_products.create'));
});

// Settings > Partner Products > Edit
Breadcrumbs::for('partner_products.edit', function (BreadcrumbTrail $trail, $entity) {
    $trail->parent('partner_products');
    $trail->push(trans('admin::app.partner_products.index.edit.title'), route('admin.partner_products.edit', $entity->id));
});

// Groups > Create Group
Breadcrumbs::for('settings.groups.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.groups');
    $trail->push(trans('admin::app.settings.groups.create-title'), route('admin.settings.groups.create'));
});

// Groups > Edit Group
Breadcrumbs::for('settings.groups.edit', function (BreadcrumbTrail $trail, $role) {
    $trail->parent('settings.groups');
    $trail->push(trans('admin::app.settings.groups.edit-title'), route('admin.settings.groups.edit', $role->id));
});

// Settings > Roles
Breadcrumbs::for('settings.roles', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.roles'), route('admin.settings.roles.index'));
});

// Roles > Create Role
Breadcrumbs::for('settings.roles.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.roles');
    $trail->push(trans('admin::app.settings.roles.create.title'), route('admin.settings.roles.create'));
});

// Roles > Edit Role
Breadcrumbs::for('settings.roles.edit', function (BreadcrumbTrail $trail, $role) {
    $trail->parent('settings.roles');
    $trail->push(trans('admin::app.settings.roles.edit.title'), route('admin.settings.roles.edit', $role->id));
});

// Settings > Users
Breadcrumbs::for('settings.users', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.users'), route('admin.settings.users.index'));
});

// Users > Create Role
Breadcrumbs::for('settings.users.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.users');
    $trail->push(trans('admin::app.settings.users.create-title'), route('admin.settings.users.create'));
});

// Users > View
Breadcrumbs::for('settings.users.view', function (BreadcrumbTrail $trail, $user) {
    $trail->parent('settings.users');
    $trail->push($user->name, route('admin.settings.users.view', $user->id));
});

// Users > Edit Role
Breadcrumbs::for('settings.users.edit', function (BreadcrumbTrail $trail, $user) {
    $trail->parent('settings.users');
    $trail->push(trans('admin::app.settings.users.edit-title'), route('admin.settings.users.edit', $user->id));
});

// Settings > Attributes
Breadcrumbs::for('settings.attributes', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.attributes'), route('admin.settings.attributes.index'));
});

// Attributes > Create Attribute
Breadcrumbs::for('settings.attributes.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.attributes');
    $trail->push(trans('admin::app.settings.attributes.create.title'), route('admin.settings.attributes.create'));
});

// Attributes > Edit Attribute
Breadcrumbs::for('settings.attributes.edit', function (BreadcrumbTrail $trail, $attribute) {
    $trail->parent('settings.attributes');
    $trail->push(trans('admin::app.settings.attributes.edit.title'), route('admin.settings.attributes.edit', $attribute->id));
});

// Settings > Pipelines
Breadcrumbs::for('settings.pipelines', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.pipelines'), route('admin.settings.pipelines.index'));
});

// Pipelines > Create Pipeline
Breadcrumbs::for('settings.pipelines.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.pipelines');
    $trail->push(trans('admin::app.settings.pipelines.create.title'), route('admin.settings.pipelines.create'));
});

// Pipelines > Edit Pipeline
Breadcrumbs::for('settings.pipelines.edit', function (BreadcrumbTrail $trail, $pipeline) {
    $trail->parent('settings.pipelines');
    $trail->push(trans('admin::app.settings.pipelines.edit.title'), route('admin.settings.pipelines.edit', $pipeline->id));
});

// Settings > Sources
Breadcrumbs::for('settings.sources', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.sources'), route('admin.settings.sources.index'));
});

// Sources > Edit Source
Breadcrumbs::for('settings.sources.edit', function (BreadcrumbTrail $trail, $source) {
    $trail->parent('settings.sources');
    $trail->push(trans('admin::app.settings.sources.edit-title'), route('admin.settings.sources.edit', $source->id));
});

// Settings > Types
Breadcrumbs::for('settings.types', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.types'), route('admin.settings.types.index'));
});

// Types > Edit Type
Breadcrumbs::for('settings.types.edit', function (BreadcrumbTrail $trail, $type) {
    $trail->parent('settings.types');
    $trail->push(trans('admin::app.settings.types.edit-title'), route('admin.settings.types.edit', $type->id));
});

// Settings > Email Templates
Breadcrumbs::for('settings.email_templates', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.settings.email-template.index.title'), route('admin.settings.email_templates.index'));
});

// Email Templates > Create Email Template
Breadcrumbs::for('settings.email_templates.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.email_templates');
    $trail->push(trans('admin::app.settings.email-template.create.title'), route('admin.settings.email_templates.create'));
});

// Email Templates > Edit Email Template
Breadcrumbs::for('settings.email_templates.edit', function (BreadcrumbTrail $trail, $emailTemplate) {
    $trail->parent('settings.email_templates');
    $trail->push(trans('admin::app.settings.email-template.edit.title'), route('admin.settings.email_templates.edit', $emailTemplate->id));
});

// Settings > Folders
Breadcrumbs::for('settings.folders', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.settings.folders.index.title'), route('admin.settings.folders.index'));
});

// Settings > Folders > Create Folder
Breadcrumbs::for('settings.folders.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.folders');
    $trail->push(trans('admin::app.settings.folders.create.title'), route('admin.settings.folders.create'));
});

// Settings > Folders > Edit Folder
Breadcrumbs::for('settings.folders.edit', function (BreadcrumbTrail $trail, $folder) {
    $trail->parent('settings.folders');
    $trail->push(trans('admin::app.settings.folders.edit.title'), route('admin.settings.folders.edit', $folder->id));
});

// Settings > Marketing Events
Breadcrumbs::for('settings.marketing.events', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.settings.marketing.events.index.title'), route('admin.settings.marketing.events.index'));
});

Breadcrumbs::for('settings.marketing.campaigns', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.settings.marketing.campaigns.index.title'), route('admin.settings.marketing.campaigns.index'));
});

Breadcrumbs::for('settings.marketing.campaigns.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.marketing.campaigns');
    $trail->push('', route('admin.settings.marketing.campaigns.create'));
});

Breadcrumbs::for('settings.marketing.campaigns.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.marketing.campaigns');
    $trail->push('', route('admin.settings.marketing.campaigns.create'));
});

// Settings > Workflows
Breadcrumbs::for('settings.workflows', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.workflows'), route('admin.settings.workflows.index'));
});

// Workflows > Create Workflow
Breadcrumbs::for('settings.workflows.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.workflows');
    $trail->push(trans('admin::app.settings.workflows.create.title'), route('admin.settings.workflows.create'));
});

// Workflows > Edit Workflow
Breadcrumbs::for('settings.workflows.edit', function (BreadcrumbTrail $trail, $workflow) {
    $trail->parent('settings.workflows');
    $trail->push(trans('admin::app.settings.workflows.edit.title'), route('admin.settings.workflows.edit', $workflow->id));
});

// Settings > Webhooks
Breadcrumbs::for('settings.webhooks', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.settings.webhooks.index.title'), route('admin.settings.webhooks.index'));
});

// Webhooks > Create Workflow
Breadcrumbs::for('settings.webhooks.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.webhooks');
    $trail->push(trans('admin::app.settings.webhooks.create.title'), route('admin.settings.webhooks.create'));
});

// Webhooks > Edit Workflow
Breadcrumbs::for('settings.webhooks.edit', function (BreadcrumbTrail $trail, $workflow) {
    $trail->parent('settings.webhooks');
    $trail->push(trans('admin::app.settings.webhooks.edit.edit-btn'), route('admin.settings.workflows.edit', $workflow->id));
});

// Settings > Tags
Breadcrumbs::for('settings.tags', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.tags'), route('admin.settings.tags.index'));
});

// Tags > Edit Tag
Breadcrumbs::for('settings.tags.edit', function (BreadcrumbTrail $trail, $tag) {
    $trail->parent('settings.tags');
    $trail->push(trans('admin::app.settings.tags.edit-title'), route('admin.settings.tags.edit', $tag->id));
});

// Settings > Assessment Outcomes
Breadcrumbs::for('settings.assessment_outcomes', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.assessment_outcomes'), route('admin.settings.assessment_outcomes.index'));
});
Breadcrumbs::for('settings.assessment_outcomes.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.assessment_outcomes');
    $trail->push('', route('admin.settings.assessment_outcomes.create'));
});
Breadcrumbs::for('settings.assessment_outcomes.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.assessment_outcomes');
    $trail->push('', route('admin.settings.assessment_outcomes.index'));
});

// Settings > Lost Reasons
Breadcrumbs::for('settings.lost_reasons', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.lost_reasons'), route('admin.settings.lost_reasons.index'));
});
Breadcrumbs::for('settings.lost_reasons.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.lost_reasons');
    $trail->push('', route('admin.settings.lost_reasons.create'));
});
Breadcrumbs::for('settings.lost_reasons.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.lost_reasons');
    $trail->push('', route('admin.settings.lost_reasons.index'));
});

// Settings > Health insurers
Breadcrumbs::for('settings.health_insurers', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.health_insurers'), route('admin.settings.health_insurers.index'));
});
Breadcrumbs::for('settings.health_insurers.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.health_insurers');
    $trail->push('', route('admin.settings.health_insurers.create'));
});
Breadcrumbs::for('settings.health_insurers.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.health_insurers');
    $trail->push('', route('admin.settings.health_insurers.index'));
});
Breadcrumbs::for('settings.audit_log', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.audit_log'), route('admin.settings.audit_log.index'));
});

// Settings > Resource Types
Breadcrumbs::for('settings.resource_types', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.resource_types'), route('admin.settings.resource_types.index'));
});

// Settings > Product Types
Breadcrumbs::for('settings.product_types', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.product_types'), route('admin.settings.product_types.index'));
});

// Settings > Product Types > Create
Breadcrumbs::for('settings.product_types.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.product_types');
    $trail->push('', route('admin.settings.product_types.create'));
});
Breadcrumbs::for('settings.product_types.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.product_types');
    $trail->push('', route('admin.settings.product_types.create'));
});

// Settings > Document Types
Breadcrumbs::for('settings.document_types', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.document_types'), route('admin.settings.document_types.index'));
});

Breadcrumbs::for('settings.document_types.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.document_types');
    $trail->push('', route('admin.settings.document_types.create'));
});
Breadcrumbs::for('settings.document_types.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.document_types');
    $trail->push('', route('admin.settings.document_types.create'));
});

// Settings > Chatcategorieën
Breadcrumbs::for('settings.patient_message_categories', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.layouts.patient_message_categories'), route('admin.settings.patient_message_categories.index'));
});
Breadcrumbs::for('settings.patient_message_categories.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.patient_message_categories');
    $trail->push(trans('admin::app.settings.patient_message_categories.create-title'), route('admin.settings.patient_message_categories.create'));
});
Breadcrumbs::for('settings.patient_message_categories.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.patient_message_categories');
    $trail->push(trans('admin::app.settings.patient_message_categories.edit-title'));
});

// Settings > Resource Types > Create
Breadcrumbs::for('settings.resource_types.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.resource_types');
    $trail->push('', route('admin.settings.resource_types.create'));
});
Breadcrumbs::for('settings.resource_types.edit', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.resource_types');
    $trail->push('', route('admin.settings.resource_types.create'));
});

// Settings > Locations
Breadcrumbs::for('settings.locations', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.settings.locations.title'), route('admin.settings.locations.index'));
});

// Settings > Resources
Breadcrumbs::for('settings.resources', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.clinics');
    $trail->push(trans('admin::app.layouts.resources'), route('admin.settings.resources.index'));
});

// Settings > Resources > View
Breadcrumbs::for('settings.resources.view', function (BreadcrumbTrail $trail, $resource) {
    $trail->parent('settings.resources');
    $trail->push($resource->name, route('admin.settings.resources.show', $resource->id));
});

// Settings > Resources > View > Shifts
Breadcrumbs::for('settings.resources.shifts', function (BreadcrumbTrail $trail, $resource) {
    $trail->parent('settings.resources.view', $resource);
    $trail->push(trans('admin::app.settings.shifts.index.title'), route('admin.settings.resources.shifts.index', $resource->id));
});

// Settings > Resources > View > Shifts > Create
Breadcrumbs::for('settings.resources.shifts.create', function (BreadcrumbTrail $trail, $resource) {
    $trail->parent('settings.resources.shifts', $resource);
    $trail->push('', route('admin.settings.resources.shifts.create', $resource->id));
});

// Settings > Resources > View > Shifts > Edit
Breadcrumbs::for('settings.resources.shifts.edit', function (BreadcrumbTrail $trail, $params) {
    $resource = $params['resource'];
    $shift = $params['shift'];

    $trail->parent('settings.resources.shifts', $resource);
    $trail->push('', route('admin.settings.resources.shifts.edit', [$resource->id, $shift->id]));
});

// Settings > Resources > Create
Breadcrumbs::for('settings.resources.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.resources');
    $trail->push('', route('admin.settings.resources.create'));
});

// Settings > Resources > Edit
Breadcrumbs::for('settings.resources.edit', function (BreadcrumbTrail $trail, $resource) {
    $trail->parent('settings.resources');
    $trail->push('', route('admin.settings.resources.edit', $resource->id));
});

// Settings > Data Transfers
Breadcrumbs::for('settings.data_transfers', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
    $trail->push(trans('admin::app.settings.data-transfer.imports.index.title'), route('admin.settings.data_transfer.imports.index'));
});

// Settings > Data Transfers > Create Data Transfer
Breadcrumbs::for('settings.data_transfers.create', function (BreadcrumbTrail $trail) {
    $trail->parent('settings.data_transfers');
    $trail->push(trans('admin::app.settings.data-transfer.imports.create.title'), route('admin.settings.data_transfer.imports.create'));
});

// Settings > Data Transfers > Edit Data Transfer
Breadcrumbs::for('settings.data_transfers.edit', function (BreadcrumbTrail $trail, $import) {
    $trail->parent('settings.data_transfers');
    $trail->push(trans('admin::app.settings.data-transfer.imports.edit.title'), route('admin.settings.data_transfer.imports.edit', $import->id));
});

// Settings > Data Transfers > Import Data Transfer
Breadcrumbs::for('settings.data_transfers.import', function (BreadcrumbTrail $trail, $import) {
    $trail->parent('settings.data_transfers');
    $trail->push(trans('admin::app.settings.data-transfer.imports.import.title'), route('admin.settings.data_transfer.imports.import', $import->id));
});

// Configuration
// Configuration groups are shown on the settings page.
Breadcrumbs::for('configuration', function (BreadcrumbTrail $trail) {
    $trail->parent('settings');
});

// Configuration > Config
Breadcrumbs::for('configuration.slug', function (BreadcrumbTrail $trail, $slug) {
    $trail->parent('configuration');
    $trail->push('', route('admin.configuration.index', ['slug' => $slug]));
});

// Account > Edit
Breadcrumbs::for('dashboard.account.edit', function (BreadcrumbTrail $trail, $user) {
    $trail->push(trans('admin::app.account.edit.title'), route('admin.user.account.edit', $user->id));
});

// Dagplanning
Breadcrumbs::for('clinic-guide', function (BreadcrumbTrail $trail) {
    $trail->push('Dagplanning', route('admin.clinic-guide.index'));
});

// Sales Leads
Breadcrumbs::for('sales-leads', function (BreadcrumbTrail $trail) {
    $trail->push('Sales', route('admin.sales-leads.index'));
});

// Sales Leads > Create
Breadcrumbs::for('sales-leads.create', function (BreadcrumbTrail $trail) {
    $trail->parent('sales-leads');
    $trail->push('Create Sales', route('admin.sales-leads.create'));
});

// Sales Leads > Edit
Breadcrumbs::for('sales-leads.edit', function (BreadcrumbTrail $trail, $entity) {
    $trail->parent('sales-leads');
    $trail->push('Edit sales', route('admin.sales-leads.edit', $entity->id));
});

// sales > View
Breadcrumbs::for('sales-leads.view', function (BreadcrumbTrail $trail, $entity) {
    $trail->parent('sales-leads');
    $trail->push('#'.$entity->id, route('admin.sales-leads.view', $entity->id));
});
