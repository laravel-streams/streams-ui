<?php

namespace Streams\Ui\Tests\Feature;

use SplFileInfo;
use FilesystemIterator;
use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;
use Streams\Ui\Tests\UiTestCase;
use Streams\Ui\Support\Facades\Colors;

/**
 * `tailwind.preset.js` owns the project colour families — `primary`, `gray`,
 * `danger` and the rest — each as a scale of eleven steps wired to CSS custom
 * properties that the theme output has to set. A view that reaches for a
 * family nothing defines compiles to no rule at all: the component ships
 * without its colour and nothing says so.
 *
 * This test closes that from the view side. It reads the colour utilities out
 * of `resources/views/`, reads `theme.extend.colors` out of the preset with
 * node the same way Tailwind reads it, and asserts every family a view uses is
 * one the preset defines. The preset is the only general allowance: a family it
 * does not carry fails the suite, naming the family and the view.
 *
 * Five views predate that rule and reach for Tailwind's default palette —
 * {@see DEFAULT_PALETTE_USAGE}. That list is a ceiling, not a licence: it pins
 * the family to the views that already use it, so a default palette colour in
 * any other view fails the same way an undefined one does.
 */
class TailwindPresetColorsTest extends UiTestCase
{
    /**
     * The default palette families the views are allowed to keep using, each
     * pinned to the views that use it today.
     *
     * These five predate the rule and no preset family carries their hue at the
     * step the view asks for, so they stay for now. The list is a ceiling: a
     * family here is still not allowed in a view it is not listed against, and a
     * default palette family that is not here at all fails the suite. Dropping a
     * view's usage is a step towards an empty list; nothing here is a licence to
     * reach for a colour the preset does not generate.
     *
     * @var array<string, list<string>>
     */
    private const DEFAULT_PALETTE_USAGE = [
        'blue' => [
            'resources/views/builders/action-card.blade.php',
            'resources/views/builders/time-line.blade.php',
            'resources/views/components/messages/icon.blade.php',
        ],
        'green' => [
            'resources/views/builders/time-line.blade.php',
            'resources/views/components/messages/icon.blade.php',
        ],
        'indigo' => [
            'resources/views/components/inputs/file.blade.php',
            'resources/views/components/messages/index.blade.php',
        ],
        'purple' => [
            'resources/views/builders/time-line.blade.php',
        ],
        'yellow' => [
            'resources/views/components/messages/icon.blade.php',
        ],
    ];

    /**
     * The utility prefixes that take a colour.
     *
     * @var list<string>
     */
    private const COLOR_PREFIXES = ['text', 'bg', 'border', 'ring', 'from', 'to', 'via'];

    /**
     * The eleven steps each colour family carries.
     *
     * @var list<int>
     */
    private const COLOR_STEPS = [50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950];

    /**
     * The preset families whose variables are not the panel's to set.
     *
     * `custom` is an alias, not a palette: `ColorManager::colorVariables()`
     * rewrites `--custom-{step}` to `var(--{colour}-{step})` in the style
     * attribute of the component that was given a colour of its own, so the
     * family resolves against that colour and is never a key of
     * `ColorManager::getColors()`. A view using it is not reaching for a
     * variable nothing sets.
     *
     * @var list<string>
     */
    private const ALIAS_COLOUR_FAMILIES = ['custom'];

    /**
     * A colour utility as it sits in a class attribute: a colour prefix, the
     * family, and a step. The lookbehind keeps a prefix from matching inside a
     * longer word; the lookahead keeps a longer number from counting as a step.
     */
    private function colourUtilityPattern(): string
    {
        return '/(?<![a-z0-9-])(?:'.implode('|', self::COLOR_PREFIXES).')-([a-z]+)-'
            .'(?:'.implode('|', self::COLOR_STEPS).')(?![0-9])/';
    }

