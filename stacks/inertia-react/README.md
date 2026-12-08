# `stacks/inertia-react` — Inertia + React page using the plugin clients

The same update flow as the Livewire variants, in an Inertia page: the React TSX
page imports the plugins' JavaScript clients and calls them, and the Blade root
hand-loads the Vite entry.

It is **not** shipped in the demo APK: the APK's screens are EDGE native
components, and one app cannot load two Inertia adapters at once. CI builds this
entry and runs its client tests.

| File | What it is |
|---|---|
| `resources/js/app.tsx` | Vite entry: `createInertiaApp` |
| `resources/js/Pages/Updater.tsx` | The page, importing both plugin clients |
| `resources/views/updater.blade.php` | Blade root (`#root`, `data-page`, `@vite`) |
| `routes/web.php` | The route, for running the variant by hand |
| `tests/client.spec.js` | `vitest`: what the clients post to the bridge |

## The snippet

`vendor/` is where Composer put the plugins, and both clients are plain ESM — no
build step, no package to publish:

```tsx
import { Download, Status, Install } from '../../../../../vendor/homeside/nativephp-apk-updater/resources/js/index.js';
import { Listen } from '../../../../../vendor/homeside/nativephp-network/resources/js/index.js';

const { id } = await Download('https://example.com/app.apk', { fileName: 'app.apk' });

// …poll with Status(id), then hand it to the installer:
await Install(id);

// Connectivity, including the native listener:
const { online } = await Listen();
```

Every call is a `POST /_native/api/call` with `{ method, params }`, which is what
the page in this stack does and what `tests/client.spec.js` pins.

## Run it

The entry is already in the root `vite.config.js`:

```bash
npm install
npm run build
```

Add the route to the host app (one line) and open `/stacks/inertia-react`:

```php
require base_path('stacks/inertia-react/routes/web.php');
```

In a real Inertia app the root element would come from `@inertia`; without the
PHP adapter this stack writes the page object into `data-page` itself, which is
the only difference.

## Test it

```bash
npx vitest run
php artisan test --filter=Inertia
```

`php artisan test --filter=Inertia` skips itself when `node_modules/@inertiajs/react`
is missing; the `vitest` specs stub `fetch` and assert the exact request body of
`Download`, `Status`, `Install`, `Status` (network) and `Listen`.
