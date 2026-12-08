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

        Network::whenOnline(function (): void {
            $this->whenOnlineArmed = false;
            $this->append('whenOnline() ran once, as promised');
        });

        $this->append('whenOnline() armed');
    }

    public function refresh(): void
    {
        $this->status = Network::status();
        $this->append('status() re-read');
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
    }

    public function render(): View
    {
        return view('native.connectivity', [
            'online' => $this->status['online'],
            'type' => $this->status['type'],
            'metered' => $this->status['metered'],
        ]);
    }

    private function append(string $line): void
    {
        array_unshift($this->log, $line);
        $this->log = array_slice($this->log, 0, 10);
    }
}
