<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Which APK the demo should offer, per channel.
 *
 * This is the demo's own policy layer, not part of the plugin: `apk-updater`
 * only downloads, verifies and installs. Comparing versions, choosing a channel
 * and deciding that a downgrade is never offered lives here, exactly as it
 * lives in a real app.
 *
 * Rules copied from the HomeSide app:
 *  - each channel publishes a `latest.json` manifest as a release asset;
 *  - a result is cached for `check_interval_minutes`, unless forced;
 *  - switching channel throws the previous channel's result away;
 *  - a device on a higher `version_code` than the manifest is never offered a
 *    downgrade;
 *  - every failure is reported as `unavailable`; the check never throws into
 *    the screen.
 */
final class UpdateChannel
{
    public const string UNKNOWN = 'unknown';

    public const string UP_TO_DATE = 'up_to_date';

    public const string OPTIONAL = 'optional';

    public const string REQUIRED = 'required';

    public const string UNAVAILABLE = 'unavailable';

    private const string KEY_CHANNEL = 'demo.updates.channel';

    private const string KEY_RESULT = 'demo.updates.result';

    private const string KEY_CHECKED_AT = 'demo.updates.checked_at';

    private const string KEY_INSTALLED_CODE = 'demo.updates.installed_code';

    private const string KEY_INSTALLED_VERSION = 'demo.updates.installed_version';

    /**
     * @return array<string, array{label: string, manifest: string}>
     */
    public function channels(): array
    {
        /** @var array<string, array{label: string, manifest: string}> $channels */
        $channels = config('demo.updates.channels', []);

        return $channels;
    }

    public function channel(): string
    {
        $stored = Cache::get(self::KEY_CHANNEL);
        $channels = $this->channels();

        if (is_string($stored) && array_key_exists($stored, $channels)) {
            return $stored;
        }

        $default = (string) config('demo.updates.default_channel', 'dev');

        return array_key_exists($default, $channels) ? $default : (string) array_key_first($channels);
    }

    public function label(?string $channel = null): string
    {
        $channel ??= $this->channel();

        return (string) ($this->channels()[$channel]['label'] ?? $channel);
    }

    public function setChannel(string $channel): bool
    {
        if (! array_key_exists($channel, $this->channels())) {
            return false;
        }

        Cache::forever(self::KEY_CHANNEL, $channel);

        // A result from the previous channel says nothing about the new one.
        Cache::forget(self::KEY_RESULT);
        Cache::forget(self::KEY_CHECKED_AT);

        return true;
    }

    public function currentVersion(): string
    {
        $version = (string) config('nativephp.version', 'unknown');

        // NativePHP reports DEBUG when the build carries no version, which is
        // what a local debug build looks like.
        if ($version === 'DEBUG' || $version === '') {
            return (string) (Cache::get(self::KEY_INSTALLED_VERSION) ?: 'dev');
        }

        return $version;
    }

    public function currentVersionCode(): int
    {
        // The PHP runtime does not receive the APK's versionCode, so the build
        // it ships with reports the config default. Remembering the code of the
        // build this session installed keeps the demo honest: after installing
        // 2 the screen stops offering 2.
        $built = (int) config('nativephp.version_code', 1);
        $installed = (int) Cache::get(self::KEY_INSTALLED_CODE, 0);

        return max($built, $installed);
    }

    /**
     * Records the build the user just handed to the system installer.
     *
     * Best effort on purpose: the installer can still be cancelled, so this is
     * what the app believes it is running, not proof of what is installed.
     */
    public function markInstalled(int $versionCode, string $version): void
    {
        Cache::forever(self::KEY_INSTALLED_CODE, $versionCode);
        Cache::forever(self::KEY_INSTALLED_VERSION, $version);
    }

    /**
     * Last known result without touching the network, for a screen that only
     * wants to decide whether to show a badge.
     *
     * @return array<string, mixed>
     */
    public function lastKnown(): array
    {
        $raw = Cache::get(self::KEY_RESULT);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($decoded) || ($decoded['channel'] ?? null) !== $this->channel()) {
            return $this->withCurrentVersion(['state' => self::UNKNOWN, 'channel' => $this->channel()]);
        }

