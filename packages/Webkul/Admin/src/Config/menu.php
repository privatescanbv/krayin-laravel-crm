<?php

use Webkul\Email\Enums\EmailFolderEnum;

return [
    /**
     * Operational dashboard (werkbakken).
     */
    [
        'key'        => 'operational-dashboard',
        'name'       => 'Werkbakken',
        'route'      => 'admin.operational-dashboard.index',
        'sort'       => 0,
        'icon-class' => 'icon-dashboard',
    ],

    /**
     * Dashboard.
     */
    [
        'key'        => 'dashboard',
        'name'       => 'admin::app.layouts.dashboard',
        'route'      => 'admin.dashboard.index',
        'sort'       => 1,
        'icon-class' => 'icon-dashboard',
    ],

    /**
     * Leads.
     */
    [
        'key'        => 'leads',
        'name'       => 'admin::app.layouts.leads',
        'route'      => 'admin.leads.index',
        'sort'       => 3,
        'icon-class' => 'icon-leads',
    ],

    [
        'key'        => 'clinic-guide',
        'name'       => 'Dagplanning',
        'route'      => 'admin.clinic-guide.index',
        'sort'       => 4,
        'icon-class' => 'icon-activity',
    ],

    [
        'key'        => 'sales-leads',
        'name'       => 'admin::app.layouts.sales-leads',
        'route'      => 'admin.sales-leads.index',
        'sort'       => 5,
        'icon-class' => 'icon-setting',
    ],

    [
        'key'        => 'orders',
        'name'       => 'Orders',
        'route'      => 'admin.orders.index',
        'sort'       => 6,
        'icon-class' => 'icon-quote',
    ],

    /**
     * Emails - Dynamic menu based on entity folder structure.
     */
    [
        'key'        => 'mail',
        'name'       => 'admin::app.layouts.mail.title',
        'route'      => 'admin.mail.index',
        'params'     => ['route' => EmailFolderEnum::INBOX->value],
        'sort'       => 7,
        'icon-class' => 'icon-mail',
    ],
    /**
     * Activities.
     */
    [
        'key'        => 'activities',
        'name'       => 'Activiteiten',
        'route'      => 'admin.activities.index',
        'sort'       => 8,
        'icon-class' => 'icon-activity',
    ],

    /**
     * Contacts split into two top-level items.
     */
    [
        'key'        => 'persons',
        'acl'        => 'contacts.persons',
        'name'       => 'admin::app.layouts.persons',
        'route'      => 'admin.contacts.persons.index',
        'sort'       => 9,
        'icon-class' => 'icon-contact',
    ], [
        'key'        => 'organizations',
        'acl'        => 'contacts.organizations',
        'name'       => 'admin::app.layouts.organizations',
        'route'      => 'admin.contacts.organizations.index',
        'sort'       => 10,
        'icon-class' => 'icon-organization',
    ],

    /**
     * Products.
     */
    [
        'key'        => 'products',
        'name'       => 'admin::app.layouts.products',
        'acl'        => 'products',
        'route'      => 'admin.products.index',
        'sort'       => 11,
        'icon-class' => 'icon-product',
    ], [
        'key'        => 'info_cards',
        'name'       => 'Infokaarten',
        'acl'        => 'info_cards',
        'route'      => 'admin.info_cards.index',
        'sort'       => 11,
        'icon-class' => 'icon-note',
    ], [
        'key'        => 'resource_planning',
        'name'       => 'Monitor resource planning',
        'route'      => 'admin.planning.monitor.index',
        'sort'       => 12,
        'icon-class' => 'icon-activity',
    ],
    [
        'key'        => 'clinics',
        'acl'        => 'settings.clinics',
        'name'       => 'Klinieken',
        'route'      => 'admin.clinics.index',
        'sort'       => 13,
        'icon-class' => 'icon-organization',
    ],

    /**
     * Settings.
     */
    [
        'key'        => 'settings',
        'name'       => 'admin::app.layouts.settings',
        'route'      => 'admin.settings.index',
        'sort'       => 14,
        'icon-class' => 'icon-configuration',
    ], [
        'key'        => 'settings.user',
        'name'       => 'admin::app.layouts.user',
        'route'      => 'admin.settings.groups.index',
        'info'       => 'admin::app.layouts.user-info',
        'sort'       => 1,
        'icon-class' => 'icon-settings-group',
    ], [
        'key'        => 'settings.user.groups',
        'name'       => 'admin::app.layouts.groups',
        'info'       => 'admin::app.layouts.groups-info',
        'route'      => 'admin.settings.groups.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-group',
    ], [
        'key'        => 'settings.user.roles',
        'name'       => 'admin::app.layouts.roles',
        'info'       => 'admin::app.layouts.roles-info',
        'route'      => 'admin.settings.roles.index',
        'sort'       => 2,
        'icon-class' => 'icon-role',
    ], [
        'key'        => 'settings.user.users',
        'name'       => 'admin::app.layouts.users',
        'info'       => 'admin::app.layouts.users-info',
        'route'      => 'admin.settings.users.index',
        'sort'       => 3,
        'icon-class' => 'icon-user',
    ], [
        'key'        => 'settings.clinics',
        'acl'        => 'settings.clinics',
        'name'       => 'admin::app.layouts.clinics',
        'info'       => 'admin::app.layouts.clinics-info',
        'route'      => 'admin.clinics.index',
        'sort'       => 4,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.clinics.admin',
        'acl'        => 'settings.clinics',
        'name'       => 'admin::app.layouts.clinics',
        'info'       => 'admin::app.layouts.clinics-info',
        'route'      => 'admin.clinics.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-pipeline',
    ], [
        'key'        => 'settings.clinics.partner_products',
        'acl'        => 'partner_products',
        'name'       => 'admin::app.layouts.partner_products',
        'info'       => 'admin::app.layouts.partner_products-info',
        'route'      => 'admin.partner_products.index',
        'sort'       => 2,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.clinics.resources',
        'acl'        => 'settings.resources',
        'name'       => 'admin::app.layouts.resources',
        'info'       => 'admin::app.layouts.resources-info',
        'route'      => 'admin.settings.resources.index',
        'sort'       => 3,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.clinics.resource_types',
        'acl'        => 'settings.resources',
        'name'       => 'admin::app.layouts.resource_types',
        'info'       => 'admin::app.layouts.resource_types-info',
        'route'      => 'admin.settings.resource_types.index',
        'sort'       => 4,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.clinics.product_types',
        'acl'        => 'settings.product_types',
        'name'       => 'admin::app.layouts.product_types',
        'info'       => 'admin::app.layouts.product_types-info',
        'route'      => 'admin.settings.product_types.index',
        'sort'       => 4,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.clinics.departments',
        'acl'        => 'settings.clinics',
        'name'       => 'Afdelingen',
        'info'       => 'Afdelingen per kliniek',
        'route'      => 'admin.clinic_departments.index',
        'sort'       => 5,
        'icon-class' => 'icon-organization',
    ], [
        'key'        => 'settings.lead',
        'name'       => 'admin::app.layouts.lead',
        'info'       => 'admin::app.layouts.lead-info',
        'route'      => 'admin.settings.pipelines.index',
        'sort'       => 2,
        'icon-class' => '',
    ], [
        'key'        => 'settings.lead.pipelines',
        'name'       => 'admin::app.layouts.pipelines',
        'info'       => 'admin::app.layouts.pipelines-info',
        'route'      => 'admin.settings.pipelines.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-pipeline',
    ], [
        'key'        => 'settings.lead.sources',
        'name'       => 'admin::app.layouts.sources',
        'info'       => 'admin::app.layouts.sources-info',
        'route'      => 'admin.settings.sources.index',
        'sort'       => 2,
        'icon-class' => 'icon-settings-sources',
    ], [
        'key'        => 'settings.lead.types',
        'name'       => 'admin::app.layouts.types',
        'info'       => 'admin::app.layouts.types-info',
        'route'      => 'admin.settings.types.index',
        'sort'       => 3,
        'icon-class' => 'icon-settings-type',
    ], [
        'key'        => 'settings.lead.assessment_outcomes',
        'name'       => 'admin::app.layouts.assessment_outcomes',
        'info'       => 'admin::app.layouts.assessment_outcomes-info',
        'route'      => 'admin.settings.assessment_outcomes.index',
        'sort'       => 4,
        'icon-class' => 'icon-setting',
    ], [
        // Not a grantable permission: only global admins (permission_type "all") get this item.
        'key'          => 'settings.lead.lost_reasons',
        'acl'          => 'settings.lead',
        'global_admin' => true,
        'name'       => 'admin::app.layouts.lost_reasons',
        'info'       => 'admin::app.layouts.lost_reasons-info',
        'route'      => 'admin.settings.lost_reasons.index',
        'sort'       => 5,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.insurance',
        'acl'        => 'settings.health_insurers',
        'name'       => 'admin::app.layouts.insurance',
        'info'       => 'admin::app.layouts.insurance-info',
        'route'      => 'admin.settings.health_insurers.index',
        'sort'       => 6,
        'icon-class' => '',
    ], [
        'key'        => 'settings.insurance.health_insurers',
        'acl'        => 'settings.health_insurers',
        'name'       => 'admin::app.layouts.health_insurers',
        'info'       => 'admin::app.layouts.health_insurers-info',
        'route'      => 'admin.settings.health_insurers.index',
        'sort'       => 1,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.automation',
        'name'       => 'admin::app.layouts.automation',
        'info'       => 'admin::app.layouts.automation-info',
        'route'      => 'admin.settings.attributes.index',
        'sort'       => 3,
        'icon-class' => '',
    ], [
        'key'        => 'settings.automation',
        'name'       => 'admin::app.layouts.automation',
        'info'       => 'admin::app.layouts.automation-info',
        'route'      => 'admin.settings.attributes.index',
        'sort'       => 3,
        'icon-class' => '',
    ], [
        'key'        => 'settings.automation.attributes',
        'name'       => 'admin::app.layouts.attributes',
        'info'       => 'admin::app.layouts.attributes-info',
        'route'      => 'admin.settings.attributes.index',
        'sort'       => 1,
        'icon-class' => 'icon-attribute',
    ], [
        'key'        => 'settings.automation.email_templates',
        'name'       => 'admin::app.layouts.email-templates',
        'info'       => 'admin::app.layouts.email-templates-info',
        'route'      => 'admin.settings.email_templates.index',
        'sort'       => 2,
        'icon-class' => 'icon-settings-mail',
    ], [
        'key'        => 'settings.automation.folders',
        'acl'        => 'settings.folders',
        'name'       => 'admin::app.layouts.folders',
        'info'       => 'admin::app.layouts.folders-info',
        'route'      => 'admin.settings.folders.index',
        'sort'       => 3,
        'icon-class' => 'icon-folder',
    ], [
        'key'        => 'settings.automation.events',
        'name'       => 'admin::app.layouts.events',
        'info'       => 'admin::app.layouts.events-info',
        'route'      => 'admin.settings.marketing.events.index',
        'sort'       => 4,
        'icon-class' => 'icon-calendar',
    ], [
        'key'        => 'settings.automation.campaigns',
        'name'       => 'admin::app.layouts.campaigns',
        'info'       => 'admin::app.layouts.campaigns-info',
        'route'      => 'admin.settings.marketing.campaigns.index',
        'sort'       => 5,
        'icon-class' => 'icon-note',
    ], [
        'key'        => 'settings.automation.webhooks',
        'name'       => 'admin::app.layouts.webhooks',
        'info'       => 'admin::app.layouts.webhooks-info',
        'route'      => 'admin.settings.webhooks.index',
        'sort'       => 6,
        'icon-class' => 'icon-settings-webhooks',
    ], [
        'key'        => 'settings.automation.workflows',
        'name'       => 'admin::app.layouts.workflows',
        'info'       => 'admin::app.layouts.workflows-info',
        'route'      => 'admin.settings.workflows.index',
        'sort'       => 7,
        'icon-class' => 'icon-settings-flow',
    ],
    [
        'key'        => 'settings.automation.data_transfer',
        'acl'        => 'settings.data_transfer',
        'name'       => 'admin::app.layouts.data_transfer',
        'info'       => 'admin::app.layouts.data_transfer_info',
        'route'      => 'admin.settings.data_transfer.imports.index',
        'sort'       => 4,
        'icon-class' => 'icon-download',
    ], [
        'key'        => 'settings.other_settings',
        'name'       => 'admin::app.layouts.other-settings',
        'info'       => 'admin::app.layouts.other-settings-info',
        'route'      => 'admin.settings.tags.index',
        'sort'       => 4,
        'icon-class' => 'icon-settings',
    ], [
        'key'        => 'settings.other_settings.tags',
        'name'       => 'admin::app.layouts.tags',
        'info'       => 'admin::app.layouts.tags-info',
        'route'      => 'admin.settings.tags.index',
        'sort'       => 1,
        'icon-class' => 'icon-settings-tag',
    ], [
        'key'        => 'settings.other_settings.document_types',
        'acl'        => 'settings.document_types',
        'name'       => 'admin::app.layouts.document_types',
        'info'       => 'admin::app.layouts.document_types-info',
        'route'      => 'admin.settings.document_types.index',
        'sort'       => 2,
        'icon-class' => 'icon-setting',
    ], [
        'key'        => 'settings.other_settings.patient_message_categories',
        'acl'        => 'settings.patient_message_categories',
        'name'       => 'admin::app.layouts.patient_message_categories',
        'info'       => 'admin::app.layouts.patient_message_categories-info',
        'route'      => 'admin.settings.patient_message_categories.index',
        'sort'       => 2,
        'icon-class' => 'icon-setting',
    ], [
        // Not a grantable permission: the logboek holds restricted audit records, only global admins get this item.
        'key'          => 'settings.other_settings.audit_log',
        'acl'          => 'settings.other_settings',
        'global_admin' => true,
        'name'         => 'admin::app.layouts.audit_log',
        'info'         => 'admin::app.layouts.audit_log-info',
        'route'        => 'admin.settings.audit_log.index',
        'sort'         => 3,
        'icon-class'   => 'icon-setting',
    ],

    /**
     * Configuration (core_config) is shown on the settings page, see settings/index.blade.php.
     */
    [
        'key'        => 'patient_portal',
        'name'       => 'Patient Portaal',
        'url'        => config('services.portal.patient.web_url'),
        'sort'       => 16,
        'icon-class' => 'icon-forward',
    ],

    /**
     * Documentation.
     */
    [
        'key'        => 'documentation',
        'name'       => 'Documentation',
        'route'      => 'admin.docs.index',
        'sort'       => 17,
        'icon-class' => 'icon-file',
    ],
];
