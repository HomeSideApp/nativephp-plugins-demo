<?php

namespace Stacks\Livewire;

use Homeside\ApkUpdater\Facades\ApkUpdater;
use HomeSide\Network\Network;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The updater card, written once and shipped in both Livewire variants.
 *
 * `stacks/livewire-3/src/UpdaterCard.php` and
 * `stacks/livewire-4/src/UpdaterCard.php` are byte-for-byte identical: the
 * only thing that changes between the two variants is the `livewire/livewire`
 * constraint CI installs before running `tests/Stack/LivewireTest.php`
 * (`^3` or `^4`), because one app cannot load both majors at once.
 *
 * It goes through the same two plugin entry points an app would use: the
 * `ApkUpdater` facade for the download/status/install flow and the
 * `Network` class for connectivity. On a device those calls cross the native
 * bridge; in tests `Native::fakeBridge()` answers them in-process.
 */
#[Layout('stacks-livewire::layout')]
final class UpdaterCard extends Component
{
    /** The URL the demo downloads; a real app takes it from its release manifest. */
    public const UPDATE_URL = 'https://example.test/app.apk';

    public bool $online = false;

    public ?string $downloadId = null;

    public string $state = 'idle';

    public int $progress = 0;

    public string $message = 'No download yet.';

    public function mount(): void
    {
        $this->online = Network::status()['online'];
        $this->message = $this->online ? 'Online.' : 'Offline.';
    }

    /**
     * Enqueue the APK download through the plugin.
     */
    public function check(): void
    {
        $result = ApkUpdater::download(self::UPDATE_URL, [
            'file_name' => 'demo.apk',
            'title' => 'Plugins demo',
        ]);

        if (isset($result['error'])) {
            $this->fail($result);

            return;
        }

        $this->downloadId = $result['id'] ?? null;
        $this->state = $result['status'] ?? 'enqueued';
        $this->message = 'Download enqueued as #'.$this->downloadId;
    }

    /**
     * Poll the download the plugin enqueued.
     */
    public function poll(): void
    {
        if ($this->downloadId === null) {
            return;
        }

        $result = ApkUpdater::status($this->downloadId);

        if (isset($result['error'])) {
            $this->fail($result);

            return;
        }

        $this->state = $result['status'] ?? $this->state;
        $this->progress = (int) ($result['progress'] ?? $this->progress);
        $this->message = $this->state.' ('.$this->progress.'%)';
    }

    /**
     * Hand the downloaded APK to the system installer, and send the user to the
     * "install unknown apps" settings when the device refuses for that reason.
     */
    public function install(): void
    {
        if ($this->downloadId === null) {
            return;
        }

        $result = ApkUpdater::install($this->downloadId);

        if (($result['error'] ?? null) === 'unknown_sources_disabled') {
            ApkUpdater::openInstallSettings();
            $this->state = 'needs_permission';
            $this->message = 'Allow this app to install packages, then try again.';

            return;
        }

        if (isset($result['error'])) {
            $this->fail($result);

            return;
        }

        $this->state = 'installing';
        $this->message = 'The system installer was opened.';
    }

    public function render()
    {
        // `view()->file()` instead of a view name: the stack does not register a
        // view namespace, so the variant works wherever you drop it.
        return view()->file(__DIR__.'/../resources/views/updater-card.blade.php');
    }

    /**
     * @param  array<string, string>  $result
     */
    private function fail(array $result): void
    {
        $this->state = 'error';
        $this->message = $result['message'] ?? ($result['error'] ?? 'Unknown error');
    }
}
