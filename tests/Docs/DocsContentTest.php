<?php

namespace Streams\Ui\Tests\Docs;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Contract for the reference pages in docs/ — the folder streams.dev publishes as
 * /docs/ui/{id} by copying it wholesale (`php artisan docs:sync`).
 *
 * Three pages shipped with no frontmatter at all and a `# H1` in the body, which the
 * site's own content test rejects on arrival; nothing in this repo could catch it
 * because nothing here looked at docs/ before. Style rules are in STYLE.md; the
 * structural assertions below mirror streams.dev's tests/Feature/DocsContentTest.php
 * (frontmatter keys, unique titles, no body H1, fenced languages, root-relative links),
 * so those failures now surface here instead of on the site.
 *
 * It does NOT close the one gap this package cannot close alone, measured rather than
 * assumed: the site's STATUSES is ['implemented', 'partial', 'planned'] and requires a
 * `tracking_task` alongside it, while all 22 pages here say `status: ready`. Running the
 * site's own assertions over this corpus fails all 22 pages on that one axis (before this
 * change: the same 19, plus 3 pages with no frontmatter at all). No page in this folder can
 * be published as-is until that mapping is decided — see STYLE.md. Site-only keys
 * (tracking_task, editorial_status) are deliberately NOT required here.
 */
class DocsContentTest extends TestCase
{
    /** The eight keys the site reads for every doc page. */
    protected const REQUIRED_KEYS = [
        'title', 'nav_title', 'description', 'section', 'package', 'order', 'tags', 'status',
    ];

    /**
     * Keys a page here must never carry. `category`/`group`/`sort_order` are hub-doc
     * fields the site rejects on package pages; `tracking_task`/`editorial_status` are
     * the site's publishing metadata and must not leak back into the package.
     */
    protected const FORBIDDEN_KEYS = [
        'category', 'group', 'sort_order', 'tracking_task', 'editorial_status',
    ];

    /** Editorial statuses. See STYLE.md — `proof` statuses are the site's to assign. */
    protected const STATUSES = ['draft', 'review', 'ready', 'deprecated'];

    /** Pages the lint must find, so a wrong path can never pass by matching nothing. */
    protected const ANCHOR_PAGES = ['introduction', 'installation', 'tables'];

    protected function docsPath(): string
    {
        return dirname(__DIR__, 2).'/docs';
    }

    /**
     * Every page in docs/, keyed by entry id.
     *
     * @return array<string, array{frontmatter: array|null, body: string, offset: int}>
     */
    protected function pages(): array
    {
        $pages = [];

        foreach (glob($this->docsPath().'/*.md') ?: [] as $path) {
            $contents = file_get_contents($path);
            $id = basename($path, '.md');

            if (! preg_match('/\A---\n(.*?)\n---\n(.*)\z/s', $contents, $match)) {
                $pages[$id] = ['frontmatter' => null, 'body' => $contents, 'offset' => 0];

                continue;
            }

            $parsed = Yaml::parse($match[1]);

            $pages[$id] = [
                'frontmatter' => is_array($parsed) ? $parsed : null,
                'body' => $match[2],
                // Newlines before the body, so body line numbers in a failure message
                // point at the real line in the file rather than restarting at the
                // first line after the frontmatter block.
                'offset' => substr_count($contents, "\n") - substr_count($match[2], "\n"),
            ];
        }

        return $pages;
    }

    public function test_the_docs_folder_is_found_and_populated(): void
    {
        $path = $this->docsPath();

        $this->assertDirectoryExists($path, "expected the reference corpus at {$path}");

        $pages = $this->pages();

        $this->assertNotEmpty($pages, "no .md pages found in {$path} — the lint would pass vacuously");

        foreach (self::ANCHOR_PAGES as $id) {
            $this->assertArrayHasKey($id, $pages, "docs/{$id}.md is missing from the corpus the lint reads");
        }
    }

