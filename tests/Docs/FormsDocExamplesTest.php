<?php

namespace Streams\Ui\Tests\Docs;

use RecursiveIteratorIterator;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;

/**
 * Contract for the PHP examples in docs/forms.md.
 *
 * The contributed report (laravel-streams/streams-sdk#2) was that the page documented
 * `Field::make('title')->input(TextInput::make('title'))` as the way to build a form.
 * That call never worked: `Field` is a layout element and no builder in this package
 * declares an `input()` method, so copying the example threw on the reader's machine.
 *
 * The prose fix alone would rot, so the examples themselves are under test here. Every
 * ```php fence in the page is parsed for `Class::method(` references, each short name is
 * resolved against the PSR-4 tree (`Streams\Ui\` => src/), and class_exists() plus
 * method_exists() prove the example is callable against the 1.0 API. Nothing boots: the
 * builders are plain classes, so the composer autoloader and reflection are enough — no
 * container, no database, no app.
 *
 * A reference can only pass by naming a class this package actually ships. Unmapped names
 * fail instead of being skipped, so a fence cannot quietly drift past the assertion, and
 * `Form::schema()` is pinned absent because the page lists it under "Does not exist".
 */
class FormsDocExamplesTest extends TestCase
{
    protected const FORM_CLASS = 'Streams\Ui\Builders\Forms\Form';

    protected const TEXT_INPUT_CLASS = 'Streams\Ui\Builders\Inputs\TextInput';

    protected const TEXTAREA_INPUT_CLASS = 'Streams\Ui\Builders\Inputs\TextareaInput';

    /**
     * Short name to FQCN for the classes the page is written around. Anything else the
     * fences name is resolved from the src/ tree by path; the map only documents intent.
     */
    protected const CLASS_MAP = [
        'Form' => self::FORM_CLASS,
        'TextInput' => self::TEXT_INPUT_CLASS,
        'TextareaInput' => self::TEXTAREA_INPUT_CLASS,
    ];

    /** The four factory methods the page opens with, and the only documented entrances. */
    protected const FORM_FACTORIES = ['make', 'for', 'register', 'resolve'];

    /** `Class::method(` — the shape a reader copies out of a fence. */
    protected const STATIC_CALL_PATTERN = '/\b([A-Z][A-Za-z0-9]*)::([a-z_][A-Za-z0-9_]*)\s*\(/';

    /**
     * `Field::make('title')->input(...)` — the reported broken example, allowing any
     * number of intermediate calls between make() and input().
     */
    protected const FIELD_WRAPS_INPUT_PATTERN =
        '/\bField::make\s*\([^)]*\)((\s*->\s*[A-Za-z_][A-Za-z0-9_]*\s*\([^)]*\))*)\s*->\s*input\s*\(/s';

    protected function docPath(): string
    {
        return dirname(__DIR__, 2).'/docs/forms.md';
    }

    protected function doc(): string
    {
        $path = $this->docPath();

        $this->assertFileExists($path, 'the forms reference page is what this contract reads');

        return (string) file_get_contents($path);
    }

