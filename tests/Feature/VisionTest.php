<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\NativeComponents\Updater;
use App\NativeComponents\Vision as VisionScreen;
use App\Providers\NativeServiceProvider;
use HomeSide\Vision\Events\CodeScanned;
use HomeSide\Vision\Events\CodesDetected;
use HomeSide\Vision\Events\RecognitionFailed;
use HomeSide\Vision\Events\ScanCancelled;
use HomeSide\Vision\Events\ScanFailed;
use HomeSide\Vision\Events\TextRecognized;
use HomeSide\Vision\VisionServiceProvider;
use Illuminate\Support\Facades\Route;
use Native\Mobile\Events\Gallery\MediaSelected;
use Native\Mobile\Plugins\PluginDiscovery;
use Native\Mobile\Providers\CameraServiceProvider;
use Native\Mobile\Testing\Native;
use Tests\TestCase;

/**
 * The Vision screen is the plugin's manual test bench: every section calls one
 * bridge function and every result arrives as a native event. The harness
 * drives the same lifecycle the device runloop does, so these tests pin the
 * bridge payloads and the event-to-screen contract without a device.
 */
class VisionTest extends TestCase
{
    private string $image = '';

    protected function setUp(): void
    {
        parent::setUp();

        $path = tempnam(sys_get_temp_dir(), 'vision-demo-');
        $this->assertNotFalse($path);
        $this->image = $path;
    }

    protected function tearDown(): void
    {
        if ($this->image !== '' && is_file($this->image)) {
            @unlink($this->image);
        }

        parent::tearDown();
    }

    public function test_the_vision_screen_wraps_every_section_in_a_scroll_view(): void
    {
        $tree = Native::test(VisionScreen::class, platform: 'android')->tree();
        $scrolls = $this->findNodesByType($tree, 'scroll_view');

        $this->assertCount(1, $scrolls, 'Vision screen must render exactly one scroll_view container.');

        $texts = $this->visibleTexts($scrolls[0]);

        foreach ([
            'Escanear en vivo',
            'Escanear imagen',
            'Elegir imagen para escanear',
            'OCR',
            'Elegir imagen para OCR',
            'Registro de eventos',
            'Limpiar',
            '← Back to updates',
        ] as $label) {
            $this->assertContains($label, $texts, "Section [{$label}] is outside the scroll view.");
        }
    }

    public function test_the_vision_screen_is_routed_and_renders_every_section(): void
    {
        $uris = collect(Route::getRoutes()->getRoutes())
            ->map(static fn ($route): string => $route->uri())
            ->all();

        $this->assertContains('vision', $uris);

        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->assertSee('Escanear en vivo')
            ->assertSee('Escanear imagen')
            ->assertSee('OCR')
            ->assertSee('Registro de eventos')
            ->assertSee('Escanear')
            ->assertSee('Cancelar')
            ->assertSee('Limpiar');
    }

    public function test_the_gallery_picker_plugin_is_allowlisted_and_discovered(): void
    {
        $allowlist = (new NativeServiceProvider($this->app))->plugins();

        $this->assertContains(CameraServiceProvider::class, $allowlist);
        $this->assertContains(VisionServiceProvider::class, $allowlist);

        $plugins = (new PluginDiscovery(app('files'), base_path()))->discover();

        $camera = $plugins->firstWhere('name', 'nativephp/mobile-camera');
        $this->assertNotNull($camera);
        $this->assertSame('Camera', $camera->getNamespace());
        $this->assertContains(
            'Camera.PickMedia',
            array_column($camera->getBridgeFunctions(), 'name'),
        );

        $vision = $plugins->firstWhere('name', 'homeside/nativephp-vision');
        $this->assertNotNull($vision);
        $this->assertSame('HomeSideVision', $vision->getNamespace());
    }

    public function test_the_app_permission_strings_cover_camera_and_gallery(): void
    {
        $permissions = config('nativephp.permissions');

        $this->assertIsArray($permissions);
        $this->assertArrayHasKey('NSCameraUsageDescription', $permissions);
        $this->assertArrayHasKey('NSPhotoLibraryUsageDescription', $permissions);
    }

    public function test_the_updater_screen_links_to_the_vision_screen(): void
    {
        Native::test(Updater::class, platform: 'android')
            ->tap('Vision →')
            ->assertNavigatedTo('/vision');
    }

    public function test_the_vision_screen_links_back_to_the_updater(): void
    {
        Native::test(VisionScreen::class, platform: 'android')
            ->tap('← Back to updates')
            ->assertNavigatedTo('/updater');
    }

    public function test_the_updater_screen_keeps_its_connectivity_link(): void
    {
        Native::test(Updater::class, platform: 'android')
            ->tap('Connectivity →')
            ->assertNavigatedTo('/connectivity');
    }

    public function test_the_scan_button_dispatches_vision_scan_with_the_expected_payload(): void
    {
        $bridge = Native::fakeBridge();
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->tap('Escanear');

        $calls = $bridge->callsTo('Vision.Scan');
        $this->assertCount(1, $calls);

        $payload = $calls[0]['params'];
        $this->assertSame('demo-scan', $payload['id']);
        $this->assertSame(['qr'], $payload['formats']);
        $this->assertFalse($payload['continuous']);
        $this->assertFalse($payload['torch']);
        $this->assertIsString($payload['prompt']);
        $this->assertNotSame('', $payload['prompt']);
    }

