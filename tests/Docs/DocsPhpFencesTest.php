<?php

namespace Streams\Ui\Tests\Docs;

use Throwable;
use ReflectionClass;
use RecursiveIteratorIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use Illuminate\Support\Facades\Facade;

/**
 * Contract for every ```php fence in docs/ — the folder streams.dev publishes as
 * /docs/ui/{id} by copying it wholesale (`php artisan docs:sync`).
 *
 * FormsDocExamplesTest pins docs/forms.md alone. The same broken example shipped on
 * other pages of the same corpus, and nothing here looked at those pages: `Field::make()
 * ->input()` was documented on three more, and a reader who copies any of them gets a
 * fatal on their own machine. This test widens that contract to all 22 pages so a new
 * page cannot ship an example this package cannot run.
 *
 * Nothing boots. The builders are plain classes, so the composer autoloader and
 * reflection are enough — no container, no database, no app. Every `Class::method(`
 * reference inside a fence has its short name resolved through the PSR-4 tree
 * (`Streams\Ui\` => src/), and class_exists() plus method_exists() prove a reader can
 * call it against the 1.0 API.
 *
 * Two things are deliberately not this package's API and are named rather than quietly
 * skipped: classes the reader writes themselves (READER_SIDE_CLASSES), and Laravel's own
 * facades (FRAMEWORK_CLASSES). A facade is checked against the class it proxies, because
 * method_exists() cannot see through __callStatic. Anything else that cannot be proven
 * is reported in KNOWN_GAPS — an explicit list the test compares against, so a new
 * broken reference fails and a repaired one cannot stay listed.
 */
class DocsPhpFencesTest extends TestCase
{
    /** Pages the lint must find, so a wrong path can never pass by matching nothing. */
    protected const ANCHOR_PAGES = ['forms', 'inputs', 'form-layouts', 'quick-start'];

    /** The corpus is 22 pages today; more pages are welcome, fewer are not. */
    protected const MINIMUM_PAGES = 22;

    /**
     * `Class::method(` — the shape a reader copies out of a fence.
     */
    protected const STATIC_CALL_PATTERN = '/\b([A-Z][A-Za-z0-9]*)::([a-z_][A-Za-z0-9_]*)\s*\(/';

    /**
     * Short name to FQCN for the classes the corpus is written around, so a page that
     * names them is checked against the intended class and not merely against any file
     * that shares the basename. Anything else is resolved from the src/ tree by path.
     */
    protected const CLASS_MAP = [
        'Container' => 'Streams\Ui\Builders\Forms\Layouts\Container',
        'Field' => 'Streams\Ui\Builders\Forms\Layouts\Field',
        'Fieldset' => 'Streams\Ui\Builders\Forms\Layouts\Fieldset',
        'Form' => 'Streams\Ui\Builders\Forms\Form',
        'Panel' => 'Streams\Ui\Builders\Panels\Panel',
        'Section' => 'Streams\Ui\Builders\Containers\Section',
        'Grid' => 'Streams\Ui\Builders\Containers\Grid',
        'SelectInput' => 'Streams\Ui\Builders\Inputs\SelectInput',
        'TextInput' => 'Streams\Ui\Builders\Inputs\TextInput',
        'TextareaInput' => 'Streams\Ui\Builders\Inputs\TextareaInput',
    ];

    /**
     * Container aliases the package's own facades return, mirrored from the service
     * provider: `UI::getFacadeAccessor()` is 'ui', aliased to UiManager in
     * UiServiceProvider::register. A facade's methods arrive through __callStatic, so
     * the promise a page makes about `UI::panel()` is only checkable on the target.
     */
    protected const FACADE_TARGETS = [
        'ui' => 'Streams\Ui\UiManager',
    ];

    /**
     * Framework classes a fence names that this package does not ship, by FQCN.
     */
    protected const FRAMEWORK_CLASSES = [
        'Route' => 'Illuminate\Support\Facades\Route',
    ];

