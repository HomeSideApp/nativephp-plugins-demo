<?php

namespace Tests\Feature;

use App\NativeComponents\Connectivity;
use App\NativeComponents\Updater;
use App\NativeComponents\Vision;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * NativePHP only loads `routes/mobile.php` while it runs for a device, under
 * Jump, or in a test; that is why `route:list` on its own shows nothing. A test
 * is the cheapest place to prove the two screens are wired.
 */
class NativeScreensTest extends TestCase
{
    public function test_the_native_screens_are_routed(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())
            ->map(static fn ($route): string => $route->uri())
            ->all();

        $this->assertContains('updater', $uris);
        $this->assertContains('connectivity', $uris);
        $this->assertContains('vision', $uris);
    }

    public function test_both_components_and_views_exist(): void
    {
        $this->assertTrue(class_exists(Updater::class));
        $this->assertTrue(class_exists(Connectivity::class));
        $this->assertTrue(class_exists(Vision::class));

        $this->assertTrue(view()->exists('native.updater'));
        $this->assertTrue(view()->exists('native.connectivity'));
        $this->assertTrue(view()->exists('native.vision'));
    }
}
