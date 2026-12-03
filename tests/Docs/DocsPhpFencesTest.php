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
 * Half of what a reader copies is chained, and `Class::method(` alone cannot see it:
 * `TextInput::make('email')->type('email')` names a method no input has, but every
 * static reference in it is real. So each fence is also walked as statements (see
 * chainReferences): the first `Class::make(` whose class loads is the receiver, and
 * every `->method(` after it must be declared by that class. Variables are bound the
 * same way from the signatures the fence itself declares, so `form(Form $form): Form`
 * makes `$form->components(` checkable against the form builder.
 *
 * Two shapes are beyond what a fence says on its own and are skipped rather than
 * guessed: `$this->`, whose class is the reader's own subclass, and any `$var->` the
 * fence never gives a type. Both are named here instead of pretending to be proven.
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
     * `->method(` — the chained half of what a reader copies out of a fence.
     */
    protected const CHAIN_CALL_PATTERN = '/->([a-z_][A-Za-z0-9_]*)\s*\(/';

    /**
     * `Form $form` — a typed parameter the fence declares itself, which is how a page
     * says what `$form` is without naming the class again.
     */
    protected const BINDING_PATTERN = '/\b([A-Z][A-Za-z0-9]*)\s+\$([a-zA-Z_][a-zA-Z0-9_]*)/';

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
     * "{page} {Class}::{method}" for a static call and "{page} {Class}->{method}" for a
     * chained one. They are reported, not skipped: the test asserts the reported set and
     * this set are the same, so an unlisted reference fails the suite and a listed one
     * that gets fixed fails until the entry is removed.
     *
     * Four pages carried the broken form api, and the list holds none of them: an email
     * field is now documented the way the package really reads it on docs/inputs.md
     * (TextInput::make('email')->email()), and the same example on docs/form-layouts.md,
     * docs/quick-start.md and docs/forms.md names a class and methods src/ declares. The
     * one entry below is a page no part of that repair reached: this task edits no page
     * and no src class, so docs/bulk-actions.md stays as it is and its unprovable
     * reference is named here instead:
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
     * Every `Class::method(` reference inside the PHP fences of the given pages, or of
     * docs/ when none are given.
     *
     * @param  array<string, string>|null  $pages
     * @return array<int, array{page: string, line: int, class: string, method: string}>
     */
    protected function staticReferences(?array $pages = null): array
    {
        $references = [];

        foreach ($pages ?? $this->pages() as $page => $doc) {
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
     * Every chained call inside the PHP fences of the given pages whose receiver the
     * fence names: `TextInput::make('email')->type('email')` and `$form->components([])`
     * both arrive here, with the class the call runs on. Calls on a receiver the fence
     * does not type (`$this->`, an untyped `$var->`) are not returned: the fence cannot
     * say what they are.
     *
     * @param  array<string, string>  $pages
     * @return array<int, array{page: string, line: int, class: string, resolved: string, method: string, receiver: string}>
     */
    protected function chainReferences(array $pages): array
    {
        $references = [];

        foreach ($pages as $page => $doc) {
            foreach ($this->phpFences($doc) as $line => $fence) {
                foreach ($this->fenceChains($fence) as $call) {
                    $references[] = [
                        'page' => $page,
                        'line' => $line + substr_count(substr($fence, 0, $call['offset']), "\n"),
                        'class' => $call['short'],
                        'resolved' => $call['class'],
                        'method' => $call['method'],
                        'receiver' => $call['receiver'],
                    ];
                }
            }
        }

        return $references;
    }

    /**
     * What the `$vars` of one fence are: every `Type $var` its own signatures declare,
     * resolved the way a written class name is, so `$form->components(` is checked
     * against Streams\Ui\Builders\Forms\Form instead of skipped as an unknown variable.
     *
     * @return array<string, string> variable name => FQCN
     */
    protected function fenceBindings(string $fence): array
    {
        $bindings = [];

        if (! preg_match_all(self::BINDING_PATTERN, $fence, $found, PREG_SET_ORDER)) {
            return $bindings;
        }

        foreach ($found as $match) {
            if (isset($bindings[$match[2]])) {
                continue;
            }

            $class = $this->resolveReceiver($match[1]);

            if ($class !== null) {
                $bindings[$match[2]] = $class;
            }
        }

        return $bindings;
    }

    /**
     * The class a short name means as a receiver: the map first, then src/, and the
     * first candidate that loads wins. null means this test cannot name it, so nothing
     * chained onto it is checked.
     */
    protected function resolveReceiver(string $short): ?string
    {
        foreach ($this->candidates($short)['classes'] as $class) {
            if ($this->exists($class)) {
                return $class;
            }
        }

        return null;
    }

    /**
     * Walks one fence and names the class each `->method(` runs on.
     *
     * The walk keeps one frame per open bracket, holding the class the expression that
     * bracket belongs to returns. That is what keeps a chain bound across the shapes a
     * page actually uses: an argument list of its builder (`->components([...])`) keeps
     * the builder, so the `->filters([...])` after the closing `)` is still the
     * builder's; and a `TextInput::make(...)` nested inside that array is checked
     * against TextInput, not against the form that holds it.
     *
     * @return array<int, array{class: string, short: string, method: string, receiver: string, offset: int}>
     */
    protected function fenceChains(string $fence): array
    {
        $bindings = $this->fenceBindings($fence);
        $calls = [];
        $stack = [];
        $produced = null;
        $pending = null;
        $last = null;
        $length = strlen($fence);

        for ($index = 0; $index < $length; $index++) {
            $char = $fence[$index];

            // Comments first: an apostrophe in prose is not the start of a string, and a
            // comment that trails a line is not the end of the chain it follows.
            if (($char === '/' && ($fence[$index + 1] ?? '') === '/') || $char === '#') {
                $end = strpos($fence, "\n", $index);
                $index = $end === false ? $length : $end;

                continue;
            }

            if ($char === '/' && ($fence[$index + 1] ?? '') === '*') {
                $end = strpos($fence, '*/', $index);
                $index = $end === false ? $length : $end + 1;

                continue;
            }

            if ($char === "'" || $char === '"') {
                $index = $this->skipString($fence, $index);
                $last = $char;

                continue;
            }

            if ($char === '(' || $char === '[' || $char === '{') {
                $stack[] = $pending ?? $this->frameFor($fence, $index);
                $pending = null;
                $last = $char;

                continue;
            }

            if ($char === ')' || $char === ']' || $char === '}') {
                $produced = array_pop($stack);
                $last = $char;

                continue;
            }

            if (! ($char === '-' && ($fence[$index + 1] ?? '') === '>')) {
                // What the text before a `->` ended with decides whether the fence says
                // who the receiver is. Whitespace and comments are not part of it.
                if (! ctype_space($char)) {
                    $last = $char;
                }

                continue;
            }

            $receiver = null;
            $short = null;
            $written = null;

            if ($last === ')') {
                $receiver = $produced['class'] ?? null;
                $short = $produced['short'] ?? null;
                $written = $short;
            } elseif ($last === null || ! preg_match('/[a-zA-Z0-9_]/', $last)) {
                // `?->`, `->` after a string or an operator: the fence does not name this one.
            } elseif (preg_match('/\$([a-zA-Z_][a-zA-Z0-9_]*)$/', rtrim(substr($fence, 0, $index)), $bound)) {
                $written = '$'.$bound[1];
                $receiver = $bindings[$bound[1]] ?? null;
                $short = $receiver === null ? null : substr(strrchr('\\'.$receiver, '\\'), 1);
            }

            if (preg_match(self::CHAIN_CALL_PATTERN, substr($fence, $index), $match)) {
                // The argument list of this call carries the same receiver inward.
                $pending = $receiver === null
                    ? null
                    : ['class' => $receiver, 'short' => $short];

                if ($receiver !== null) {
                    $calls[] = [
                        'class' => $receiver,
                        'short' => (string) $short,
                        'method' => $match[1],
                        'receiver' => (string) $written,
                        'offset' => $index,
                    ];
                }
            }

            $index++;
        }

        return $calls;
    }

    /**
     * The frame for an open bracket: which class the expression it closes returns, if
     * the fence says so. A factory call names its own class; an array literal, a block
     * or any other call does not start a chain this test can follow.
     *
     * @return array{class: string|null, short: string|null}
     */
    protected function frameFor(string $fence, int $index): array
    {
        if ($fence[$index] !== '(') {
            return ['class' => null, 'short' => null];
        }

        $head = rtrim(substr($fence, 0, $index));

        foreach (['/\b([A-Z][A-Za-z0-9]*)::make\s*$/', '/\bnew\s+([A-Z][A-Za-z0-9]*)\s*$/'] as $pattern) {
            if (! preg_match($pattern, $head, $match)) {
                continue;
            }

            $class = $this->resolveReceiver($match[1]);

            if ($class !== null) {
                return ['class' => $class, 'short' => $match[1]];
            }
        }

        return ['class' => null, 'short' => null];
    }

    /**
     * The offset of the quote that closes the string starting at $start, or the end of
     * the fence when it is never closed.
     */
    protected function skipString(string $fence, int $start): int
    {
        for ($index = $start + 1, $length = strlen($fence); $index < $length; $index++) {
            if ($fence[$index] === '\\') {
                $index++;

                continue;
            }

            if ($fence[$index] === $fence[$start]) {
                return $index;
            }
        }

        return $length;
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
     * Every reference that cannot be proven, keyed "{page} {Class}::{method}" for the
     * static ones and "{page} {Class}->{method}" for the chained ones, valued with why.
     * A reader-side name is not a gap: the reader defines it.
     *
     * @param  array<string, string>|null  $pages
     * @return array<string, string>
     */
    protected function unresolvedReferences(?array $pages = null): array
    {
        $gaps = [];
        $pages ??= $this->pages();

        foreach ($this->staticReferences($pages) as $reference) {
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

        // The chained half: every `->method(` whose receiver the fence names, whether
        // that receiver was written as Class::make() or bound by a typed signature.
        foreach ($this->chainReferences($pages) as $reference) {
            if ($this->declares($reference['resolved'], $reference['method'])) {
                continue;
            }

            $gaps["{$reference['page']} {$reference['class']}->{$reference['method']}"] =
                "{$reference['page']}:{$reference['line']} {$reference['receiver']}->{$reference['method']} is not on {$reference['resolved']}";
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

    /**
     * The ids of the given pages whose text calls `->input(` — the call no builder in
     * this package declares, and the one three pages used to document. It is the whole
     * of the contract below, held apart from the corpus, so the negative control can run
     * it over a page that does bring the broken call back. A page that calls nothing, or
     * that writes the working form (`TextInput::make('email')->email()`), is not returned.
     *
     * @param  array<string, string>  $pages
     * @return string[]
     */
    protected function pagesCallingInput(array $pages): array
    {
        $offenders = [];

        foreach ($pages as $id => $doc) {
            if (strpos($doc, '->input(') !== false) {
                $offenders[] = (string) $id;
            }
        }

        return $offenders;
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

        $chains = $this->chainReferences($pages);

        $this->assertGreaterThan(
            20,
            count($chains),
            'no `->method(` chain was walked in the corpus, so the chained half of this contract would pass vacuously'
        );

        $this->assertGreaterThan(
            5,
            count(array_unique(array_column($chains, 'class'))),
            'the chain walk found only '
            .implode(', ', array_unique(array_column($chains, 'class')))
            .': following one builder through docs/ is not the contract, and a scanner that stops early would look like this'
        );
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
            'a php fence references an API this package does not prove, so a reader would copy a fatal example; the reported set (static calls and chained calls) must match KNOWN_GAPS'
            .$this->describe($details)
        );
    }

    /**
     * The chain walk is only worth having if it bites, and the corpus as it stands would
     * not notice a scanner that returns nothing: every chained call docs/ makes today is
     * real. So this page is invented here, never written to docs/, and calls api the
     * package does not have. It also says what a finding must be attributed to: the
     * builder the chain started on survives a nested array, and a builder written inside
     * that array owns its own calls.
     */
    public function test_a_chained_call_that_is_not_on_the_builder_is_reported(): void
    {
        $reported = array_keys($this->unresolvedReferences([
            'synthetic' => <<<'DOC'
                ```php
                Card::make('card')
                    ->components([
                        TextInput::make('email')->type('email'),
                    ])
                    ->email();
                ```
                DOC,
        ]));

        sort($reported);

        $this->assertSame(['synthetic Card->email', 'synthetic TextInput->type'], $reported,
            'a chained call has to be checked: ->type() is on no input, and ->email() runs on the card whose chain crossed the nested array of components'
        );

        $this->assertNotContains('synthetic Card->type', $reported, 'a call written inside a nested array belongs to the builder written there, not to the one the chain started on');

        $this->assertNotContains('synthetic Card->components', $reported, 'components() is declared, so a real chained call must not be reported as a gap');
    }

    /**
     * A fence that types its parameter types its variable: `form(Form $form)` is how five
     * pages write the example, so `$form->components([...])->…` is checkable against
     * Streams\Ui\Builders\Forms\Form without knowing the reader's subclass. Whatever the
     * corpus binds this way has to be declared, and the form builder has to still be among
     * the classes found, or the scanner has quietly stopped reading the biggest example in
     * the corpus.
     */
    public function test_a_variable_the_fence_types_is_checked_against_that_class(): void
    {
        $reported = array_keys($this->unresolvedReferences([
            'synthetic' => <<<'DOC'
                ```php
                public function form(Form $form): Form
                {
                    return $form->components([])->notAFormMethod();
                }
                ```
                DOC,
        ]));

        $this->assertSame(['synthetic Form->notAFormMethod'], $reported,
            'a $form bound by `form(Form $form)` in the same fence must be checked against the form builder'
        );

        $bound = [];
        $unproven = [];

        foreach ($this->chainReferences($this->pages()) as $reference) {
            if (! str_starts_with($reference['receiver'], '$')) {
                continue;
            }

            $bound[$reference['resolved']][] = "{$reference['class']}->{$reference['method']}";

            if (! $this->declares($reference['resolved'], $reference['method'])) {
                $unproven[] = "{$reference['page']}:{$reference['line']} {$reference['receiver']}->{$reference['method']} is not on {$reference['resolved']}";
            }
        }

        $this->assertArrayHasKey(
            'Streams\Ui\Builders\Forms\Form',
            $bound,
            'docs/ binds $form by signature on five pages; if that stopped being read the chained check would skip the form builder without saying so — classes found: '
            .implode(', ', array_keys($bound))
        );

        $this->assertSame([], $unproven, 'a chained call on a variable the fence typed is not declared by that class');
    }

    /**
     * A page writes the chain across lines and puts a comment in the middle of it, which
     * is exactly where a scanner that reads text instead of statements loses the
     * receiver. Both comments in this fence sit between a factory call and the call
     * chained onto it, so losing them would silently report nothing.
     */
    public function test_a_comment_in_the_middle_of_a_chain_does_not_end_it(): void
    {
        $reported = array_keys($this->unresolvedReferences([
            'synthetic' => <<<'DOC'
                ```php
                Card::make('card') // the card the reader writes
                    ->notACardMethod([
                        TextInput::make('email')->noInputMethod(),
                    ]);
                ```
                DOC,
        ]));

        sort($reported);

        $this->assertSame(['synthetic Card->notACardMethod', 'synthetic TextInput->noInputMethod'], $reported,
            'a chain still has to be a chain after a comment: the first call is the card and the one inside its array argument is the input'
        );
    }

    /**
     * The two shapes the class docblock says this test does not guess at, asserted rather
     * than only promised: a variable the fence never types, and `->` on `$this`, belong to
     * code this package does not have. Reporting them as gaps would fail a page for api it
     * never named, so the fence that holds only those has to report nothing while the
     * builder it does name is still checked.
     */
    public function test_a_receiver_the_fence_does_not_name_is_left_out_rather_than_guessed(): void
    {
        $fence = <<<'DOC'
            ```php
            $card = make_a_card();
            $card->notACardMethod();

            Card::make('card')->components(function (Panel $panel) {
                return $panel->notAPanelMethod($this->viewName());
            });
            ```
            DOC;

        $this->assertSame(['synthetic Panel->notAPanelMethod'], array_keys($this->unresolvedReferences([
            'synthetic' => $fence,
        ])), 'an untyped $card is not a gap, and a class the closure types is checked');

        $this->assertSame(
            [],
            array_values(array_filter(
                $this->chainReferences(['synthetic' => $fence]),
                fn (array $reference): bool => $reference['receiver'] === '$card'
            )),
            'a variable no signature in the fence types must not be walked as if it were known'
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
        $offenders = $this->pagesCallingInput($this->pages());

        $this->assertSame(
            [],
            $offenders,
            'no builder in this package declares input(), so no page may call it: Field is a layout element and inputs go straight into components()'
            .$this->describe(array_map(
                fn (string $id): string => "docs/{$id}.md",
                $offenders
            ))
        );
    }

    /**
     * The corpus check above reads only docs/, so on its own it cannot tell a clean
     * corpus from a check that stopped looking: it would report [] the same way for a
     * helper that returns nothing. This page is invented here, never written to docs/,
     * and brings the broken call back, so the helper has to name it — and has to keep
     * quiet about the page beside it that writes an email input the way the package
     * reads it. The last assertion runs the same helper over the corpus it is meant to
     * prove, so a helper that only answers the synthetic page is caught too.
     */
    public function test_the_no_input_check_reports_a_page_that_brings_the_broken_call_back(): void
    {
        $reported = $this->pagesCallingInput([
            'clean' => <<<'DOC'
                ```php
                TextInput::make('email')->email(),
                ```
                DOC,
            'synthetic' => "Field::make('email')->input(TextInput::make('email'))",
        ]);

        $this->assertSame(['synthetic'], $reported,
            'the broken call was Field::make(...)->input(...): the check has to report the page that brings it back and no other'
        );

        $this->assertSame([], $this->pagesCallingInput($this->pages()),
            'the same helper must still read the corpus clean, or the negative control proves nothing about the contract'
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