    /**
     * The pattern reads a colour utility in every shape a view can write one,
     * and does not read a utility that carries no colour.
     *
     * @test
     */
    public function the_pattern_reads_colour_utilities()
    {
        $pattern = $this->colourUtilityPattern();

        $matched = 0;

        foreach (self::COLOR_PREFIXES as $prefix) {
            foreach ($this->presetColourFamilies() as $family) {
                foreach (self::COLOR_STEPS as $step) {
                    $this->assertSame(
                        1,
                        preg_match($pattern, "{$prefix}-{$family}-{$step}"),
                        "The pattern did not read the utility {$prefix}-{$family}-{$step}."
                    );

                    $matched++;
                }
            }
        }

        $this->assertGreaterThan(800, $matched, 'The pattern covers too few utilities to be the scan.');

        foreach (['text-center', 'bg-cover', 'border-2', 'ring-0', 'from-left', 'to-500', 'text-gray-450', 'text-gray-5000'] as $notAColor) {
            $this->assertDoesNotMatchRegularExpression(
                $pattern,
                $notAColor,
                "The pattern read a colour in {$notAColor}, which names no colour."
            );
        }
    }

    /**
     * @test
     */
    public function the_views_are_scanned_recursively()
    {
        $used = $this->colourFamiliesUsedInViews();

        $this->assertNotEmpty($used, 'No colour utility was found under resources/views — the scan is broken.');

        $files = collect($used)->flatten()->unique();

        // The views sit in nested directories (builders/navigation/styles/), so
        // a scan that only read the top level would report a handful of files.
        $this->assertGreaterThan(
            2,
            $files->map(fn (string $file) => substr_count($file, '/'))->max(),
            'The scan found only shallowly nested views: '.implode(', ', $files->take(5)->all())
        );

        $this->assertGreaterThan(10, $files->count(), 'The scan read too few views to be the whole tree.');

        $this->assertArrayHasKey('gray', $used, 'The views use gray utilities but the scan did not report the family.');

        // The scan is not limited to the families the preset defines, which is
        // what lets it read a default palette family a view should not use.
        $this->assertArrayHasKey('indigo', $used, 'The views use indigo utilities but the scan did not report the family.');
    }

    /**
     * Every family a view uses is one of the preset's eleven, or a grandfathered
     * default palette family used only in the views it is pinned to.
     *
     * @test
     */
    public function every_colour_family_a_view_uses_is_defined_by_the_preset()
    {
        $used = $this->colourFamiliesUsedInViews();

        $this->assertNotEmpty($used, 'No colour utility was found under resources/views — the scan is broken.');

        $defined = $this->presetColourFamilies();

        $this->assertNotEmpty($defined, 'The preset defines no colour family.');

        $undefined = collect($used)
            ->filter(fn (array $views, string $family) => ! in_array($family, $defined))
            ->reject(fn (array $views, string $family) => $this->usageIsWithinTheCeiling($family, $views))
            ->map(fn (array $views, string $family) => '- '.$family.' (used in '.implode(', ', array_slice($views, 0, 5)).')')
            ->values()
            ->all();

        $this->assertSame(
            [],
            $undefined,
            'tailwind.preset.js does not define these colour families, so Tailwind emits no rule and the view '
                ."renders without its colour. Use a preset family, or add the family to the preset:\n"
                .implode("\n", $undefined)
        );
    }

    /**
     * A family outside the preset is only tolerated in the views it is pinned
     * to, so the default palette usage can only shrink.
     *
     * @test
     */
    public function the_default_palette_usage_does_not_grow()
    {
        $used = $this->colourFamiliesUsedInViews();

        $beyond = collect(self::DEFAULT_PALETTE_USAGE)
            ->filter(fn (array $views, string $family) => isset($used[$family]))
            ->flatMap(function (array $pinned, string $family) use ($used) {
                $extra = array_values(array_diff($used[$family], $pinned));

                return array_map(fn (string $view) => '- '.$family.' in '.$view, $extra);
            })
            ->values()
            ->all();

        $this->assertSame(
            [],
            $beyond,
            'These views reach for a Tailwind default palette family the preset does not define. Use a preset '
                ."family (info, success, warning, primary, danger) instead:\n".implode("\n", $beyond)
        );
    }

    /**
     * Has the family stayed inside the views it is pinned to?
     *
     * @param  list<string>  $views
     */
    private function usageIsWithinTheCeiling(string $family, array $views): bool
    {
        $pinned = self::DEFAULT_PALETTE_USAGE[$family] ?? null;

        return $pinned !== null && array_diff($views, $pinned) === [];
    }

    /**
     * The families the preset is there to add are all present, so the views can
     * keep using them.
     *
     * @test
     */
    public function the_preset_carries_the_project_colour_families()
    {
        $defined = $this->presetColourFamilies();

        foreach (['custom', 'primary', 'secondary', 'danger', 'info', 'success', 'warning', 'light', 'dark', 'gray', 'red'] as $family) {
            $this->assertContains($family, $defined, "tailwind.preset.js no longer defines the {$family} family.");
        }
    }

