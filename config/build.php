<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Build information
|--------------------------------------------------------------------------
|
| Written by `.github/workflows/release.yml` right before packaging, so the app
| knows exactly which build it is running. This matters because the PHP runtime
| does not receive the APK's versionCode from NativePHP, and a demo that cannot
| tell its own version cannot show that an update worked.
|
| In a local build both values are null and the app falls back to what
| NativePHP reports.
|
*/

return [
    'version' => null,
    'code' => null,
];
