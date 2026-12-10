<?php

namespace Tests\Feature;

use App\NativeComponents\Connectivity;
use HomeSide\Network\Events\NetworkStatusChanged;
use HomeSide\Network\Network;
use Tests\TestCase;

/**
 * The one-shot `whenOnline()` is drained by the plugin's own listener, outside
 * the component, so the instance that pressed the button is not the instance
 * that renders afterwards.
 *
 * The test builds two components on purpose: the first one arms the callback and
 * is captured by the closure, the second one is what a later turn renders with
 * the persisted state. The flag used to stay armed forever because the closure
 * wrote to the first one.
 */
class ConnectivityWhenOnlineTest extends TestCase
{
    protected function tearDown(): void
    {
        Network::reset();

        parent::tearDown();
    }

    public function test_the_armed_flag_clears_on_the_instance_that_renders(): void
    {
        Network::fake(['online' => false, 'type' => 'none', 'metered' => false]);

        // The turn where the user pressed "Arm whenOnline()".
        $armed = new Connectivity;
        $armed->mount();
        $this->assertTrue($armed->whenOnlineArmed);

        // A later turn: the runtime restores the state into a fresh instance.
        $live = new Connectivity;
        $live->whenOnlineArmed = true;

        // The connection comes back and the plugin drains its callbacks.
        Network::handleStatusChange(new NetworkStatusChanged(true, 'wifi'));

        $live->render();

        $this->assertFalse($live->whenOnlineArmed);
        $this->assertContains('whenOnline() ran once, as promised', $live->log);
    }

    public function test_an_offline_event_leaves_it_armed(): void
    {
        Network::fake(['online' => false, 'type' => 'none', 'metered' => false]);

        $armed = new Connectivity;
        $armed->mount();

        $live = new Connectivity;
        $live->whenOnlineArmed = true;

        Network::handleStatusChange(new NetworkStatusChanged(false, 'none'));
        $live->render();

        $this->assertTrue($live->whenOnlineArmed);
    }
}