        return $this->withCurrentVersion($decoded);
    }

    /**
     * @return array<string, mixed>
     */
    public function status(bool $force = false): array
    {
        $channel = $this->channel();

        if (! $force) {
            $cached = $this->cached($channel);

            if ($cached !== null) {
                return $cached;
            }
        }

        $status = $this->fetch($channel);

        Cache::put(self::KEY_RESULT, json_encode([
            'state' => $status['state'],
            'channel' => $channel,
            'latest_version' => $status['latest_version'],
            'latest_version_code' => $status['latest_version_code'],
            'min_version_code' => $status['min_version_code'],
            'apk_url' => $status['apk_url'],
            'sha256' => $status['sha256'],
            'notes' => $status['notes'],
            'checked_at' => $status['checked_at'],
            'message' => $status['message'],
        ]), now()->addMinutes(max(1, (int) config('demo.updates.check_interval_minutes', 5))));

        Cache::forever(self::KEY_CHECKED_AT, (string) $status['checked_at']);

        return $status;
    }

    /**
     * @param  array<string, mixed>  $status
     */
    public function hasUpdate(array $status): bool
    {
        return in_array($status['state'] ?? null, [self::OPTIONAL, self::REQUIRED], true);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function cached(string $channel): ?array
    {
        $raw = Cache::get(self::KEY_RESULT);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (! is_array($decoded) || ($decoded['channel'] ?? null) !== $channel) {
            return null;
        }

        return $this->withCurrentVersion($decoded);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetch(string $channel): array
    {
        $url = $this->channels()[$channel]['manifest'] ?? null;

        if (! is_string($url) || $url === '') {
            return $this->unavailable($channel, 'No manifest URL is configured for this channel.');
        }

        try {
            $response = Http::timeout((int) config('demo.updates.timeout', 8))
                ->acceptJson()
                ->get($url);
        } catch (Throwable) {
            return $this->unavailable($channel, 'Could not reach the update server.');
        }

        if ($response->status() === 404) {
            return $this->unavailable($channel, 'No build has been published on this channel yet.');
        }

        if (! $response->successful()) {
            return $this->unavailable($channel, "The update server answered {$response->status()}.");
        }

        $manifest = $response->json();

        if (! is_array($manifest) || ! is_numeric($manifest['version_code'] ?? null)) {
            return $this->unavailable($channel, 'The manifest is not valid.');
        }

        $latest = (int) $manifest['version_code'];
        $minimum = is_numeric($manifest['min_version_code'] ?? null) ? (int) $manifest['min_version_code'] : 0;
        $current = $this->currentVersionCode();

        [$state, $message] = match (true) {
            $current < $minimum => [self::REQUIRED, 'This build is no longer supported: update to continue.'],
            $latest > $current => [self::OPTIONAL, 'A newer build is available on this channel.'],
            default => [self::UP_TO_DATE, null],
        };

        return [
            'state' => $state,
            'channel' => $channel,
            'channel_label' => $this->label($channel),
            'current_version' => $this->currentVersion(),
            'current_version_code' => $current,
            'latest_version' => is_string($manifest['version'] ?? null) ? $manifest['version'] : null,
            'latest_version_code' => $latest,
            'min_version_code' => $minimum,
            'apk_url' => is_string($manifest['apk_url'] ?? null) ? $manifest['apk_url'] : null,
            'sha256' => is_string($manifest['sha256'] ?? null) ? strtolower($manifest['sha256']) : null,
            'notes' => is_string($manifest['notes'] ?? null) && $manifest['notes'] !== '' ? $manifest['notes'] : null,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'message' => $message,
        ];
    }

    /**
     * @param  array<string, mixed>  $status
     * @return array<string, mixed>
     */
    private function withCurrentVersion(array $status): array
    {
        // The stored `state` describes the moment of the check: after installing
        // an update the installed code changed and the cached result would keep
        // offering the version that is already running.
        $latest = $status['latest_version_code'] ?? null;
        $current = $this->currentVersionCode();
        $minimum = is_numeric($status['min_version_code'] ?? null) ? (int) $status['min_version_code'] : 0;

        $state = is_numeric($latest)
            ? match (true) {
                $current < $minimum => self::REQUIRED,
                (int) $latest > $current => self::OPTIONAL,
                default => self::UP_TO_DATE,
            }
        : (string) ($status['state'] ?? self::UNKNOWN);

        return [
            'state' => $state,
            'channel' => (string) ($status['channel'] ?? $this->channel()),
            'channel_label' => $this->label(),
            'current_version' => $this->currentVersion(),
            'current_version_code' => $current,
            'latest_version' => $status['latest_version'] ?? null,
            'latest_version_code' => is_numeric($latest) ? (int) $latest : null,
            'min_version_code' => $minimum,
            'apk_url' => $status['apk_url'] ?? null,
            'sha256' => $status['sha256'] ?? null,
            'notes' => $status['notes'] ?? null,
            'checked_at' => $status['checked_at'] ?? null,
            'message' => match ($state) {
                self::REQUIRED => 'This build is no longer supported: update to continue.',
                self::OPTIONAL => 'A newer build is available on this channel.',
                self::UP_TO_DATE => null,
                default => $status['message'] ?? null,
            },
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function unavailable(string $channel, string $message): array
    {
        return $this->withCurrentVersion([
            'state' => self::UNAVAILABLE,
            'channel' => $channel,
            'message' => $message,
            'checked_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }
}