    /**
     * Names a fence uses that belong to the reader's own application: the example
     * resource in docs/resources.md, routing.md and actions.md, and the example model in
     * docs/relation-input.md. They are never in src/, so the package check would call a
     * correct page wrong. The skip only applies while the name really is absent from
     * src/ (see resolvePackageClasses), and test_the_reader_side_names_stay_reader_side
     * fails if a name stops appearing in a fence, so the list cannot rot.
     */
    protected const READER_SIDE_CLASSES = [
        'PostResource' => 'the example app resource the corpus documents alongside Streams\Ui\Builders\Resources\Resource',
        'Person' => 'the example Eloquent model in docs/relation-input.md',
    ];

    /**
     * References the corpus makes that cannot be proven against src/ today, keyed by
     * "{page} {Class}::{method}". They are reported, not skipped: the test asserts the
     * reported set and this set are the same, so an unlisted reference fails the suite
     * and a listed one that gets fixed fails until the entry is removed.
     *
     * Follow-up, not fixed here (this task edits no page but forms.md, and no src class):
     *
     * - bulk-actions BulkActionGroup::make — src/Builders/Tables/BulkActions/
     *   BulkActionGroup.php extends Streams\Ui\Builders\Actions\ActionGroup, which does
     *   not exist in this checkout, so class_exists() raises "Class ... not found" while
     *   autoload walks the parent. The page is showing real intent: docs/bulk-actions.md
     *   needs BulkActionGroup (or the class that replaced it) reparented before the
     *   example runs. Reparenting BulkActionGroup is src work for another task.
     */
    protected const KNOWN_GAPS = [
        'bulk-actions BulkActionGroup::make' => 'src/Builders/Tables/BulkActions/BulkActionGroup.php extends the missing Streams\Ui\Builders\Actions\ActionGroup, so the class cannot load',
    ];

    protected function docsPath(): string
    {
        return dirname(__DIR__, 2).'/docs';
    }

    /**
     * Every page in docs/, keyed by entry id, so a failure names the file to open.
     *
     * @return array<string, string>
     */
    protected function pages(): array
    {
        $pages = [];

        foreach (glob($this->docsPath().'/*.md') ?: [] as $path) {
            $pages[basename($path, '.md')] = (string) file_get_contents($path);
        }

        ksort($pages);

        return $pages;
    }

    /**
     * Body lines of every ```php fence, keyed by the file line the fence opens on, so a
     * failure points at the example a reader would have copied. Same parse as
     * FormsDocExamplesTest::phpFences(), widened to a string instead of one file.
     *
     * @return array<int, string>
     */
    protected function phpFences(string $doc): array
    {
        $fences = [];
        $open = null;
        $body = [];

        foreach (preg_split('/\R/', $doc) as $index => $line) {
            $number = $index + 1;

            if (preg_match('/^\s*(```|~~~)(.*)$/', $line, $fence)) {
                if ($open === null) {
                    $open = preg_match('/^\s*php\s*$/', $fence[2]) ? $number : false;
                    $body = [];
                } elseif ($open === false) {
                    // Closing a fence the page never asked us to read.
                    $open = null;
                } else {
                    $fences[$open] = implode("\n", $body);
                    $open = null;
                }

                continue;
            }

            if ($open) {
                $body[] = $line;
            }
        }

        return $fences;
    }

    /**
     * Every `Class::method(` reference inside the PHP fences of every page.
     *
     * @return array<int, array{page: string, line: int, class: string, method: string}>
     */
    protected function staticReferences(): array
    {
        $references = [];

        foreach ($this->pages() as $page => $doc) {
            foreach ($this->phpFences($doc) as $line => $fence) {
                if (! preg_match_all(self::STATIC_CALL_PATTERN, $fence, $found, PREG_SET_ORDER)) {
                    continue;
                }

                foreach ($found as $match) {
                    $references[] = [
                        'page' => $page,
                        'line' => $line,
                        'class' => $match[1],
                        'method' => $match[2],
                    ];
                }
            }
        }

        return $references;
    }

