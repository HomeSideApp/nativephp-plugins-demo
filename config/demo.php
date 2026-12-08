<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | APK update channels
    |--------------------------------------------------------------------------
    |
    | The same convention the HomeSide app uses: every channel is a GitHub
    | release that carries a `latest.json` asset and an APK.
    |
    |   dev    -> a moving `dev-latest` tag, rewritten on every dev build
    |   stable -> the repository's latest release
    |
    | The plugin never decides whether an update exists; the app fetches this
    | manifest and compares `version_code` with the installed one.
    |
    */

    'updates' => [

        'channels' => [
            'dev' => [
                'label' => 'Development',
                'manifest' => env(
                    'DEMO_UPDATE_MANIFEST_DEV',
                    'https://github.com/HomeSideApp/nativephp-plugins-demo/releases/download/dev-latest/latest.json',
                ),
            ],
            'stable' => [
                'label' => 'Stable',
                'manifest' => env(
                    'DEMO_UPDATE_MANIFEST_STABLE',
                    'https://github.com/HomeSideApp/nativephp-plugins-demo/releases/latest/download/latest.json',
                ),
            ],
        ],

        // While the demo is pre-1.0 the dev channel is the interesting one.
        'default_channel' => env('DEMO_UPDATE_CHANNEL', 'dev'),

        // Short on purpose: the demo is meant to be poked at, and a reviewer
        // should not have to wait a day to see a new manifest.
        'check_interval_minutes' => (int) env('DEMO_UPDATE_INTERVAL_MINUTES', 5),

        'timeout' => (int) env('DEMO_UPDATE_TIMEOUT', 8),

    ],

];
