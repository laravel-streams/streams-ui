<?php

namespace Streams\Ui\Tests\Livewire\Pages;

use Livewire\Livewire;
use Streams\Ui\Tests\UiTestCase;
use Streams\Ui\Tests\Fixtures\EmptyPanelPage;
use Streams\Ui\Tests\Fixtures\ComposedPanelPage;
use Streams\Ui\Livewire\Pages\ListEntries;
use Streams\Ui\Livewire\Pages\CreateEntry;
use Streams\Ui\Livewire\Pages\EditEntry;
use Streams\Ui\Livewire\Pages\PanelPage;

/**
 * ADR 0019 rule 1: a page extends the Streams UI panel page and composes its
 * screen through getComponents(). The view that renders those components now
 * ships inside the package, so a freshly onboarded app renders panel pages
 * without running `vendor:publish --tag=ui`.
 *
 * Before the fix a rule-1 page died in render() on the uninitialised
 * Page::$view static ("Typed static property Page::$view must not be accessed
 * before initialization"), and the built-in resource pages pointed at
 * ui::pages.* — a path that stopped existing when those views moved to
 * ui::livewire.pages.*. Both are the fresh-app panel-page 500.
 */
class PanelPageDefaultViewTest extends UiTestCase
{
    private function declaredView(string $class): string
    {
        $property = new \ReflectionProperty($class, 'view');
        $property->setAccessible(true);

        return $property->getValue();
    }

    /** @test */
    public function the_panel_page_declares_a_default_view()
    {
        $this->assertSame('ui::livewire.pages.panel', $this->declaredView(PanelPage::class));
    }

    /** @test */
    public function the_default_component_view_ships_inside_the_package()
    {
        $shipped = realpath(__DIR__.'/../../../resources/views/livewire/pages/panel.blade.php');

        $this->assertFileExists($shipped);

        $this->assertSame(
            $shipped,
            realpath(app('view')->getFinder()->find('ui::livewire.pages.panel')),
            'The default component view must resolve from the package, not a published app copy.'
        );
    }

    /**
     * Every view the `ui` publish tag lands under views/vendor/ui sits in a
     * SUBDIRECTORY (the tag maps resources/views/ -> that path and preserves
     * structure; the package ships zero top-level .blade.php), so a top-level
     * glob sees nothing whether or not views were published. Observe the
     * directory recursively instead, otherwise this premise guard reports
     * success in exactly the published state it exists to exclude.
     */
    private function publishedUiViews(): array
    {
        $directory = resource_path('views/vendor/ui');

        if (! is_dir($directory)) {
            return [];
        }

        $published = [];

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if ($file->isFile() && str_ends_with($file->getFilename(), '.blade.php')) {
                $published[] = str_replace($directory.DIRECTORY_SEPARATOR, '', $file->getPathname());
            }
        }

        sort($published);

        return $published;
    }

    /** @test */
    public function the_app_has_no_published_ui_views()
    {
        // Premise for the rendering tests below: nothing has been published,
        // which is exactly the state of a freshly onboarded app.
        $published = $this->publishedUiViews();

        $this->assertEmpty(
            $published,
            'This suite must prove rendering with no published views, but '
            .count($published).' view(s) are published under '
            .'resources/views/vendor/ui (first: '.($published[0] ?? '-').'). '
            .'Delete that directory to restore the fresh-app state this suite asserts.'
        );
    }

    /** @test */
    public function the_ui_namespace_resolves_to_the_package_not_a_published_copy()
    {
        // The published directory is only preferred because
        // ServiceProvider::loadViewsFrom() prepends it to the namespace hints
        // when it exists at boot. Assert the hints actually point at the
        // package, so the rendering tests below cannot silently be reading an
        // app copy. getHints() takes no argument on this Laravel version.
        $packageViews = realpath(__DIR__.'/../../../resources/views');

        $hints = app('view')->getFinder()->getHints()['ui'] ?? [];

        // Asserted first so a missing namespace cannot pass this test by the
        // loop below never running.
        $this->assertNotEmpty($hints, 'The ui view namespace is not registered at all.');

        foreach ($hints as $hint) {
            $resolved = realpath($hint);

            $this->assertNotNull(
                $resolved,
                'The ui namespace hint ['.$hint.'] does not exist on disk.'
            );

            $this->assertSame(
                $packageViews,
                $resolved,
                'The ui namespace must resolve from the package, not a published app copy.'
            );
        }
    }

    /** @test */
    public function a_composed_page_renders_its_components_with_no_published_views()
    {
        $html = Livewire::test(ComposedPanelPage::class)->html();

        $this->assertStringContainsString('Composed Panel Heading', $html);
        $this->assertStringContainsString('Composed Card Body', $html);
    }

    /** @test */
    public function a_page_composing_nothing_renders_instead_of_erroring()
    {
        $this->assertStringContainsString(
            'panel-page',
            Livewire::test(EmptyPanelPage::class)->html()
        );
    }

    /** @test */
    public function the_fixture_page_follows_adr_0019_rule_1()
    {
        // Guards the premise of the tests above: the fixture composes through
        // getComponents() and inherits the default view instead of declaring one.
        $this->assertInstanceOf(PanelPage::class, new ComposedPanelPage());

        $declaring = (new \ReflectionClass(ComposedPanelPage::class))
            ->getProperty('view')->getDeclaringClass()->getName();

        $this->assertSame(PanelPage::class, $declaring);
    }

    /** @test */
    public function the_resource_pages_point_at_shipped_views()
    {
        foreach ([ListEntries::class, CreateEntry::class, EditEntry::class] as $page) {
            $view = $this->declaredView($page);

            $this->assertTrue(
                view()->exists($view),
                "{$page} declares view [{$view}], which the package does not ship — fresh apps 500."
            );
        }
    }
}