    /**
     * A family the preset defines and a view uses only colours the component if
     * `Panel::boot()` also sets its variables at runtime, which means the family
     * has to be one of the keys `ColorManager::getColors()` returns. The preset
     * maps every family it carries to `--{family}-{step}` custom properties, so
     * one the manager never sets compiles to a variable with no value behind it
     * and the view renders without its colour.
     *
     * @test
     */
    public function every_preset_family_a_view_uses_is_set_at_runtime()
    {
        $defined = $this->presetColourFamilies();

        $this->assertNotEmpty($defined, 'The preset defines no colour family.');

        $used = $this->colourFamiliesUsedInViews();

        $this->assertNotEmpty($used, 'No colour utility was found under resources/views — the scan is broken.');

        $set = array_keys(Colors::getColors());

        $this->assertNotEmpty($set, 'ColorManager::getColors() sets no colour family at runtime.');

        $missing = collect($used)
            ->filter(fn (array $views, string $family) => in_array($family, $defined))
            ->reject(fn (array $views, string $family) => in_array($family, $set))
            ->reject(fn (array $views, string $family) => in_array($family, self::ALIAS_COLOUR_FAMILIES))
            ->map(fn (array $views, string $family) => '- '.$family.' (used in '.implode(', ', array_slice($views, 0, 5)).')')
            ->values()
            ->all();

        $this->assertSame(
            [],
            $missing,
            'tailwind.preset.js maps these colour families to CSS variables that ColorManager::getColors() never '
                .'sets, so the variables stay empty and the view renders without its colour. Register the family '
                .'with the Colors facade, or use one it does set ('.implode(', ', $set)."):\n"
                .implode("\n", $missing)
        );
    }

    /**
     * The colour families `tailwind.preset.js` puts on `theme.extend.colors`,
     * read by evaluating the preset with node — the way Tailwind reads it.
     *
     * @return list<string>
     */
    private function presetColourFamilies(): array
    {
        exec('command -v node', $found, $status);

        if ($status !== 0) {
            $this->markTestSkipped('node is not on PATH, so tailwind.preset.js cannot be evaluated.');
        }

        $preset = dirname(__DIR__, 2).'/tailwind.preset.js';

        $this->assertFileExists($preset);

        // The preset's plugins come from npm and a bare checkout has no
        // node_modules. Stubbing a package that will not resolve, but never a
        // missing file, keeps the colour scale readable either way.
        $script = 'const nodeModule = require("module");'
            .'const load = nodeModule._load;'
            .'nodeModule._load = function (request, parent, isMain) {'
            .'    try { return load.call(this, request, parent, isMain); }'
            .'    catch (error) {'
            .'        if (error.code === "MODULE_NOT_FOUND" && !request.startsWith(".")) { return function () {}; }'
            .'        throw error;'
            .'    }'
            .'};'
            .'const preset = require('.json_encode($preset).');'
            .'process.stdout.write(Object.keys(preset.theme.extend.colors).join(","));';

        exec('node -e '.escapeshellarg($script).' 2>&1', $output, $status);

        $this->assertSame(0, $status, 'node could not evaluate '.basename($preset).': '.implode("\n", $output));

        return array_values(array_filter(explode(',', trim(implode('', $output)))));
    }

    /**
     * The colour families used anywhere under resources/views, each mapped to
     * the views that use it, by path relative to the package root.
     *
     * @return array<string, list<string>>
     */
    private function colourFamiliesUsedInViews(): array
    {
        $root = dirname(__DIR__, 2);
        $views = $root.'/resources/views';

        $this->assertDirectoryExists($views);

        $tree = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS)
        );

        $pattern = $this->colourUtilityPattern();

        $used = [];

        foreach ($tree as $file) {
            if (! $file instanceof SplFileInfo || ! $file->isFile() || ! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            preg_match_all($pattern, (string) file_get_contents($file->getPathname()), $matches);

            foreach (array_unique($matches[1]) as $family) {
                $used[$family][] = str_replace($root.'/', '', $file->getPathname());
            }
        }

        ksort($used);

        return collect($used)
            ->map(fn (array $paths) => collect($paths)->unique()->sort()->values()->all())
            ->all();
    }
}