    public function test_the_format_selector_changes_the_formats_sent_to_vision_scan(): void
    {
        $bridge = Native::fakeBridge();
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->tap('EAN-13')->tap('Escanear');
        $screen->tap('All')->tap('Escanear');

        $calls = $bridge->callsTo('Vision.Scan');
        $this->assertCount(2, $calls);
        $this->assertSame(['ean13'], $calls[0]['params']['formats']);
        $this->assertSame(['all'], $calls[1]['params']['formats']);
    }

    public function test_the_cancel_button_dispatches_vision_cancel_for_the_demo_scan(): void
    {
        $bridge = Native::fakeBridge();
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->tap('Cancelar');

        $calls = $bridge->callsTo('Vision.Cancel');
        $this->assertCount(1, $calls);
        $this->assertSame(['id' => 'demo-scan'], $calls[0]['params']);
    }

    public function test_picking_an_image_dispatches_vision_scan_image_with_the_selected_formats(): void
    {
        $bridge = Native::fakeBridge();
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->tap('Elegir imagen para escanear');

        $picks = $bridge->callsTo('Camera.PickMedia');
        $this->assertCount(1, $picks);
        $pick = $picks[0]['params'];
        $this->assertSame('image', $pick['mediaType']);
        $this->assertFalse($pick['multiple']);
        $this->assertSame(1, $pick['maxItems']);
        $this->assertSame('demo-image-picker', $pick['id']);
        $this->assertSame(MediaSelected::class, $pick['event']);

        $screen->tap('EAN-13');
        $screen->emitNative(MediaSelected::class, [
            'success' => true,
            'files' => [['path' => $this->image]],
            'count' => 1,
            'id' => 'demo-image-picker',
        ]);

        $calls = $bridge->callsTo('Vision.ScanImage');
        $this->assertCount(1, $calls);
        $this->assertSame('demo-image', $calls[0]['params']['id']);
        $this->assertSame($this->image, $calls[0]['params']['path']);
        $this->assertSame(['ean13'], $calls[0]['params']['formats']);
    }

    public function test_picking_an_image_for_ocr_dispatches_vision_recognize_text(): void
    {
        $bridge = Native::fakeBridge();
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->tap('Elegir imagen para OCR');

        $picks = $bridge->callsTo('Camera.PickMedia');
        $this->assertCount(1, $picks);
        $this->assertSame('demo-ocr-picker', $picks[0]['params']['id']);
        $this->assertSame(MediaSelected::class, $picks[0]['params']['event']);

        $screen->emitNative(MediaSelected::class, [
            'success' => true,
            'files' => [['path' => $this->image]],
            'count' => 1,
            'id' => 'demo-ocr-picker',
        ]);

        $calls = $bridge->callsTo('Vision.RecognizeText');
        $this->assertCount(1, $calls);
        $this->assertSame('demo-ocr', $calls[0]['params']['id']);
        $this->assertSame($this->image, $calls[0]['params']['path']);
        $this->assertSame(['es', 'en'], $calls[0]['params']['languages']);
        $this->assertFalse($calls[0]['params']['languageCorrection']);
    }

    public function test_code_scanned_appends_code_format_and_timestamp_to_the_log(): void
    {
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->emitNative(CodeScanned::class, [
            'id' => 'demo-scan',
            'data' => 'https://example.com',
            'format' => 'qr',
        ]);

        $log = $screen->get('log');
        $this->assertCount(1, $log);
        $this->assertMatchesRegularExpression('/^\d{2}:\d{2}:\d{2} — /', $log[0]);
        $this->assertStringContainsString('CodeScanned', $log[0]);
        $this->assertStringContainsString('https://example.com', $log[0]);
        $this->assertStringContainsString('qr', $log[0]);

        $screen->assertSee('CodeScanned')->assertSee('https://example.com');
    }

    public function test_scan_cancelled_and_scan_failed_are_logged(): void
    {
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->emitNative(ScanCancelled::class, ['id' => 'demo-scan']);
        $screen->emitNative(ScanFailed::class, [
            'id' => 'demo-scan',
            'reason' => ScanFailed::CAMERA_PERMISSION_DENIED,
        ]);

        $log = implode("\n", $screen->get('log'));
        $this->assertStringContainsString('ScanCancelled', $log);
        $this->assertStringContainsString('demo-scan', $log);
        $this->assertStringContainsString('ScanFailed', $log);
        $this->assertStringContainsString('CAMERA_PERMISSION_DENIED', $log);

        $screen->assertSee('CAMERA_PERMISSION_DENIED');
    }

