<?php

return [
    [
        'key' => 'general.meta_pixel',
        'name' => 'admin::meta-pixel.title',
        'info' => 'admin::meta-pixel.info',
        'icon' => 'settings/store.svg',
        'sort' => 7,
    ], [
        'key' => 'general.meta_pixel.settings',
        'name' => 'admin::meta-pixel.title',
        'info' => 'admin::meta-pixel.settings-info',
        'sort' => 1,
        'fields' => [
            [
                'name' => 'enabled',
                'title' => 'admin::meta-pixel.enabled',
                'type' => 'boolean',
                'default' => false,
                'channel_based' => true,
            ], [
                'name' => 'pixel_id',
                'title' => 'admin::meta-pixel.pixel-id',
                'info' => 'admin::meta-pixel.pixel-id-info',
                'type' => 'text',
                'validation' => 'max:20',
                'depends' => 'enabled:true',
                'channel_based' => true,
            ], [
                'name' => 'consent_required',
                'title' => 'admin::meta-pixel.consent-required',
                'info' => 'admin::meta-pixel.consent-required-info',
                'type' => 'boolean',
                'default' => true,
                'channel_based' => true,
            ],
        ],
    ],
];
