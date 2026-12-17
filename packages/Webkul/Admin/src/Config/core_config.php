<?php

return [
    /**
     * General.
     */
    [
        'key'  => 'general',
        'name' => 'admin::app.configuration.index.general.title',
        'info' => 'admin::app.configuration.index.general.info',
        'sort' => 1,
    ], [
        'key'  => 'general.general',
        'name' => 'admin::app.configuration.index.general.general.title',
        'info' => 'admin::app.configuration.index.general.general.info',
        'icon' => 'icon-setting',
        'sort' => 1,
    ], [
        'key'    => 'general.general.locale_settings',
        'name'   => 'admin::app.configuration.index.general.general.locale-settings.title',
        'info'   => 'admin::app.configuration.index.general.general.locale-settings.title-info',
        'sort'   => 1,
        'fields' => [
            [
                'name'    => 'locale',
                'title'   => 'admin::app.configuration.index.general.general.locale-settings.title',
                'type'    => 'select',
                'default' => 'en',
                'options' => 'Webkul\Core\Core@locales',
            ],
        ],
    ], [
        'key'    => 'general.general.admin_logo',
        'name'   => 'admin::app.configuration.index.general.general.admin-logo.title',
        'info'   => 'admin::app.configuration.index.general.general.admin-logo.title-info',
        'sort'   => 2,
        'fields' => [
            [
                'name'          => 'logo_image',
                'title'         => 'admin::app.configuration.index.general.general.admin-logo.logo-image',
                'type'          => 'image',
                'validation'    => 'mimes:bmp,jpeg,jpg,png,webp,svg',
            ],
        ],
    ], [
        'key'    => 'general.settings',
        'name'   => 'admin::app.configuration.index.general.settings.title',
        'info'   => 'admin::app.configuration.index.general.settings.info',
        'icon'   => 'icon-configuration',
        'sort'   => 2,
    ], [
        'key'    => 'general.settings.footer',
        'name'   => 'admin::app.configuration.index.general.settings.footer.title',
        'info'   => 'admin::app.configuration.index.general.settings.footer.info',
        'sort'   => 1,
        'fields' => [
            [
                'name'       => 'label',
                'title'      => 'admin::app.configuration.index.general.settings.footer.powered-by',
                'type'       => 'editor',
                'default'    => '© 202- Privatescan',
                'tinymce'    => true,
            ],
        ],
    ], [
        'key'    => 'general.settings.menu_color',
        'name'   => 'admin::app.configuration.index.general.settings.menu-color.title',
        'info'   => 'admin::app.configuration.index.general.settings.menu-color.info',
        'sort'   => 3,
        'fields' => [
            [
                'name'    => 'brand_color',
                'title'   => 'admin::app.configuration.index.general.settings.menu-color.brand-color',
                'type'    => 'color',
                'default' => '#0E90D9',
            ],
        ],
    ], [
        'key'  => 'general.magic_ai',
        'name' => 'admin::app.configuration.index.magic-ai.title',
        'info' => 'admin::app.configuration.index.magic-ai.info',
        'icon' => 'icon-setting',
        'sort' => 3,
    ], [
        'key'    => 'general.magic_ai.settings',
        'name'   => 'admin::app.configuration.index.magic-ai.settings.title',
        'info'   => 'admin::app.configuration.index.magic-ai.settings.info',
        'sort'   => 1,
        'fields' => [
            [
                'name'          => 'enable',
                'title'         => 'admin::app.configuration.index.magic-ai.settings.enable',
                'type'          => 'boolean',
                'channel_based' => true,
            ], [
                'name'          => 'api_key',
                'title'         => 'admin::app.configuration.index.magic-ai.settings.api-key',
                'type'          => 'password',
                'depends'       => 'enable:1',
                'validation'    => 'required_if:enable,1',
                'info'          => 'admin::app.configuration.index.magic-ai.settings.api-key-info',
            ], [
                'name'          => 'model',
                'title'         => 'admin::app.configuration.index.magic-ai.settings.models.title',
                'type'          => 'select',
                'channel_based' => true,
                'depends'       => 'enable:1',
                'options'       => [
                    [
                        'title' => 'admin::app.configuration.index.magic-ai.settings.models.gpt-4o',
                        'value' => 'openai/chatgpt-4o-latest',
                    ], [
                        'title' => 'admin::app.configuration.index.magic-ai.settings.models.gpt-4o-mini',
                        'value' => 'openai/gpt-4o-mini',
                    ], [
                        'title' => 'admin::app.configuration.index.magic-ai.settings.models.gemini-2-0-flash-001',
                        'value' => 'google/gemini-2.0-flash-001',
                    ], [
                        'title' => 'admin::app.configuration.index.magic-ai.settings.models.deepseek-r1',
                        'value' => 'deepseek/deepseek-r1-distill-llama-8b',
                    ], [
                        'title' => 'admin::app.configuration.index.magic-ai.settings.models.llama-3-2-3b-instruct',
                        'value' => 'meta-llama/llama-3.2-3b-instruct',
                    ], [
                        'title' => 'admin::app.configuration.index.magic-ai.settings.models.grok-2-1212',
                        'value' => 'x-ai/grok-2-1212',
                    ],
                ],
            ], [
                'name'          => 'other_model',
                'title'         => 'admin::app.configuration.index.magic-ai.settings.other',
                'type'          => 'text',
                'info'          => 'admin::app.configuration.index.magic-ai.settings.other-model',
                'default'       => null,
                'depends'       => 'enable:1',
            ],
        ],
    ], [
        'key'    => 'general.magic_ai.doc_generation',
        'name'   => 'admin::app.configuration.index.magic-ai.settings.doc-generation',
        'info'   => 'admin::app.configuration.index.magic-ai.settings.doc-generation-info',
        'sort'   => 2,
        'fields' => [
            [
                'name'          => 'enabled',
                'title'         => 'admin::app.configuration.index.magic-ai.settings.enable',
                'type'          => 'boolean',
            ],
        ],
    ],

    /**
     * Reports (submenu under configuration).
     */
    [
        'key'  => 'report',
        'name' => 'Reports',
        'info' => '',
        'sort' => 2,
    ], [
        'key'   => 'report.missing-purchase-prices',
        'name'  => 'Orders zonder inkoopprijs',
        'info'  => 'Tijdelijk: orders met gewonnen, planbare regels zonder inkoopprijs.',
        'route' => 'admin.reports.missing-purchase-prices.index',
        'icon'  => 'icon-setting',
        'sort'  => 2,
    ],

    /**
     * Formulieren (#732): uiterste invuldatum per formuliertype, in dagen na aanmaak.
     * Uitlezen via App\Services\Anamnesis\FormDeadline; leeg of 0 = geen deadline.
     */
    [
        'key'  => 'forms',
        'name' => 'Formulieren',
        'info' => 'Instellingen voor de formulieren die de patiënt in het patiëntportaal invult.',
        'sort' => 4,
    ], [
        'key'  => 'forms.deadline',
        'name' => 'Uiterste invuldatum',
        'info' => 'Standaardtermijn per formuliertype voor nieuw klaargezette formulieren.',
        'icon' => 'icon-setting',
        'sort' => 1,
    ], [
        'key'    => 'forms.deadline.days',
        'name'   => 'Aantal dagen na aanmaak',
        'info'   => 'Een nieuw formulier moet vóór 23:59 op de aanmaakdatum plus dit aantal dagen zijn ingevuld. Laat leeg of vul 0 in voor geen deadline. Een wijziging geldt alleen voor formulieren die daarna worden klaargezet. Een verlopen formulier krijgt het label "Verlopen"; de patiënt kan het nog steeds invullen.',
        'sort'   => 1,
        'fields' => [
            [
                'name'       => 'privatescan',
                'title'      => 'GVL',
                'type'       => 'number',
                'default'    => 14,
                'validation' => \App\Services\Anamnesis\FormDeadline::VALIDATION,
            ], [
                'name'       => 'hernianarcose',
                'title'      => 'Narcose',
                'type'       => 'number',
                'default'    => 14,
                'validation' => \App\Services\Anamnesis\FormDeadline::VALIDATION,
            ], [
                'name'       => 'herniapoli_lagerugpijn',
                'title'      => 'Diagnose lage rugpijn',
                'type'       => 'number',
                'default'    => 7,
                'validation' => \App\Services\Anamnesis\FormDeadline::VALIDATION,
            ], [
                'name'       => 'herniapoli_nekpijn',
                'title'      => 'Diagnose nekpijn',
                'type'       => 'number',
                'default'    => 7,
                'validation' => \App\Services\Anamnesis\FormDeadline::VALIDATION,
            ],
        ],
    ],

    /**
     * Email.
     */
    [
        'key'  => 'email',
        'name' => 'admin::app.configuration.index.email.title',
        'info' => 'admin::app.configuration.index.email.info',
        'sort' => 3,
    ], [
        'key'  => 'email.imap',
        'name' => 'admin::app.configuration.index.email.imap.title',
        'info' => 'admin::app.configuration.index.email.imap.info',
        'icon' => 'icon-setting',
        'sort' => 1,
    ], [
        'key'    => 'email.imap.account',
        'name'   => 'admin::app.configuration.index.email.imap.account.title',
        'info'   => 'admin::app.configuration.index.email.imap.account.title-info',
        'sort'   => 1,
        'fields' => [
            [
                'name'    => 'host',
                'title'   => 'admin::app.configuration.index.email.imap.account.host',
                'type'    => 'text',
                'default' => config('imap.accounts.default.host'),
            ],
            [
                'name'    => 'port',
                'title'   => 'admin::app.configuration.index.email.imap.account.port',
                'type'    => 'text',
                'default' => config('imap.accounts.default.port'),
            ],
            [
                'name'    => 'encryption',
                'title'   => 'admin::app.configuration.index.email.imap.account.encryption',
                'type'    => 'text',
                'default' => config('imap.accounts.default.encryption'),
            ],
            [
                'name'    => 'validate_cert',
                'title'   => 'admin::app.configuration.index.email.imap.account.validate-cert',
                'type'    => 'boolean',
                'default' => config('imap.accounts.default.validate_cert'),
            ],
            [
                'name'    => 'username',
                'title'   => 'admin::app.configuration.index.email.imap.account.username',
                'type'    => 'text',
                'default' => config('imap.accounts.default.username'),
            ],
            [
                'name'    => 'password',
                'title'   => 'admin::app.configuration.index.email.imap.account.password',
                'type'    => 'password',
                'default' => config('imap.accounts.default.password'),
            ],
        ],
    ],
];