    public function test_codes_detected_logs_and_renders_the_detected_codes(): void
    {
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->emitNative(CodesDetected::class, [
            'id' => 'demo-image',
            'path' => $this->image,
            'codes' => [
                ['data' => 'ABC-123', 'format' => 'code128'],
                ['data' => 'https://example.com', 'format' => 'qr'],
            ],
        ]);

        $log = implode("\n", $screen->get('log'));
        $this->assertStringContainsString('CodesDetected', $log);
        $this->assertStringContainsString('ABC-123', $log);
        $this->assertStringContainsString('code128', $log);

        $this->assertCount(2, $screen->get('imageCodes'));

        $screen->assertSee('ABC-123')
            ->assertSee('code128')
            ->assertSee('https://example.com')
            ->assertSee('qr');
    }

    public function test_codes_detected_without_codes_shows_sin_codigos(): void
    {
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->emitNative(CodesDetected::class, [
            'id' => 'demo-image',
            'path' => $this->image,
            'codes' => [],
        ]);

        $screen->assertSee('sin códigos');

        $this->assertStringContainsString('CodesDetected', implode("\n", $screen->get('log')));
        $this->assertStringContainsString('sin códigos', implode("\n", $screen->get('log')));
    }

    public function test_text_recognized_logs_and_renders_the_text_and_line_count(): void
    {
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $lines = [
            ['text' => 'Hola', 'box' => ['x' => 1, 'y' => 2, 'width' => 30, 'height' => 10]],
            ['text' => 'Mundo', 'box' => ['x' => 1, 'y' => 14, 'width' => 34, 'height' => 10]],
        ];

        $screen->emitNative(TextRecognized::class, [
            'id' => 'demo-ocr',
            'path' => $this->image,
            'text' => "Hola\nMundo",
            'lines' => $lines,
            'width' => 640,
            'height' => 480,
        ]);

        $this->assertSame("Hola\nMundo", $screen->get('ocrText'));
        $this->assertSame(2, $screen->get('ocrLineCount'));

        $log = implode("\n", $screen->get('log'));
        $this->assertStringContainsString('TextRecognized', $log);
        $this->assertStringContainsString('2', $log);

        $screen->assertSee('Hola')->assertSee('Mundo')->assertSee('2 línea(s)');
    }

    public function test_recognition_failed_is_logged_and_shown(): void
    {
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->emitNative(RecognitionFailed::class, [
            'id' => 'demo-ocr',
            'reason' => RecognitionFailed::UNREADABLE_IMAGE,
        ]);

        $log = implode("\n", $screen->get('log'));
        $this->assertStringContainsString('RecognitionFailed', $log);
        $this->assertStringContainsString('UNREADABLE_IMAGE', $log);

        $this->assertSame('UNREADABLE_IMAGE', $screen->get('ocrNotice'));
        $screen->assertSee('UNREADABLE_IMAGE');
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<array<string, mixed>>
     */
    private function findNodesByType(array $node, string $type): array
    {
        $found = [];

        if (($node['type'] ?? null) === $type) {
            $found[] = $node;
        }

        foreach ($node['children'] ?? [] as $child) {
            $found = array_merge($found, $this->findNodesByType($child, $type));
        }

        return $found;
    }

    /**
     * @param  array<string, mixed>  $node
     * @return list<string>
     */
    private function visibleTexts(array $node): array
    {
        $texts = [];

        foreach (['text', 'label', 'title', 'subtitle', 'placeholder', 'value', 'alt', 'a11y_label', 'headline', 'supporting', 'overline', 'heading'] as $key) {
            $value = $node['props'][$key] ?? null;

            if (is_string($value) && $value !== '') {
                $texts[] = $value;
            }
        }

        foreach ($node['children'] ?? [] as $child) {
            $texts = array_merge($texts, $this->visibleTexts($child));
        }

        return $texts;
    }

    public function test_limpiar_clears_the_event_log_and_results(): void
    {
        $screen = Native::test(VisionScreen::class, platform: 'android');

        $screen->emitNative(CodeScanned::class, [
            'id' => 'demo-scan',
            'data' => 'ABC',
            'format' => 'qr',
        ]);
        $screen->emitNative(CodesDetected::class, [
            'id' => 'demo-image',
            'path' => $this->image,
            'codes' => [['data' => 'XYZ', 'format' => 'code128']],
        ]);
        $screen->emitNative(TextRecognized::class, [
            'id' => 'demo-ocr',
            'path' => $this->image,
            'text' => 'Hola',
            'lines' => [['text' => 'Hola', 'box' => ['x' => 0, 'y' => 0, 'width' => 1, 'height' => 1]]],
            'width' => 10,
            'height' => 10,
        ]);

        $this->assertNotEmpty($screen->get('log'));
        $this->assertNotEmpty($screen->get('imageCodes'));
        $this->assertNotNull($screen->get('ocrText'));

        $screen->tap('Limpiar');

        $this->assertSame([], $screen->get('log'));
        $this->assertSame([], $screen->get('imageCodes'));
        $this->assertNull($screen->get('ocrText'));
        $this->assertSame(0, $screen->get('ocrLineCount'));
        $this->assertSame('', $screen->get('imageNotice'));
        $this->assertSame('', $screen->get('ocrNotice'));

        $screen->assertDontSee('ABC')
            ->assertDontSee('XYZ')
            ->assertDontSee('Hola')
            ->assertSee('Todavía no hay eventos');
    }
}
