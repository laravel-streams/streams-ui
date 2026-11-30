# Streams UI Style Guide

Reference pages live in `docs/`, one page per file, filename (without `.md`) is the entry id.
`streams.dev` publishes this folder as `/docs/ui/{id}` — it copies the whole folder with
`php artisan docs:sync`, so anything that breaks its content lint breaks the site too.

`tests/Docs/DocsContentTest.php` enforces everything below. Run it with:

```bash
vendor/bin/phpunit --filter DocsContentTest
```

## Frontmatter

Every page opens with YAML frontmatter carrying these eight keys — the same eight the site
reads. A page without them has no title, no nav entry, and no description in search results.

```yaml
---
title: 'Table default filters'          # required, unique across the corpus; the page H1
nav_title: 'Default filters'            # short sidebar / browser-tab label
description: 'One sentence, plain text, for indexes and meta.'
section: packages                       # always `packages` here
package: ui                             # always `ui` here
order: 220                              # unique positive int, steps of 10
tags: [ui, tables, filters]
status: ready                           # draft | review | ready | deprecated
---
```

- `order` sorts this corpus and any generated index. Steps of 10 leave room to insert a page
  without renumbering; append a new page at the end rather than shifting everything after it.
  The order readers see on the site is decided by `docs/nav.json` in streams.dev, not here.
- `status` here is an **editorial** value. `implemented`, `partial` and `planned` are claims
  about shipped behaviour backed by a `proof` row in the site's `docs/registry.json`, and the
  site's content test accepts **only** those three (plus a `tracking_task` id whenever the
  status is not `implemented`). Do not invent them in this repo — that mapping is the site's
  to make, and guessing it would publish an unverified proof claim.
- **Known open gap, measured on `e61626be`:** all 22 pages here say `status: ready`, so every
  one of them fails the site's schema test on that single axis. Nothing in `docs/` can be
  published as-is until the two vocabularies are reconciled; this suite enforces the rules
  this repository *can* decide for itself, and no more than that.
- `tracking_task` and `editorial_status` are site-only. `category`, `group` and `sort_order`
  are hub-only. None of them belong on a page in this folder.

## Body

- **No `# H1`.** The title above is the H1 downstream; a `# ` line in the body makes two.
- Start with one sentence of prose, then `##` sections.
- Every code fence declares a language (```php, ```js, ```json, ```bash, ```text for plain
  output). Every opened fence is closed.
- Links are root-relative to the site: `/docs/ui/tables`, not `tables.md` and not
  `https://streams.dev/docs/ui/tables`. Absolute links are only for other sites.
- One API surface is documented on one page. Before adding a page, check whether the surface
  already has a home (`tables.md`, `filters.md`, `actions.md` each own their builder) — a page
  that overlaps another has to be reconciled by hand later, and the two copies drift.

## Voice

Write for **Laravel developers** building production applications: short sentences, a concrete
example before the caveat, and no re-documenting of Laravel or Livewire basics. State what the
builder does; do not list features without showing them.