    /**
     * Body lines of every ```php fence, keyed by the file line the fence opens on, so a
     * failure points at the example a reader would have copied.
     *
     * @return array<int, string>
     */
    protected function phpFences(): array
    {
        $fences = [];
        $open = null;
        $body = [];

        foreach (preg_split('/\R/', $this->doc()) as $index => $line) {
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
     * Every `Class::method(` reference inside the PHP fences.
     *
     * @return array<int, array{line: int, class: string, method: string}>
     */
    protected function staticReferences(): array
    {
        $references = [];

        foreach ($this->phpFences() as $line => $fence) {
            if (! preg_match_all(self::STATIC_CALL_PATTERN, $fence, $found, PREG_SET_ORDER)) {
                continue;
            }

            foreach ($found as $match) {
                $references[] = [
                    'line' => $line,
                    'class' => $match[1],
                    'method' => $match[2],
                ];
            }
        }

        return $references;
    }

    /**
     * Candidate FQCNs for a short class name: the map first, then every src/ path that
     * would autoload under that name.
     *
     * @return string[]
     */
    protected function resolve(string $short): array
    {
        $candidates = isset(self::CLASS_MAP[$short]) ? [self::CLASS_MAP[$short]] : [];

        $root = dirname(__DIR__, 2).'/src';
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            if ($file->getBasename('.php') !== $short) {
                continue;
            }

            $relative = trim(substr($file->getPathname(), strlen($root)), '/');

            $candidates[] = 'Streams\\Ui\\'.str_replace(['/', '.php'], ['\\', ''], $relative);
        }

        return $candidates;
    }

    public function test_the_page_has_php_examples_to_check(): void
    {
        $fences = $this->phpFences();

        $this->assertNotEmpty($fences, 'docs/forms.md has no ```php fence — the contract would pass vacuously');

        $references = $this->staticReferences();

        $this->assertNotEmpty($references, 'no `Class::method(` call was parsed out of the fences');

        $documented = array_map(
            fn (array $reference): string => $reference['class'].'::'.$reference['method'],
            $references
        );

        foreach (['Form::make', 'Form::for', 'Form::register', 'Form::resolve', 'TextInput::make', 'TextareaInput::make'] as $expected) {
            $this->assertContains(
                $expected,
                $documented,
                "docs/forms.md no longer shows {$expected}, so this contract stopped covering it"
            );
        }
    }

    public function test_every_class_method_reference_in_a_fence_is_real_1_0_api(): void
    {
        $unresolved = [];
        $missing = [];

        foreach ($this->staticReferences() as $reference) {
            $candidates = $this->resolve($reference['class']);

            $existing = array_values(array_filter($candidates, 'class_exists'));

            if ($existing === []) {
                $unresolved[] = "forms.md:{$reference['line']} {$reference['class']}::{$reference['method']}";

                continue;
            }

            $hasMethod = array_reduce(
                $existing,
                fn (bool $carry, string $class): bool => $carry || method_exists($class, $reference['method']),
                false
            );

            if (! $hasMethod) {
                $missing[] = "forms.md:{$reference['line']} {$reference['class']}::{$reference['method']} (not on ".implode(' nor ', $existing).')';
            }
        }

        $this->assertSame(
            [],
            $unresolved,
            'a fence references a class this package does not ship, so a reader would copy a fatal example'
        );
        $this->assertSame([], $missing, 'a fence calls a method its class does not declare');
    }

    public function test_the_form_builder_exposes_the_documented_factory_methods(): void
    {
        $this->assertTrue(
            class_exists(self::FORM_CLASS),
            self::FORM_CLASS.' is the class the page is written around'
        );

        foreach (self::FORM_FACTORIES as $method) {
            $this->assertTrue(
                method_exists(self::FORM_CLASS, $method),
                'docs/forms.md documents Form::'.$method.'() as a factory method'
            );
        }
    }

    public function test_the_documented_inputs_exist_and_the_form_has_no_schema_method(): void
    {
        $this->assertTrue(
            method_exists(self::TEXT_INPUT_CLASS, 'make'),
            'the example puts TextInput::make(\'title\') straight into components()'
        );

        $this->assertTrue(
            method_exists(self::TEXTAREA_INPUT_CLASS, 'make'),
            'the example puts TextareaInput::make(\'body\') straight into components()'
        );

        $this->assertFalse(
            method_exists(self::FORM_CLASS, 'schema'),
            'docs/forms.md lists ->schema() under "Does not exist"; adding it makes the page wrong'
        );
    }

    public function test_the_page_never_wraps_an_input_inside_a_field(): void
    {
        $doc = $this->doc();

        preg_match_all(self::FIELD_WRAPS_INPUT_PATTERN, $doc, $found);

        $this->assertSame(
            [],
            $found[0],
            'Field is a layout element: Field::make(...)->input(...) is the broken example the report was about'
        );

        $this->assertStringNotContainsString(
            '->input(',
            $doc,
            'no builder in this package declares input(), so no fence may call it'
        );
    }

    public function test_the_page_puts_inputs_directly_into_components(): void
    {
        $doc = $this->doc();

        $this->assertMatchesRegularExpression(
            '/->components\(\s*(\[[^\]]*\])?/s',
            $doc,
            'the page must show the ->components([...]) entrance'
        );

        foreach (["TextInput::make('title')", "TextareaInput::make('body')"] as $needle) {
            $this->assertStringContainsString($needle, $doc, "the working example must show {$needle}");
        }

        $this->assertMatchesRegularExpression(
            '/->components\(\s*\[[^\]]*TextInput::make\(\'title\'\)[^\]]*TextareaInput::make\(\'body\'\)[^\]]*\]/s',
            $doc,
            'both inputs must sit in the same components() array, not behind a wrapper'
        );
    }
}
