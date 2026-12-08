# `stacks/livewire-3` — Livewire 3 + the two plugins

A minimal Livewire 3 component that downloads, polls and installs an APK
through `homeside/nativephp-apk-updater`, and reads connectivity through
`homeside/nativephp-network`.

It is **not** shipped in the demo APK: one app cannot load Livewire 3 and
Livewire 4 at the same time. `stacks/livewire-4` carries the same code, and CI
installs one major per job and runs `tests/Stack/LivewireTest.php` against it.

| File | What it is |
|---|---|
| `src/UpdaterCard.php` | The component (`Stacks\Livewire\UpdaterCard`) |
| `resources/views/updater-card.blade.php` | Its Blade view |
| `resources/views/layout.blade.php` | Layout for the full-page route |
| `routes/web.php` | The full-page route, for running the variant by hand |

## The snippet

The plugin calls are ordinary PHP — the component owns the flow, the plugin
owns Android:

```php
use Homeside\ApkUpdater\Facades\ApkUpdater;
use HomeSide\Network\Network;

final class UpdaterCard extends \Livewire\Component
{
    public function mount(): void
    {
        $this->online = Network::status()['online'];
    }

    public function check(): void
    {
        $result = ApkUpdater::download(self::UPDATE_URL, ['file_name' => 'demo.apk']);

        if (isset($result['error'])) {
            $this->message = $result['message'];

            return;
        }

        $this->downloadId = $result['id'];
    }
}
```

The rest of the flow (`status()` polling and the `install()` →
`unknown_sources_disabled` → `openInstallSettings()` detour) is in
`src/UpdaterCard.php`.

## Run it

```bash
composer require livewire/livewire:^3
```

Then make the component and the route known to the host app — two lines in
`composer.json` and one in `routes/web.php`:

```json
"autoload": { "psr-4": { "Stacks\\Livewire\\": "stacks/livewire-3/src/" } }
```

```php
require base_path('stacks/livewire-3/routes/web.php');
```

`php artisan serve` then serves the card at `/stacks/livewire-3`. On a device
the whole download → install flow only works inside a NativePHP build, because
that is where the bridge exists; off the device the plugin answers
`unsupported_platform` instead of throwing.

## Test it

```bash
php artisan test --filter=Livewire
```

`tests/Stack/LivewireTest.php` is shared by both majors: it reads the installed
`livewire/livewire` version, loads the matching stack, scripts the bridge with
the plugin's own macros (`Native::fakeBridge()->withApkUpdaterDownloaded()`),
fakes connectivity with `Network::fake()`, and asserts the component really
posted `ApkUpdater.Download` across the bridge.
