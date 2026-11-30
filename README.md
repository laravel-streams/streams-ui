## Testing

```bash
php vendor/bin/phpunit tests/

XDEBUG_MODE=coverage php vendor/bin/phpunit tests/ --coverage-html=./coverage
```

## Docs

`docs/` is published as `/docs/ui/{id}` on streams.dev, which copies the folder as-is and runs
its own content lint over it. `STYLE.md` states the required frontmatter and page rules;
`tests/Docs/DocsContentTest.php` enforces the structural ones here, so they fail locally
instead of on the site. It does not cover the site's `status` vocabulary — that gap is
documented in `STYLE.md` and is not this repository's to decide:

```bash
vendor/bin/phpunit --filter DocsContentTest
```
