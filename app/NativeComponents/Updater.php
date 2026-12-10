<?php

declare(strict_types=1);

namespace App\NativeComponents;

use App\Services\UpdateChannel;
use Homeside\ApkUpdater\Facades\ApkUpdater;
use Illuminate\View\View;
use Native\Mobile\Attributes\Poll;
use Native\Mobile\Edge\NativeComponent;

/**
 * The APK update screen.
 *
 * The plugin only downloads, verifies and installs; picking a channel and
 * deciding that an update exists is the app's job, so this screen talks to
 * `App\Services\UpdateChannel` for policy and to the `ApkUpdater` facade for
 * the mechanics. Nothing here throws on a native error: the plugin returns
 * `error` / `message` pairs and they are shown as data.
 */
final class Updater extends NativeComponent
{
    public string $channel = 'dev';

    /** @var array<string, mixed> */
    public array $update = [];

    public ?string $downloadId = null;

    /** @var array<string, string> */
    public array $download = [];

    public bool $downloading = false;

    public string $notice = '';

    public function mount(): void
    {
        $channels = app(UpdateChannel::class);

        $this->channel = $channels->channel();
        $this->update = $channels->lastKnown();
    }

    public function selectChannel(string $channel): void
    {
        $channels = app(UpdateChannel::class);

        if (! $channels->setChannel($channel)) {
            return;
        }

        $this->channel = $channels->channel();
        $this->update = $channels->lastKnown();
        $this->resetDownload();
        $this->notice = '';
    }

    public function useDevChannel(): void
    {
        $this->selectChannel('dev');
    }

    public function useStableChannel(): void
    {
        $this->selectChannel('stable');
    }

    public function check(): void
    {
        $this->update = app(UpdateChannel::class)->status(force: true);
        $this->notice = '';
    }

    public function startDownload(): void
    {
        $url = $this->update['apk_url'] ?? null;

        if (! is_string($url) || $url === '') {
            $this->notice = 'This channel does not carry an APK URL.';

            return;
        }

        $version = (string) ($this->update['latest_version'] ?? 'update');

        $result = ApkUpdater::download($url, array_filter([
            'sha256' => $this->update['sha256'] ?? null,
            'file_name' => 'nativephp-plugins-demo-'.$version.'.apk',
            'title' => 'Plugins demo '.$version,
        ], static fn (mixed $value): bool => $value !== null && $value !== ''));

        if (isset($result['error'])) {
            $this->notice = (string) ($result['message'] ?? $result['error']);

            return;
        }

        $this->downloadId = $result['id'] ?? null;
        $this->download = $result;
        $this->downloading = $this->downloadId !== null;
        $this->notice = '';
    }

    /**
     * Drives the progress bar.
     *
     * A poll rather than a stream: Android's DownloadManager owns the download
     * and the plugin exposes it as `status()`, so the screen asks on a cadence
     * and stops once the download reaches a terminal state.
     */
    #[Poll(2000)]
    public function refreshDownload(): void
    {
        if (! $this->downloading || $this->downloadId === null) {
            return;
        }

        $status = ApkUpdater::status($this->downloadId);

        if (isset($status['error'])) {
            $this->downloading = false;
            $this->notice = (string) ($status['message'] ?? $status['error']);

            return;
        }

        $this->download = $status;

        if (in_array($status['status'] ?? '', ['successful', 'failed', 'unknown'], true)) {
            $this->downloading = false;
        }
    }

    public function install(): void
    {
        if ($this->downloadId === null) {
            return;
        }

        $result = ApkUpdater::install($this->downloadId);

        $this->notice = isset($result['error'])
            ? (string) ($result['message'] ?? $result['error'])
            : 'The system installer is open. Confirm it there.';

        if (! isset($result['error'])) {
            app(UpdateChannel::class)->markInstalled(
                (int) ($this->update['latest_version_code'] ?? 0),
                (string) ($this->update['latest_version'] ?? ''),
            );
        }
    }

    public function goToConnectivity(): void
    {
        $this->navigate('/connectivity');
    }

    public function openInstallSettings(): void
    {
        $result = ApkUpdater::openInstallSettings();

        $this->notice = isset($result['error'])
            ? (string) ($result['message'] ?? $result['error'])
            : 'Allow "install unknown apps" for this app, then come back.';
    }

    public function render(): View
    {
        $channels = app(UpdateChannel::class);

        return view('native.updater', [
            'channels' => $channels->channels(),
            'currentChannel' => $channels->channel(),
            'currentVersion' => $channels->currentVersion(),
            'currentVersionCode' => $channels->currentVersionCode(),
            'hasUpdate' => $channels->hasUpdate($this->update),
            'state' => (string) ($this->update['state'] ?? UpdateChannel::UNKNOWN),
            'latestVersion' => $this->update['latest_version'] ?? null,
            'latestVersionCode' => $this->update['latest_version_code'] ?? null,
            'notes' => $this->update['notes'] ?? null,
            'message' => $this->update['message'] ?? null,
            'progress' => (int) ($this->download['progress'] ?? 0),
            'downloadState' => $this->download['status'] ?? null,
        ]);
    }

    private function resetDownload(): void
    {
        $this->downloadId = null;
        $this->download = [];
        $this->downloading = false;
    }
}
