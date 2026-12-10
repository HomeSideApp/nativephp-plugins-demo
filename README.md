# nativephp-plugins-demo

A small NativePHP Mobile app that exercises two community plugins on a real
device, so you can see them work without building anything:

- **[homeside/nativephp-apk-updater](https://github.com/HomeSideApp/nativephp-apk-updater)** — self-hosted APK updates: download, checksum, system installer.
- **[homeside/nativephp-network](https://github.com/HomeSideApp/nativephp-network)** — connectivity status and change events.

Both screens are EDGE native UI (`NativeComponent` + SwiftUI/Compose), not web
views.

## Install the demo

Each channel publishes its own APK as a release asset (see
[Two channels](#two-channels-like-a-real-app)). Download the one from the `dev`
or `stable` release and sideload it. The app needs *install unknown apps* for
itself, which is exactly the flow the updater plugin drives: it tells you when
the permission is missing and opens the right settings screen.

Until the first channel is published there is nothing to download yet: build it
yourself with `php artisan native:package` and publish it with
`bin/publish-channel.sh`.

## What to look at

**Updater** (`/`) — shows the installed build, the channel selector, and the
whole update cycle: check → download with progress → install.

**Connectivity** (`/connectivity`) — the current status, a live log of
`NetworkStatusChanged`, and a `whenOnline()` one-shot. Turn airplane mode on and
off; each transition appends a line, and the one-shot fires once.

## Two channels, like a real app

The plugin never decides whether an update exists. This app does, with the same
policy the HomeSide app uses (`app/Services/UpdateChannel.php`):

| Channel | Release | Manifest URL |
|---|---|---|
| `dev` | moving tag `dev-latest`, rewritten on every build | `…/releases/download/dev-latest/latest.json` |
| `stable` | the repository's latest release | `…/releases/latest/download/latest.json` |

Each channel publishes a `latest.json` asset next to the APK:

```json
{
    "version": "0.2.0",
    "version_code": 2,
    "min_version_code": 0,
    "apk_url": "https://github.com/…/releases/download/dev-latest/app-0.2.0.apk",
    "sha256": "…64 hex chars…",
    "notes": "What changed"
}
```

Rules the app enforces:

- a check is cached for 5 minutes unless you press *Check for updates now*;
- switching channel throws the previous channel's result away;
- a build whose `version_code` is already higher than the manifest is **never**
  offered a downgrade;
- `min_version_code` turns the update into a required one;
- every failure is shown as `unavailable` with a message; the check never throws
  into the screen.

## Publish a channel

```bash
php artisan native:package          # produces the APK
bin/publish-channel.sh dev    build/app-dev.apk     12 0.3.0 "Retry the download on failure"
bin/publish-channel.sh stable build/app-release.apk 10 0.2.0
```

The script computes the SHA-256, writes `latest.json`, uploads both assets to
the channel's release, and refuses to publish a `version_code` lower than the
one already on that channel. It needs `gh` and `jq`.

### Both channels are published by CI

`.github/workflows/release.yml` builds and publishes one release per push, and
every build keeps its own release, so an older version stays downloadable:

| Branch | Channel | Release | Manifest |
|---|---|---|---|
| `develop` | `dev` | pre-release `dev-0.1.<run>` (APK + manifest) | `dev-latest/latest.json`, republished on every build and pointing at the immutable APK |
| `main` | `stable` | release `v1.0.<run>` (APK + manifest) | `releases/latest/download/latest.json` |

A stable build always carries a higher `version_code` than a dev build
(`1000 + run` versus `run`), so switching from `dev` to `stable` offers an
update, and switching back reports "up to date" instead of offering a
downgrade — the policy the app enforces.

The build stamps `config/build.php` before packaging, and the screen shows that
version, so two builds are told apart on sight.

### Watching an update happen

1. Open the [`dev` releases](../../releases?q=dev-) and install an **older**
   dev build (for example `dev-0.1.2`).
2. Launch the demo, keep the `Development` channel and press *Check for
   updates now*. It offers the newest dev build.
3. Download, then *Install*: Android shows its own confirmation screen.
4. Reopen the demo. The installed version in the header has changed, and the
   update is no longer offered.
5. Switch to `Stable`: a `1.0.x` build is newer than any `0.1.x`, so it is
   offered as an update. Installing a stable build and switching back to
   `Development` shows "up to date" — no downgrade.

Signing uses `test-only.keystore`, committed on purpose: **it protects nothing**
and exists so the demo can ship an APK without repository secrets. A real project
keeps its keystore in secrets and never in the tree.

## The four frontend stacks

One app cannot load Livewire 3 and Livewire 4 at once, nor two Inertia adapters
in one bundle, so the four integrations live in `stacks/` and are run by CI:

| Stack | Where | What is proven |
|---|---|---|
| Livewire 3 | `stacks/livewire-3` | facade call from a component + `#[On]` event listener |
| Livewire 4 | `stacks/livewire-4` | the same code against `livewire/livewire:^4` |
| Inertia + Vue | `stacks/inertia-vue` | page imports the plugin's JavaScript client and compiles |
| Inertia + React | `stacks/inertia-react` | the same, with the React adapter |

CI runs one job per stack: `composer require livewire/livewire:^3|^4` for the
Livewire ones, `npm run build` plus `npx vitest run` for the JavaScript ones.
`vitest` asserts the exact request bodies the clients post to
`/_native/api/call`.

## What this demo does not cover

- **iOS.** Both plugins are Android-only; the demo is built for Android.
- **Silent install.** Android always shows its own confirmation screen; the
  plugin cannot bypass it.
- **A signed release pipeline.** The publish script expects an APK you built
  locally with your own keystore. It does not build or sign anything.
- **Real update delivery in CI.** CI proves the app compiles and the plugin
  contract holds; publishing a channel is a human step.

## Requirements

- PHP 8.3+, Composer, Node 20+ for the stack tests
- `nativephp/mobile` 4.9+, Android SDK 29+ (JDK 17 and the SDK for a device build)

## Development

```bash
composer install
php artisan native:run          # build and launch on a connected device
php artisan test                # app suite; stack tests skip when their framework is absent
npm install && npm run build    # both JavaScript stack entries
npx vitest run                  # the JavaScript client contract
```

## License

MIT. See [LICENSE](LICENSE).
