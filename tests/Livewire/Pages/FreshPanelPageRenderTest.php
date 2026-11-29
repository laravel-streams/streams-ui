<?php

namespace Streams\Ui\Tests\Livewire\Pages;

use BladeUI\Icons\Factory as IconFactory;
use Illuminate\Support\Facades\Route;
use Symfony\Component\Finder\Finder;
use Streams\Ui\Tests\UiTestCase;
use Streams\Ui\Support\Facades\UI;
use Streams\Ui\Builders\Panels\Panel;
use Streams\Ui\Tests\Fixtures\OwnViewPanelPage;
use Streams\Ui\Tests\Fixtures\ComposedPanelPage;

/**
 * A freshly onboarded app — no published views, nothing generated — must be
 * able to render a panel page over HTTP. The 500 that started this had several
 * causes stacked on top of each other, so this covers the whole render path
 * rather than only the view resolution that started it.
 *
 * The only thing simulated here is withoutVite(): a built Vite manifest is the
 * app's own `npm run build` step, not something the package can ship.
 */
class FreshPanelPageRenderTest extends UiTestCase
{
    private function render(string $page, string $url)
    {
        $this->withoutVite();

        UI::panel(Panel::make('admin')->default()->path('admin')->pages([$page]));

        require __DIR__.'/../../../resources/routes/web.php';

        $registered = collect(Route::getRoutes()->getRoutes())
            ->map(fn ($route) => $route->uri())
            ->all();

        $this->assertContains(ltrim($url, '/'), $registered, 'The panel page route was not registered.');

        $response = $this->get($url);

        $response->assertOk();

        return $response->getContent();
    }

    /** @test */
    public function a_composed_page_renders_over_http()
    {
        $html = $this->render(ComposedPanelPage::class, '/admin/composed-panel-page');

        $this->assertStringContainsString('Composed Panel Heading', $html);
        $this->assertStringContainsString('Composed Card Body', $html);
    }

    /** @test */
    public function the_panel_chrome_renders_around_it()
    {
        $html = $this->render(ComposedPanelPage::class, '/admin/composed-panel-page');

        // Sidebar, topbar and nav all render icons and partials that previously
        // threw. If the chrome stops rendering, the page is still a 500.
        $this->assertStringContainsString('sidebar', $html);
        $this->assertStringContainsString('ui-brand', $html);
        $this->assertStringContainsString('<svg', $html);
    }

    /** @test */
    public function a_page_with_its_own_view_renders_over_http()
    {
        $this->app['view']->addLocation(__DIR__.'/../../Fixtures/views');

        $html = $this->render(OwnViewPanelPage::class, '/admin/own-view-page');

        $this->assertStringContainsString('Test View Content', $html);
    }

    /** @test */
    public function the_live_update_helpers_are_inlined()
    {
        // These are read from the package at render time. Resolving them from a
        // view's __DIR__ points at storage/framework/views and threw for every
        // panel page, so assert the real code landed in the document.
        $html = $this->render(ComposedPanelPage::class, '/admin/composed-panel-page');

        $this->assertStringContainsString('window.streamsRefreshOn', $html);
        $this->assertStringContainsString('window.streamsLogTail', $html);
    }

    /** @test */
    public function every_hardcoded_icon_reference_resolves()
    {
        /** @var IconFactory $icons */
        $icons = app(IconFactory::class);

        $referenced = [];

        $files = Finder::create()->files()->name('*.blade.php')->in(__DIR__.'/../../../resources/views');

        foreach ($files as $file) {
            // Only literal references; dynamic ones come from app-supplied config.
            preg_match_all("/@svg\(\s*'([^']+)'/", file_get_contents($file), $matches);

            foreach ($matches[1] as $name) {
                $referenced[$name][] = $file->getRelativePathname();
            }
        }

        $this->assertNotEmpty($referenced, 'Expected the panel chrome to reference icons.');

        foreach ($referenced as $name => $files) {
            try {
                $icons->svg($name)->toHtml();
            } catch (\Throwable $e) {
                $this->fail(
                    "@svg('{$name}') in ".implode(', ', array_unique($files)).
                    ' references an icon set the package does not depend on — every page that renders it 500s.'
                );
            }
        }
    }
}
