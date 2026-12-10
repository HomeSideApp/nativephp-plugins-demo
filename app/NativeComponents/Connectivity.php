<?php

declare(strict_types=1);

namespace App\NativeComponents;

use HomeSide\Network\Events\NetworkStatusChanged;
use HomeSide\Network\Network;
use Illuminate\View\View;
use Native\Mobile\Attributes\On;
use Native\Mobile\Edge\NativeComponent;

/**
 * The connectivity screen.
 *
 * `listen()` is what starts the native `ConnectivityManager` callback, and it
 * is idempotent, so mounting the screen twice does not register two callbacks.
 * Every change arrives as `NetworkStatusChanged` and is appended to a short log
 * so a reviewer can watch the event actually fire.
 */
final class Connectivity extends NativeComponent
{
    /**
     * Whether the `whenOnline()` callback has fired.
     *
     * It is static on purpose. The plugin keeps its callbacks in a static array
     * and runs them from its own event listener, outside this component, so a
     * closure that writes `$this->...` mutates a snapshot taken when the user
     * armed it, not the instance that is being rendered. A static flag is the
     * same memory the plugin uses, and the live component reads it on the next
     * render.
     */
    private static bool $oneShotFired = false;

    /** @var array{online: bool, type: string, metered: bool} */
    public array $status = ['online' => false, 'type' => 'none', 'metered' => false];

    /** @var list<string> */
    public array $log = [];

    public bool $whenOnlineArmed = false;

    public function mount(): void
    {
        $this->status = Network::listen();
        $this->log = [];
        $this->whenOnlineArmed = false;

        $this->armWhenOnline();
    }

    /**
     * Registers the one-shot callback the plugin drains on the next online
     * event. Registered again after each fire so the demo can be repeated.
     */
    public function armWhenOnline(): void
    {
        if ($this->whenOnlineArmed) {
            return;
        }

        $this->whenOnlineArmed = true;
        self::$oneShotFired = false;

        Network::whenOnline(static function (): void {
            self::$oneShotFired = true;
        });

        $this->append('whenOnline() armed: it runs once when the connection returns');
    }

    public function refresh(): void
    {
        $this->status = Network::status();
        $this->append('status() re-read');
        $this->syncWhenOnline();
    }

    public function goToUpdater(): void
    {
        $this->navigate('/updater');
    }

    #[On(NetworkStatusChanged::class)]
    public function onNetworkStatus(bool $online = false, string $type = 'none', bool $metered = false): void
    {
        $this->status = ['online' => $online, 'type' => $type, 'metered' => $metered];

        $this->append(sprintf(
            '%s — %s / %s%s',
            gmdate('H:i:s'),
            $online ? 'online' : 'offline',
            $type,
            $metered ? ' / metered' : '',
        ));

        $this->syncWhenOnline();
    }

    public function render(): View
    {
        // Renders happen after every event handler, so this is where the live
        // component notices a one-shot that fired outside it.
        $this->syncWhenOnline();

        return view('native.connectivity', [
            'online' => $this->status['online'],
            'type' => $this->status['type'],
            'metered' => $this->status['metered'],
        ]);
    }

    private function syncWhenOnline(): void
    {
        if (! $this->whenOnlineArmed || ! self::$oneShotFired) {
            return;
        }

        $this->whenOnlineArmed = false;
        self::$oneShotFired = false;
        $this->append('whenOnline() ran once, as promised');
    }

    private function append(string $line): void
    {
        array_unshift($this->log, $line);
        $this->log = array_slice($this->log, 0, 10);
    }
}
