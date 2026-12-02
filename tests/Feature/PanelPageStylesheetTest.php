<?php

namespace Streams\Ui\Tests\Feature;

use Streams\Ui\Tests\UiTestCase;
use Streams\Ui\Support\Facades\UI;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Route;
use Streams\Ui\Builders\Panels\Panel;
use Streams\Ui\Tests\Fixtures\EmptyPanelPage;

/**
 * The panel layout is styled by the application's own bundle:
 * `layouts/partials/head.blade.php` calls `@vite(['resources/js/app.js'])` and
 * Laravel turns whatever CSS that bundle reports into <link rel="stylesheet">
 * tags. A freshly onboarded app has no manifest, so every other HTTP test here
 * calls withoutVite() to get past it (see FreshPanelPageRenderTest). This test
 * is the other half: given the manifest `npm run build` is documented to
 * produce (docs/installation.md), the panel page response links a stylesheet.
 *
 * The package cannot run the app's build, so the manifest is a fixture. It is
 * written to a scratch public path rather than to the test app's real `public/`
 * directory, and deleted in tearDown().
 */
class PanelPageStylesheetTest extends UiTestCase
{
    private string $publicPath;

    protected function getEnvironmentSetUp($app): void
    {
        $this->publicPath = __DIR__.'/../../.scratch/streams-ui-vite-'.bin2hex(random_bytes(8));

        $app->usePublicPath($this->publicPath);
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            (new Filesystem)->deleteDirectory($this->publicPath);
        }
    }

    /** @test */
    public function the_response_links_a_built_stylesheet()
    {
        $html = $this->renderPanelPage();

        $this->assertMatchesRegularExpression(
            '/<link[^>]+rel="stylesheet"[^>]+href="[^"]+\.css"/',
            $html,
            'The panel layout did not link a stylesheet — `@vite` emitted no CSS tag.'
        );
    }

    /** @test */
    public function the_linked_stylesheet_is_the_css_the_manifest_reports_for_the_bundle()
    {
        $html = $this->renderPanelPage();

        // The layout asks for the JS entry; the stylesheet is the Tailwind CSS
        // Vite extracted from it, so the href is the built asset and not the
        // source path the manifest lists as its `src`.
        $this->assertStringContainsString('/build/assets/app.css', $html);
        $this->assertStringNotContainsString('resources/css/app.css', $html);
    }

    private function renderPanelPage(): string
    {
        $this->writeFixtureManifest();

        UI::panel(Panel::make('admin')->default()->path('admin')->pages([EmptyPanelPage::class]));

        require __DIR__.'/../../resources/routes/web.php';

        $registered = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri())
            ->all();

        $this->assertContains('admin/empty-panel-page', $registered, 'The panel page route was not registered.');

        $response = $this->get('/admin/empty-panel-page');

        $response->assertOk();

        return $response->getContent();
    }

    /**
     * The shape a default Laravel build writes for the setup the docs describe:
     * `resources/js/app.js` is the input, it imports the Tailwind entry
     * `resources/css/app.css`, and the manifest reports that CSS on the entry.
     */
    private function writeFixtureManifest(): void
    {
        $files = new Filesystem;

        $files->ensureDirectoryExists($this->publicPath.'/build/assets');

        $files->put($this->publicPath.'/build/manifest.json', json_encode([
            'resources/css/app.css' => [
                'file' => 'assets/app.css',
                'src' => 'resources/css/app.css',
                'isEntry' => true,
            ],
            'resources/js/app.js' => [
                'file' => 'assets/app.js',
                'src' => 'resources/js/app.js',
                'isEntry' => true,
                'css' => ['assets/app.css'],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }
}
