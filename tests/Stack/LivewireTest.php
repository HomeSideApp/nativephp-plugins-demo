<?php

namespace Tests\Stack;

use Composer\InstalledVersions;
use HomeSide\Network\Network;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;
use Native\Mobile\Testing\Native;
use Stacks\Livewire\UpdaterCard;
use Tests\TestCase;

/**
 * One test, both Livewire majors: the component is identical in
 * `stacks/livewire-3` and `stacks/livewire-4`, so this file picks the stack
 * that matches the `livewire/livewire` constraint currently installed (CI
 * installs `^3` in one job and `^4` in the other) and skips when Livewire is
 * not installed at all.
 */
final class LivewireTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(Livewire::class)) {
            $this->markTestSkipped(
                'livewire/livewire is not installed; the livewire-3 and livewire-4 CI jobs install one major each.'
            );
        }

        require_once base_path('stacks/livewire-'.$this->installedMajor().'/src/UpdaterCard.php');

        // The component carries #[Layout('stacks-livewire::layout')], which
        // `routes/web.php` registers in a real app; the test mounts the component
        // directly, so it registers the same namespace itself.
        View::addNamespace('stacks-livewire', base_path('stacks/livewire-'.$this->installedMajor().'/resources/views'));

        // `ApkUpdater::isSupported()` reads the platform the device reports, and
        // answers `unsupported_platform` without ever touching the bridge off a
        // device. The core docs name NATIVEPHP_PLATFORM as the test seam.
        putenv('NATIVEPHP_PLATFORM=android');
    }

    protected function tearDown(): void
    {
        putenv('NATIVEPHP_PLATFORM');
        Network::reset();

        parent::tearDown();
    }

    public function test_a_livewire_component_calls_the_plugins_through_the_bridge(): void
    {
        $bridge = Native::fakeBridge()->withApkUpdaterDownloaded(id: '7');

        Network::fake(['online' => true, 'type' => 'wifi', 'metered' => false]);

        $component = Livewire::test(UpdaterCard::class);

        $component
            ->assertSet('online', true)
            ->assertSee('Online.');

        $component
            ->call('check')
            ->assertSet('downloadId', '7')
            ->assertSet('state', 'enqueued')
            ->assertSee('Download enqueued as #7');

        $bridge->assertCalled('ApkUpdater.Download', static function (array $params): bool {
            return ($params['url'] ?? null) === UpdaterCard::UPDATE_URL
                && ($params['file_name'] ?? null) === 'demo.apk'
                && ($params['title'] ?? null) === 'Plugins demo';
        });
    }

    private function installedMajor(): string
    {
        $version = InstalledVersions::getPrettyVersion('livewire/livewire')
            ?? InstalledVersions::getVersion('livewire/livewire')
            ?? '';

        $major = explode('.', ltrim($version, 'v'))[0];

        if (! in_array($major, ['3', '4'], true)) {
            $this->markTestSkipped("Unsupported livewire/livewire version [{$version}].");
        }

        return $major;
    }
}
