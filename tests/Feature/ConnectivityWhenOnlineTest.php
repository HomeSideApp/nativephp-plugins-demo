<?php

namespace Tests\Feature;

use App\NativeComponents\Connectivity;
use HomeSide\Network\Events\NetworkStatusChanged;
use HomeSide\Network\Network;
use Tests\TestCase;

/**
 * `whenOnline()` runs the callback "once when the connection returns", but the
 * screen cannot watch that happen: with the connection already up the callback
 * runs before the arm is rendered, and when it waits for the event the plugin
 * runs it after the component's own handler, in its own turn.
 *
 * The screen therefore clears the armed state from the event itself, which is
 * what the plugin acts on. These tests pin that contract.
 */
class ConnectivityWhenOnlineTest extends TestCase
{
    protected function tearDown(): void
    {
        Network::reset();

        parent::tearDown();
    }

    public function test_a_returning_connection_clears_the_armed_state(): void
    {
        Network::fake(['online' => false, 'type' => 'none', 'metered' => false]);

        $component = new Connectivity;
        $component->mount();
        $this->assertTrue($component->whenOnlineArmed);

        // The device comes back: the plugin drains its callback and the runtime
        // delivers the event to the screen.
        Network::handleStatusChange(new NetworkStatusChanged(true, 'wifi'));
        $component->onNetworkStatus(true, 'wifi');

        $this->assertFalse($component->whenOnlineArmed);
        $this->assertContains('whenOnline() ran once, as promised', $component->log);
    }

    public function test_an_offline_event_leaves_it_armed(): void
    {
        Network::fake(['online' => false, 'type' => 'none', 'metered' => false]);

        $component = new Connectivity;
        $component->mount();

        $component->onNetworkStatus(false, 'none');

        $this->assertTrue($component->whenOnlineArmed);
    }

    public function test_reconnecting_twice_reports_the_one_shot_only_once(): void
    {
        Network::fake(['online' => false, 'type' => 'none', 'metered' => false]);

        $component = new Connectivity;
        $component->mount();

        $component->onNetworkStatus(true, 'wifi');
        $component->onNetworkStatus(true, 'mobile');

        $runs = array_filter(
            $component->log,
            static fn (string $line): bool => $line === 'whenOnline() ran once, as promised',
        );

        $this->assertCount(1, $runs);
        $this->assertFalse($component->whenOnlineArmed);
    }
}