    /**
     * Candidate FQCNs inside this package for a short class name: the map first, then
     * every src/ path that would autoload under that name. Same scan as
     * FormsDocExamplesTest::resolve(), without the single-file map.
     *
     * @return string[]
     */
    protected function resolvePackageClasses(string $short): array
    {
        $candidates = isset(self::CLASS_MAP[$short]) ? [self::CLASS_MAP[$short]] : [];

        $root = dirname(__DIR__, 2).'/src';

        if (! is_dir($root)) {
            return $candidates;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            if ($file->getBasename('.php') !== $short) {
                continue;
            }

            $relative = trim(substr($file->getPathname(), strlen($root)), '/');

            $candidates[] = 'Streams\\Ui\\'.str_replace(['/', '.php'], ['\\', ''], $relative);
        }

        return array_values(array_unique($candidates));
    }

    /**
     * The classes a reference could mean: this package's, plus a framework class or a
     * reader-side name when the page is written around one. A reader-side name is only
     * exempt while src/ does not actually ship it, so the exemption cannot hide a real
     * package class that a page started to name.
     *
     * @return array{classes: string[], outside: string|null}
     */
    protected function candidates(string $short): array
    {
        $classes = $this->resolvePackageClasses($short);

        if ($classes !== []) {
            return ['classes' => $classes, 'outside' => null];
        }

        if (isset(self::FRAMEWORK_CLASSES[$short])) {
            return ['classes' => [self::FRAMEWORK_CLASSES[$short]], 'outside' => null];
        }

        if (isset(self::READER_SIDE_CLASSES[$short])) {
            return ['classes' => [], 'outside' => self::READER_SIDE_CLASSES[$short]];
        }

        return ['classes' => [], 'outside' => null];
    }

    /**
     * class_exists() without the fatal: walking a parent class that does not exist
     * raises an Error from inside the autoloader, which is itself the finding.
     */
    protected function exists(string $class): bool
    {
        try {
            return class_exists($class);
        } catch (Throwable $e) {
            return false;
        }
    }

    /**
     * What a page may call on a class: a declared method, or, for a facade, whatever the
     * class it proxies declares or its @method annotations promise — __callStatic makes
     * method_exists() blind on a facade, and `UI::panel()` is one.
     */
    protected function declares(string $class, string $method): bool
    {
        if (method_exists($class, $method)) {
            return true;
        }

        if (! is_subclass_of($class, Facade::class)) {
            return false;
        }

        $reflection = new ReflectionClass($class);

        if (! $reflection->hasMethod('getFacadeAccessor')) {
            return false;
        }

        $accessor = $reflection->getMethod('getFacadeAccessor');
        $accessor->setAccessible(true);
        $accessor = $accessor->invoke(null);

        if (is_string($accessor) && isset(self::FACADE_TARGETS[$accessor])) {
            $accessor = self::FACADE_TARGETS[$accessor];
        }

        if (is_string($accessor) && $this->exists($accessor) && method_exists($accessor, $method)) {
            return true;
        }

        return (bool) preg_match(
            '/@method\s+static[^\n]*\b'.preg_quote($method, '/').'\s*\(/',
            (string) $reflection->getDocComment()
        );
    }

    /**
     * Every reference that cannot be proven, keyed "{page} {Class}::{method}", valued
     * with why. A reader-side name is not a gap: the reader defines it.
     *
     * @return array<string, string>
     */
    protected function unresolvedReferences(): array
    {
        $gaps = [];

        foreach ($this->staticReferences() as $reference) {
            $key = "{$reference['page']} {$reference['class']}::{$reference['method']}";
            $found = $this->candidates($reference['class']);

            if ($found['outside'] !== null) {
                continue;
            }

            if ($found['classes'] === []) {
                $gaps[$key] = "{$reference['page']}:{$reference['line']} {$reference['class']} is not shipped under src/, not in FRAMEWORK_CLASSES and not a documented reader-side name";

                continue;
            }

            $existing = array_values(array_filter($found['classes'], fn (string $class): bool => $this->exists($class)));

            if ($existing === []) {
                $gaps[$key] = "{$reference['page']}:{$reference['line']} {$reference['class']} cannot load (".implode(' nor ', $found['classes']).' — a parent class is missing)';

                continue;
            }

            $declared = array_values(array_filter(
                $existing,
                fn (string $class): bool => $this->declares($class, $reference['method'])
            ));

            if ($declared === []) {
                $gaps[$key] = "{$reference['page']}:{$reference['line']} {$reference['class']}::{$reference['method']} is not on ".implode(' nor ', $existing);
            }
        }

        return $gaps;
    }

