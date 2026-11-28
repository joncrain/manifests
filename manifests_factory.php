<?php

/** @var \Illuminate\Database\Eloquent\Factory $factory */
$factory->define(Manifests_model::class, function (Faker\Generator $faker, array $attributes = []) {
    static $rowIndex = [];

    // Match processor output: plain strings + implode(", ", ...) lists; conditional_items as JSON.
    $templates = [
        [
            'manifest_name' => 'site_default',
            'display_name' => 'Site Default',
            'catalogs' => 'production',
            'included_manifests' => 'base',
            'managed_installs' => 'GoogleChrome, Firefox, Slack, Zoom, munkireport, munkitools',
            'managed_uninstalls' => '',
            'optional_installs' => 'VLC, Visual Studio Code, The Unarchiver',
            'managed_updates' => 'GoogleChrome, Firefox, Slack, Zoom',
            'featured_items' => 'GoogleChrome, Slack',
            'condition_check' => '',
            'conditional_items' => json_encode([
                [
                    'condition' => 'os_vers_minor >= 14',
                    'managed_installs' => ['Microsoft Office'],
                    'optional_installs' => ['AdobeAcrobatDC'],
                ],
            ]),
        ],
        [
            'manifest_name' => 'base',
            'display_name' => 'Base manifest',
            'catalogs' => '',
            'included_manifests' => '',
            'managed_installs' => 'munkireport, munkitools, munkitools_core, munkitools_launchd',
            'managed_uninstalls' => '',
            'optional_installs' => 'Firefox, GoogleChrome, VLC, Slack, Zoom, TeamViewer',
            'managed_updates' => 'Firefox, GoogleChrome, VLC, Slack, Zoom',
            'featured_items' => '',
            'condition_check' => '',
            'conditional_items' => json_encode([
                [
                    'condition' => 'os_vers_minor > 11',
                    'optional_installs' => ['1Password', 'BBEdit'],
                ],
            ]),
        ],
        [
            'manifest_name' => 'office',
            'display_name' => 'Office Manifest',
            'catalogs' => 'production, staging',
            'included_manifests' => 'base',
            'managed_installs' => 'Microsoft Office, Microsoft Excel, Microsoft Word, OneDrive',
            'managed_uninstalls' => 'iMovie',
            'optional_installs' => 'Microsoft Teams, Skype for Business',
            'managed_updates' => 'Microsoft Office, OneDrive',
            'featured_items' => 'Microsoft Office',
            'condition_check' => '',
            'conditional_items' => '',
        ],
    ];

    $serial = $attributes['serial_number'] ?? '_default';
    if (! isset($rowIndex[$serial])) {
        $rowIndex[$serial] = 0;
    }
    $i = $rowIndex[$serial] % count($templates);
    $rowIndex[$serial]++;

    return $templates[$i];
});
