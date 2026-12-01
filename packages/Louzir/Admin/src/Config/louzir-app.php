<?php

return [
    [
        'key' => 'general.louzir_app',
        'name' => 'admin::louzir-app.title',
        'info' => 'admin::louzir-app.info',
        'icon' => 'settings/store.svg',
        'sort' => 8,
    ], [
        'key' => 'general.louzir_app.settings',
        'name' => 'admin::louzir-app.title',
        'info' => 'admin::louzir-app.settings-info',
        'sort' => 1,
        'fields' => [
            [
                'name' => 'install',
                'title' => 'admin::louzir-app.install',
                'type' => 'boolean',
                'default' => true,
                'channel_based' => true,
            ], [
                'name' => 'push',
                'title' => 'admin::louzir-app.push',
                'type' => 'boolean',
                'default' => true,
                'channel_based' => true,
            ], [
                'name' => 'orders',
                'title' => 'admin::louzir-app.orders',
                'info' => 'admin::louzir-app.orders-info',
                'type' => 'boolean',
                'default' => true,
                'depends' => 'push:true',
                'channel_based' => true,
            ], [
                'name' => 'name',
                'title' => 'admin::louzir-app.name',
                'type' => 'text',
                'default' => 'Louzir Mode Intime',
                'validation' => 'max:45',
                'channel_based' => true,
            ], [
                'name' => 'short_name',
                'title' => 'admin::louzir-app.short-name',
                'info' => 'admin::louzir-app.short-name-info',
                'type' => 'text',
                'default' => 'Louzir',
                'validation' => 'max:12',
                'channel_based' => true,
            ],
        ],
    ],
];
