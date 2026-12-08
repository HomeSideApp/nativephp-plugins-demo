<?php

namespace Tests\Stack;

use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

/**
 * The two Inertia stack pages, proven without an Inertia adapter: the stack's
 * route renders a Blade root that carries the page object and loads the Vite
 * entry, which is exactly what the adapter would consume in a real app.
 */
final class InertiaTest extends TestCase
{
    /**
     * @var array<string, array{adapter: string, route: string, entry: string, root: string}>
     */
    private const STACKS = [
        'inertia-vue' => [
            'adapter' => '@inertiajs/vue3',
            'route' => '/stacks/inertia-vue',
            'entry' => 'stacks/inertia-vue/resources/js/app.js',
            'root' => '<div id="app" data-page=',
        ],
        'inertia-react' => [
            'adapter' => '@inertiajs/react',
            'route' => '/stacks/inertia-react',
            'entry' => 'stacks/inertia-react/resources/js/app.tsx',
            'root' => '<div id="root" data-page=',
        ],
    ];

    private string $hotDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        // @vite() wants either a build manifest or a "hot" file. The manifest only
        // exists after `npm run build`, so a hot file in a temp directory makes the
        // directive render the entry tags this test asserts on.
        $this->hotDirectory = sys_get_temp_dir().'/stacks-vite-hot-'.bin2hex(random_bytes(6));

        mkdir($this->hotDirectory);
        file_put_contents($this->hotDirectory.'/hot', 'http://localhost:5173');

        Vite::useHotFile($this->hotDirectory.'/hot');
    }

    protected function tearDown(): void
    {
        unlink($this->hotDirectory.'/hot');
        rmdir($this->hotDirectory);

        parent::tearDown();
    }

    public function test_the_vue_stack_page_is_routed_and_renders_its_root_element(): void
    {
        $this->assertStackRenders('inertia-vue');
    }

    public function test_the_react_stack_page_is_routed_and_renders_its_root_element(): void
    {
        $this->assertStackRenders('inertia-react');
    }

    private function assertStackRenders(string $stack): void
    {
        $config = self::STACKS[$stack];

        if (! is_dir(base_path('node_modules/'.$config['adapter']))) {
            $this->markTestSkipped("{$config['adapter']} is not installed; run `npm install` first.");
        }

        require base_path("stacks/{$stack}/routes/web.php");

        $response = $this->get($config['route']);

        $response->assertOk();
        $response->assertSee($config['root'], false);
        $response->assertSee($config['entry'], false);
    }
}
