## Testing

```bash
php vendor/bin/phpunit tests/

XDEBUG_MODE=coverage php vendor/bin/phpunit tests/ --coverage-html=./coverage
```

## Docs

`docs/` is published as `/docs/ui/{id}` on streams.dev, which copies the folder as-is and runs
its own content lint over it. `STYLE.md` states the required frontmatter and page rules;
`tests/Docs/DocsContentTest.php` enforces them, so a page that breaks the site fails here first:

```bash
vendor/bin/phpunit --filter DocsContentTest
```