    public function test_every_page_has_frontmatter_with_the_shared_keys(): void
    {
        $missing = [];
        $forbidden = [];
        $invalid = [];

        foreach ($this->pages() as $id => $page) {
            if ($page['frontmatter'] === null) {
                $missing[] = $id;

                continue;
            }

            $frontmatter = $page['frontmatter'];

            foreach (self::REQUIRED_KEYS as $key) {
                if (! array_key_exists($key, $frontmatter)) {
                    $missing[] = "{$id}: {$key}";
                }
            }

            foreach (self::FORBIDDEN_KEYS as $key) {
                if (array_key_exists($key, $frontmatter)) {
                    $forbidden[] = "{$id}: {$key}";
                }
            }

            foreach (['title', 'nav_title', 'description'] as $key) {
                $value = $frontmatter[$key] ?? null;

                if (! is_string($value) || trim($value) === '') {
                    $invalid[] = "{$id}: {$key} must be a non-empty string";
                } elseif (preg_match('/\R/', $value)) {
                    $invalid[] = "{$id}: {$key} must be a single line";
                }
            }

            if (($frontmatter['section'] ?? null) !== 'packages') {
                $invalid[] = "{$id}: section must be 'packages'";
            }

            if (($frontmatter['package'] ?? null) !== 'ui') {
                $invalid[] = "{$id}: package must be 'ui'";
            }

            $order = $frontmatter['order'] ?? null;

            if (! is_int($order) || $order <= 0) {
                $invalid[] = "{$id}: order must be a positive integer";
            } elseif ($order % 10 !== 0) {
                $invalid[] = "{$id}: order must be in steps of 10 so pages can be inserted";
            }

            $tags = $frontmatter['tags'] ?? null;

            if (! is_array($tags) || $tags === []) {
                $invalid[] = "{$id}: tags must be a non-empty list";
            } else {
                if (! in_array('ui', $tags, true)) {
                    $invalid[] = "{$id}: tags must include 'ui'";
                }

                foreach ($tags as $tag) {
                    if (! is_string($tag) || trim($tag) === '') {
                        $invalid[] = "{$id}: every tag must be a non-empty string";
                    }
                }
            }

            if (! in_array($frontmatter['status'] ?? null, self::STATUSES, true)) {
                $invalid[] = "{$id}: status must be one of ".implode(', ', self::STATUSES);
            }
        }

        $this->assertSame([], $missing, 'pages missing frontmatter or a required key');
        $this->assertSame([], $forbidden, 'pages carrying a key that belongs to streams.dev or to hub docs');
        $this->assertSame([], $invalid, 'pages with an invalid frontmatter value');
    }

    public function test_order_and_title_are_unique_within_the_corpus(): void
    {
        $orders = [];
        $titles = [];
        $duplicateOrders = [];
        $duplicateTitles = [];

        foreach ($this->pages() as $id => $page) {
            $frontmatter = $page['frontmatter'] ?? [];

            $order = $frontmatter['order'] ?? null;

            if ($order !== null) {
                if (isset($orders[$order])) {
                    $duplicateOrders[] = "order {$order}: {$orders[$order]} and {$id}";
                }

                $orders[$order] = $id;
            }

            $title = $frontmatter['title'] ?? null;

            if (is_string($title)) {
                if (isset($titles[$title])) {
                    $duplicateTitles[] = "'{$title}': {$titles[$title]} and {$id}";
                }

                $titles[$title] = $id;
            }
        }

        $this->assertSame([], $duplicateOrders, 'two pages cannot share an order');
        $this->assertSame([], $duplicateTitles, 'the site requires unique titles across every package');
    }

    public function test_page_filenames_are_entry_ids(): void
    {
        $invalid = [];

        foreach ($this->pages() as $id => $page) {
            if (! preg_match('/\A[a-z0-9]+(-[a-z0-9]+)*\z/', $id)) {
                $invalid[] = $id;
            }
        }

        $this->assertSame(
            [],
            $invalid,
            'the entry id is the filename shown in /docs/ui/{id}, so it must be lowercase kebab-case'
        );
    }

    public function test_bodies_have_no_h1_labelled_fences_and_root_relative_links(): void
    {
        $headings = [];
        $languages = [];
        $unclosed = [];
        $links = [];

        foreach ($this->pages() as $id => $page) {
            $inFence = false;

            foreach (preg_split('/\R/', $page['body']) as $index => $line) {
                $number = $index + 1 + (int) $page['offset'];

                if (preg_match('/^\s*(```|~~~)(.*)$/', $line, $fence)) {
                    if (! $inFence && trim($fence[2]) === '') {
                        $languages[] = "{$id}:{$number}";
                    }

                    $inFence = ! $inFence;

                    continue;
                }

                if ($inFence) {
                    continue;
                }

                if (preg_match('/^# /', $line)) {
                    $headings[] = "{$id}:{$number}";
                }

                if (preg_match_all('/\[[^\]]*\]\(([^)]+)\)/', $line, $found)) {
                    foreach ($found[1] as $href) {
                        if (! preg_match('/(\Ahttps?:)|(\A\/)|(\A#)|(\Amailto:)/', $href)) {
                            $links[] = "{$id}:{$number} {$href}";
                        }
                    }
                }
            }

            if ($inFence) {
                $unclosed[] = $id;
            }
        }

        $this->assertSame([], $headings, 'the frontmatter title is the page H1; a `# ` line in the body makes two');
        $this->assertSame([], $languages, 'every opened code fence must declare a language (use text for plain output)');
        $this->assertSame([], $unclosed, 'every code fence must be closed');
        $this->assertSame([], $links, 'link to other pages root-relative, as /docs/ui/{id}');
    }
}