    /**
     * Renders findings so a failure names the file, the fence and the reason.
     *
     * @param  string[]  $findings
     */
    protected function describe(array $findings): string
    {
        return "\n  - ".implode("\n  - ", $findings);
    }

    public function test_the_corpus_is_read_including_every_page_that_showed_the_broken_example(): void
    {
        $path = $this->docsPath();

        $this->assertDirectoryExists($path, "expected the reference corpus at {$path}");

        $pages = $this->pages();

        $this->assertGreaterThanOrEqual(
            self::MINIMUM_PAGES,
            count($pages),
            'docs/ holds '.count($pages).' pages; the contract is meant to cover the whole corpus'
        );

        foreach (self::ANCHOR_PAGES as $id) {
            $this->assertArrayHasKey($id, $pages, "docs/{$id}.md is missing from the corpus this test reads");
        }

        $withFences = 0;

        foreach ($pages as $id => $doc) {
            if ($this->phpFences($doc) !== []) {
                $withFences++;
            }
        }

        $this->assertGreaterThan(0, $withFences, 'no ```php fence was parsed out of docs/ — the contract would pass vacuously');

        $this->assertNotEmpty(
            $this->phpFences($pages['forms']),
            'docs/forms.md is one of the pages this contract widened to; it must still be read'
        );

        $this->assertNotEmpty($this->staticReferences(), 'no `Class::method(` call was parsed out of the corpus');
    }

    public function test_every_class_method_reference_in_every_fence_is_real_api(): void
    {
        $reported = $this->unresolvedReferences();

        $expected = array_keys(self::KNOWN_GAPS);
        $actual = array_keys($reported);
        sort($expected);
        sort($actual);

        $details = array_map(
            fn (string $key): string => $reported[$key].' — known: '.self::KNOWN_GAPS[$key],
            $actual
        ) ?: ['none'];

        $this->assertSame(
            $expected,
            $actual,
            'a php fence references an API this package does not prove, so a reader would copy a fatal example; the reported set must match KNOWN_GAPS'
            .$this->describe($details)
        );
    }

    public function test_the_classes_the_corpus_is_written_around_are_shipped(): void
    {
        foreach (self::CLASS_MAP as $short => $class) {
            $this->assertTrue(
                $this->exists($class),
                "docs/ is written around {$short}: {$class} must exist for the examples to run"
            );
        }
    }

    public function test_the_reader_side_names_stay_reader_side(): void
    {
        $named = array_unique(array_column($this->staticReferences(), 'class'));

        foreach (self::READER_SIDE_CLASSES as $short => $reason) {
            $this->assertTrue(
                $this->resolvePackageClasses($short) === [],
                "src/ now ships {$short}, which ".self::READER_SIDE_CLASSES[$short].' — check the pages that name it and drop the exemption'
            );

            $this->assertContains(
                $short,
                $named,
                "no fence names {$short} any more, so the exemption ({$reason}) is stale"
            );
        }
    }

    public function test_no_docs_page_calls_the_input_method(): void
    {
        $offenders = [];

        foreach ($this->pages() as $id => $doc) {
            if (strpos($doc, '->input(') !== false) {
                $offenders[] = "docs/{$id}.md";
            }
        }

        $this->assertSame(
            [],
            $offenders,
            'no builder in this package declares input(), so no page may call it: Field is a layout element and inputs go straight into components()'
            .$this->describe($offenders)
        );
    }

    public function test_forms_md_passes_the_no_input_check(): void
    {
        $path = $this->docsPath().'/forms.md';

        $this->assertFileExists($path, 'docs/forms.md is the page the original report was about');

        $this->assertStringNotContainsString(
            '->input(',
            (string) file_get_contents($path),
            'docs/forms.md regressed to the example that never worked'
        );
    }
}
