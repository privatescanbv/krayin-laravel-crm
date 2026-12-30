<?php

return [
    [
        'key'   => 'operational-dashboard',
        'name'  => 'Werkbakken',
        'route' => 'admin.operational-dashboard.index',
        'sort'  => 0,
    ], [
        'key'   => 'dashboard',
        'name'  => 'admin::app.layouts.dashboard',
        'route' => 'admin.dashboard.index',
        'sort'  => 1,
    ], [
        'key'   => 'metabase.crm-reports',
        'name'  => 'CRM rapportage (verouderd)',
        'route' => [
            'admin.reports.revenue-by-employee.index',
            'admin.reports.revenue-by-employee.data',
            'admin.reports.revenue-by-employee.filter-options',
            'admin.reports.revenue-by-month.index',
            'admin.reports.revenue-by-month.data',
            'admin.reports.orders-by-investigation-date.index',
            'admin.reports.orders-by-investigation-date.data',
        ],
        'sort'  => 99,
    ], [
        'key'   => 'leads',
        'name'  => 'admin::app.acl.leads',
        'route' => 'admin.leads.index',
        'sort'  => 2,
    ], [
        'key'           => 'products',
        'name'          => 'admin::app.layouts.products',
        'route'         => 'admin.products.index',
        'sort'          => 4,
        'icon-class'    => 'products-icon',
    ], [
        'key'           => 'productgroups',
        'name'          => 'Product Groups',
        'route'         => 'admin.productgroups.index',
        'sort'          => 5,
        'icon-class'    => 'products-icon',
        'parent'        => null,
    ], [
        'key'   => 'info_cards',
        'name'  => 'Infokaarten',
        'route' => 'admin.info_cards.index',
        'sort'  => 5,
    ], [
        'key'   => 'info_cards.view',
        'name'  => 'Bekijken',
        'route' => ['admin.info_cards.show', 'admin.info_cards.preview', 'admin.info_cards.pdf', 'admin.info_cards.version'],
        'sort'  => 1,
    ], [
        'key'   => 'info_cards.create',
        'name'  => 'Aanmaken',
        'route' => ['admin.info_cards.create', 'admin.info_cards.store'],
        'sort'  => 2,
    ], [
        'key'   => 'info_cards.edit',
        'name'  => 'Bewerken',
        'route' => ['admin.info_cards.edit', 'admin.info_cards.update', 'admin.info_cards.variants.store', 'admin.info_cards.variants.edit', 'admin.info_cards.variants.update'],
        'sort'  => 3,
    ], [
        'key'   => 'info_cards.publish',
        'name'  => 'Publiceren',
        'route' => 'admin.info_cards.publish',
        'sort'  => 4,
    ], [
        'key'   => 'mail',
        'name'  => 'admin::app.acl.mail',
        'route' => 'admin.mail.index',
        'sort'  => 6,
    ], [
        'key'   => 'leads.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.leads.create', 'admin.leads.store'],
        'sort'  => 1,
    ], [
        'key'   => 'leads.view',
        'name'  => 'admin::app.acl.view',
        'route' => 'admin.leads.view',
        'sort'  => 2,
    ], [
        'key'   => 'leads.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.leads.edit', 'admin.leads.update', 'admin.leads.mass_update'],
        'sort'  => 3,
    ], [
        'key'   => 'leads.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.leads.delete', 'admin.leads.mass_delete'],
        'sort'  => 4,
    ], [
        'key'   => 'mail.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.mail.store'],
        'sort'  => 1,
    ], [
        'key'   => 'mail.view',
        'name'  => 'admin::app.acl.view',
        'route' => 'admin.mail.view',
        'sort'  => 2,
    ], [
        'key'   => 'mail.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.mail.update', 'admin.mail.detach_thread'],
        'sort'  => 3,
    ], [
        'key'   => 'mail.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.mail.delete', 'admin.mail.mass_delete'],
        'sort'  => 4,
    ], [
        'key'   => 'activities',
        'name'  => 'admin::app.acl.activities',
        'route' => 'admin.activities.index',
        'sort'  => 5,
    ], [
        'key'   => 'activities.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.activities.create', 'admin.activities.store'],
        'sort'  => 1,
    ], [
        'key'   => 'activities.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.activities.edit', 'admin.activities.update', 'admin.activities.mass_update'],
        'sort'  => 2,
    ], [
        'key'   => 'activities.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.activities.delete', 'admin.activities.mass_delete'],
        'sort'  => 3,
    ], [
        'key'   => 'activities.takeover',
        'name'  => 'admin::app.acl.takeover',
        'route' => ['admin.activities.takeover'],
        'sort'  => 4,
    ], [
        'key'   => 'contacts',
        'name'  => 'admin::app.acl.contacts',
        'route' => 'admin.contacts.users.index',
        'sort'  => 6,
    ], [
        'key'   => 'contacts.persons',
        'name'  => 'admin::app.acl.persons',
        'route' => 'admin.contacts.persons.index',
        'sort'  => 1,
    ], [
        'key'   => 'contacts.persons.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.contacts.persons.create', 'admin.contacts.persons.store'],
        'sort'  => 2,
    ], [
        'key'   => 'contacts.persons.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.contacts.persons.edit', 'admin.contacts.persons.update'],
        'sort'  => 3,
    ], [
        'key'   => 'contacts.persons.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.contacts.persons.delete', 'admin.contacts.persons.mass_delete'],
        'sort'  => 4,
    ],  [
        'key'   => 'contacts.persons.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.contacts.persons.view', 'admin.contacts.persons.view'],
        'sort'  => 5,
    ], [
        'key'   => 'contacts.persons.portal-create',
        'name'  => 'admin::app.acl.portal-create',
        'route' => 'admin.contacts.persons.portal.create',
        'sort'  => 6,
    ], [
        'key'   => 'contacts.persons.portal-delete',
        'name'  => 'admin::app.acl.portal-delete',
        'route' => 'admin.contacts.persons.portal.delete',
        'sort'  => 7,
    ], [
        'key'   => 'contacts.persons.impersonate',
        'name'  => 'admin::app.acl.impersonate',
        'route' => 'admin.contacts.persons.impersonate-and-open-form',
        'sort'  => 8,
    ], [
        'key'   => 'contacts.organizations',
        'name'  => 'admin::app.acl.organizations',
        'route' => 'admin.contacts.organizations.index',
        'sort'  => 2,
    ], [
        'key'   => 'contacts.organizations.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.contacts.organizations.view', 'admin.contacts.organizations.view'],
        'sort'  => 1,
    ], [
        'key'   => 'contacts.organizations.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.contacts.organizations.create', 'admin.contacts.organizations.store'],
        'sort'  => 2,
    ], [
        'key'   => 'contacts.organizations.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.contacts.organizations.edit', 'admin.contacts.organizations.update'],
        'sort'  => 3,
    ], [
        'key'   => 'contacts.organizations.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.contacts.organizations.delete', 'admin.contacts.organizations.mass_delete'],
        'sort'  => 4,
    ], [
        'key'   => 'products.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.products.view', 'admin.products.view'],
        'sort'  => 1,
    ], [
        'key'   => 'products.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.products.create', 'admin.products.store'],
        'sort'  => 2,
    ], [
        'key'   => 'products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.products.edit', 'admin.products.update'],
        'sort'  => 3,
    ], [
        'key'   => 'products.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.products.delete', 'admin.products.mass_delete'],
        'sort'  => 4,
    ], [
        'key'   => 'productgroups.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.productgroups.view', 'admin.productgroups.view'],
        'sort'  => 1,
    ], [
        'key'   => 'productgroups.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.productgroups.create', 'admin.productgroups.store'],
        'sort'  => 2,
    ], [
        'key'   => 'productgroups.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.productgroups.edit', 'admin.productgroups.update'],
        'sort'  => 3,
    ], [
        'key'   => 'productgroups.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.productgroups.delete', 'admin.productgroups.mass_delete'],
        'sort'  => 4,
    ], [
        'key'   => 'settings',
        'name'  => 'admin::app.acl.settings',
        'route' => 'admin.settings.index',
        'sort'  => 8,
    ], [
        'key'   => 'settings.user',
        'name'  => 'admin::app.acl.user',
        'route' => ['admin.settings.groups.index', 'admin.settings.roles.index', 'admin.settings.users.index'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.user.groups',
        'name'  => 'admin::app.acl.groups',
        'route' => 'admin.settings.groups.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.user.groups.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.groups.create', 'admin.settings.groups.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.user.groups.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.groups.edit', 'admin.settings.groups.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.user.groups.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.groups.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.user.roles',
        'name'  => 'admin::app.acl.roles',
        'route' => 'admin.settings.roles.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.user.roles.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.roles.create', 'admin.settings.roles.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.user.roles.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.roles.edit', 'admin.settings.roles.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.user.roles.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.roles.delete',
        'sort'  => 3,
    ],  [
        'key'   => 'settings.user.users',
        'name'  => 'admin::app.acl.users',
        'route' => 'admin.settings.users.index',
        'sort'  => 3,
    ], [
        'key'   => 'settings.user.users.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.settings.users.view', 'admin.settings.users.view'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.user.users.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.users.create', 'admin.settings.users.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.user.users.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.users.edit', 'admin.settings.users.update', 'admin.settings.users.mass_update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.user.users.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.users.delete', 'admin.settings.users.mass_delete'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.user.users.impersonate',
        'name'  => 'admin::app.acl.impersonate_clinic',
        'route' => 'admin.settings.users.impersonate',
        'sort'  => 4,
    ], [
        'key'   => 'settings.clinics',
        'name'  => 'Klinieken',
        'route' => 'admin.clinics.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.clinics.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.clinics.view', 'admin.clinics.view'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.clinics.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.clinics.create', 'admin.clinics.store'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.clinics.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.clinics.edit', 'admin.clinics.update'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.clinics.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.clinics.delete'],
        'sort'  => 4,
    ], [
        'key'   => 'settings.resources',
        'name'  => 'Resources',
        'route' => 'admin.settings.resources.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.resources.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.settings.resources.view', 'admin.settings.resources.view'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.resources.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.resources.create', 'admin.settings.resources.store'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.resources.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.resources.edit', 'admin.settings.resources.update'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.resources.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.resources.delete'],
        'sort'  => 4,
    ], [
        'key'   => 'partner_products',
        'name'  => 'Partner Products',
        'route' => 'admin.partner_products.index',
        'sort'  => 5,
    ], [
        'key'   => 'partner_products.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.partner_products.view', 'admin.partner_products.view'],
        'sort'  => 1,
    ], [
        'key'   => 'partner_products.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.partner_products.create', 'admin.partner_products.store'],
        'sort'  => 2,
    ], [
        'key'   => 'partner_products.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.partner_products.edit', 'admin.partner_products.update'],
        'sort'  => 3,
    ], [
        'key'   => 'partner_products.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.partner_products.delete'],
        'sort'  => 4,
    ], [
        'key'   => 'settings.product_types',
        'name'  => 'Product Types',
        'route' => 'admin.settings.product_types.index',
        'sort'  => 5,
    ], [
        'key'   => 'settings.product_types.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.product_types.create', 'admin.settings.product_types.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.product_types.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.product_types.edit', 'admin.settings.product_types.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.product_types.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.product_types.delete'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.document_types',
        'name'  => 'admin::app.layouts.document_types',
        'route' => 'admin.settings.document_types.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.document_types.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.document_types.create', 'admin.settings.document_types.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.document_types.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.document_types.edit', 'admin.settings.document_types.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.document_types.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.document_types.delete'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.patient_message_categories',
        'name'  => 'admin::app.layouts.patient_message_categories',
        'route' => 'admin.settings.patient_message_categories.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.patient_message_categories.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.patient_message_categories.create', 'admin.settings.patient_message_categories.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.patient_message_categories.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.patient_message_categories.edit', 'admin.settings.patient_message_categories.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.health_insurers',
        'name'  => 'Zorgverzekeraars beheren',
        'route' => [
            'admin.settings.health_insurers.index',
            'admin.settings.health_insurers.create',
            'admin.settings.health_insurers.store',
            'admin.settings.health_insurers.edit',
            'admin.settings.health_insurers.update',
            'admin.settings.health_insurers.deactivate',
            'admin.settings.health_insurers.activate',
        ],
        'sort'  => 3,
    ], [
        'key'   => 'settings.lead',
        'name'  => 'admin::app.acl.lead',
        'route' => ['admin.settings.pipelines.index', 'admin.settings.sources.index', 'admin.settings.types.index', 'admin.settings.assessment_outcomes.index'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.lead.pipelines',
        'name'  => 'admin::app.acl.pipelines',
        'route' => 'admin.settings.pipelines.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.lead.pipelines.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.pipelines.create', 'admin.settings.pipelines.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.lead.pipelines.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.pipelines.edit', 'admin.settings.pipelines.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.lead.pipelines.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.pipelines.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.lead.sources',
        'name'  => 'admin::app.acl.sources',
        'route' => 'admin.settings.sources.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.lead.sources.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.sources.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.lead.sources.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.sources.edit', 'admin.settings.sources.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.lead.sources.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.sources.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.lead.types',
        'name'  => 'admin::app.acl.types',
        'route' => 'admin.settings.types.index',
        'sort'  => 3,
    ], [
        'key'   => 'settings.lead.types.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.types.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.lead.types.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.types.edit', 'admin.settings.types.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.lead.types.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.types.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.lead.assessment_outcomes',
        'name'  => 'admin::app.layouts.assessment_outcomes',
        'route' => 'admin.settings.assessment_outcomes.index',
        'sort'  => 4,
    ], [
        'key'   => 'settings.lead.assessment_outcomes.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.assessment_outcomes.create', 'admin.settings.assessment_outcomes.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.lead.assessment_outcomes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.assessment_outcomes.edit', 'admin.settings.assessment_outcomes.update', 'admin.settings.assessment_outcomes.reorder'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.lead.assessment_outcomes.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.assessment_outcomes.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.automation',
        'name'  => 'admin::app.acl.automation',
        'route' => ['admin.settings.attributes.index', 'admin.settings.email_templates.index', 'admin.settings.workflows.index'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.automation.attributes',
        'name'  => 'admin::app.acl.attributes',
        'route' => 'admin.settings.attributes.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.attributes.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.attributes.create', 'admin.settings.attributes.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.attributes.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.attributes.edit', 'admin.settings.attributes.update', 'admin.settings.attributes.mass_update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.attributes.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.attributes.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.automation.email_templates',
        'name'  => 'admin::app.acl.email-templates',
        'route' => 'admin.settings.email_templates.index',
        'sort'  => 7,
    ], [
        'key'   => 'settings.automation.email_templates.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.email_templates.create', 'admin.settings.email_templates.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.email_templates.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.email_templates.edit', 'admin.settings.email_templates.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.email_templates.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.email_templates.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.automation.workflows',
        'name'  => 'admin::app.acl.workflows',
        'route' => 'admin.settings.workflows.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.workflows.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.workflows.create', 'admin.settings.workflows.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.workflows.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.workflows.edit', 'admin.settings.workflows.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.workflows.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.workflows.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.automation.events',
        'name'  => 'admin::app.acl.event',
        'route' => 'admin.settings.marketing.events.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.events.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.marketing.events.create', 'admin.settings.marketing.events.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.events.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.marketing.events.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.events.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.marketing.events.delete', 'admin.settings.marketing.events.mass_delete'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.automation.campaigns',
        'name'  => 'admin::app.acl.campaigns',
        'route' => 'admin.settings.marketing.campaigns.index',
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.campaigns.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.marketing.campaigns.create', 'admin.settings.marketing.campaigns.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.campaigns.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.marketing.campaigns.edit', 'admin.settings.marketing.campaigns.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.campaigns.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.marketing.campaigns.delete', 'admin.settings.marketing.campaigns.mass_delete'],
        'sort'  => 3,
    ], [
        'key'   => 'settings.automation.webhooks',
        'name'  => 'admin::app.acl.webhook',
        'route' => 'admin.settings.webhooks.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.webhooks.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.webhooks.create', 'admin.settings.webhooks.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.automation.webhooks.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.webhooks.edit', 'admin.settings.webhooks.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.automation.webhooks.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.webhooks.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.other_settings',
        'name'  => 'admin::app.acl.other-settings',
        'route' => 'admin.settings.tags.index',
        'sort'  => 4,
    ], [
        'key'   => 'settings.other_settings.tags',
        'name'  => 'admin::app.acl.tags',
        'route' => 'admin.settings.tags.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.other_settings.tags.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.tags.create', 'admin.settings.tags.store', 'admin.leads.tags.attach'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.other_settings.tags.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.tags.edit', 'admin.settings.tags.update'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.other_settings.tags.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.tags.delete', 'admin.settings.tags.mass_delete', 'admin.leads.tags.detach'],
        'sort'  => 2,
    ],
    [
        'key'   => 'settings.data_transfer',
        'name'  => 'admin::app.acl.data-transfer',
        'route' => 'admin.settings.data_transfer.imports.index',
        'sort'  => 10,
    ], [
        'key'   => 'settings.data_transfer.imports',
        'name'  => 'admin::app.acl.imports',
        'route' => 'admin.settings.data_transfer.imports.index',
        'sort'  => 1,
    ], [
        'key'   => 'settings.data_transfer.imports.create',
        'name'  => 'admin::app.acl.create',
        'route' => 'admin.settings.data_transfer.imports.create',
        'sort'  => 1,
    ], [
        'key'   => 'settings.data_transfer.imports.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => 'admin.settings.data_transfer.imports.edit',
        'sort'  => 2,
    ], [
        'key'   => 'settings.data_transfer.imports.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.settings.data_transfer.imports.delete',
        'sort'  => 3,
    ], [
        'key'   => 'settings.data_transfer.imports.import',
        'name'  => 'admin::app.acl.import',
        'route' => 'admin.settings.data_transfer.imports.imports',
        'sort'  => 4,
    ],
    [
        'key'   => 'settings.folders',
        'name'  => 'admin::app.layouts.folders',
        'route' => 'admin.settings.folders.index',
        'sort'  => 11,
    ], [
        'key'   => 'settings.folders.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.settings.folders.create', 'admin.settings.folders.store'],
        'sort'  => 1,
    ], [
        'key'   => 'settings.folders.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.settings.folders.edit', 'admin.settings.folders.update'],
        'sort'  => 2,
    ], [
        'key'   => 'settings.folders.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.settings.folders.delete', 'admin.settings.folders.mass_delete'],
        'sort'  => 3,
    ],
    [
        'key'   => 'configuration',
        'name'  => 'admin::app.acl.configuration',
        'route' => 'admin.configuration.index',
        'sort'  => 9,
    ],
    [
        'key'   => 'orders',
        'name'  => 'Orders',
        'route' => 'admin.orders.index',
        'sort'  => 3,
    ], [
        'key'   => 'orders.create',
        'name'  => 'admin::app.acl.create',
        'route' => ['admin.orders.create', 'admin.orders.store'],
        'sort'  => 1,
    ], [
        'key'   => 'orders.view',
        'name'  => 'admin::app.acl.view',
        'route' => ['admin.orders.view', 'admin.orders.get'],
        'sort'  => 2,
    ], [
        'key'   => 'orders.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.orders.edit', 'admin.orders.update', 'admin.orders.stage.update', 'admin.orders.info_cards.store', 'admin.orders.info_cards.destroy'],
        'sort'  => 3,
    ], [
        'key'   => 'orders.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.orders.delete',
        'sort'  => 4,
    ],
    [
        'key'   => 'orders.order_items',
        'name'  => 'Orderregels',
        'route' => 'admin.order_items.index',
        'sort'  => 5,
    ], [
        'key'   => 'orders.order_items.edit',
        'name'  => 'admin::app.acl.edit',
        'route' => ['admin.order_items.edit', 'admin.order_items.update'],
        'sort'  => 1,
    ], [
        'key'   => 'orders.order_items.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => ['admin.order_items.delete', 'admin.order_items.bulk_delete'],
        'sort'  => 2,
    ],
    [
        'key'   => 'clinic-guide',
        'name'  => 'Dagplanning',
        'route' => ['admin.clinic-guide.index', 'admin.clinic-guide.get', 'admin.clinic-guide.afb-pdf.view'],
        'sort'  => 98,
    ],
    [
        'key'   => 'inkoop-afletteren',
        'name'  => 'Inkoop afletteren',
        'route' => [
            'admin.inkoop.clinics.upload',
            'admin.inkoop.clinics.upload.store',
            'admin.inkoop.step0',
            'admin.inkoop.update-reference-date',
            'admin.inkoop.step1',
            'admin.inkoop.save-crm-ids',
            'admin.inkoop.reset-person-crm-id',
            'admin.inkoop.step2',
            'admin.inkoop.save-product-crm-ids',
            'admin.inkoop.reset-crm-id',
            'admin.inkoop.force-received-bulk',
            'admin.inkoop.step3',
            'admin.inkoop.mark-as-processed',
            'admin.inkoop.delete',
        ],
        'sort'  => 98,
    ],
    [
        'key'   => 'sales-leads',
        'name'  => 'Sales order',
        // The data route feeds the overview: same right (#770). admin.sales-leads.search is checked in the controller.
        'route' => ['admin.sales-leads.index', 'admin.sales-leads.get'],
        'sort'  => 99,
    ], [
        'key'   => 'sales-leads.view',
        'name'  => 'admin::app.acl.view',
        // Teamchat: wie de sale mag zien, mag in de chat van de tab reageren.
        'route' => ['admin.sales-leads.view', 'admin.sales-leads.debug', 'admin.sales-leads.team-chat.store'],
        'sort'  => 1,
    ], [
        'key'   => 'sales-leads.create',
        'name'  => 'admin::app.acl.create',
        'route' => [
            'admin.sales-leads.create',
            'admin.sales-leads.store',
            'admin.sales-leads.create-preventie-sales',
            'admin.sales-leads.create-hernia-sales',
        ],
        'sort'  => 1,
    ], [
        'key'   => 'sales-leads.edit',
        'name'  => 'admin::app.acl.edit',
        // Stage changes and "lost" cascade to orders (set LOST) and GVL forms, so they need edit rights.
        'route' => [
            'admin.sales-leads.edit',
            'admin.sales-leads.update',
            'admin.sales-leads.stage.update',
            'admin.sales-leads.lost',
            'admin.sales-leads.attach_person',
            'admin.sales-leads.attach_person.store',
        ],
        'sort'  => 2,
    ], [
        'key'   => 'sales-leads.delete',
        'name'  => 'admin::app.acl.delete',
        'route' => 'admin.sales-leads.delete',
        'sort'  => 3,
    ], [
        'key'   => 'documentation',
        'name'  => 'Documentation',
        'route' => 'admin.docs.index',
        'sort'  => 100,
    ],
    [
        'key'   => 'patient_portal',
        'name'  => 'Patient Portaal',
        'route' => [],
        'sort'  => 102,
    ],
    [
        'key'   => 'resource_planning',
        'name'  => 'Monitor resource planning',
        'route' => 'admin.planning.monitor.index',
        'sort'  => 101,
    ],
];
