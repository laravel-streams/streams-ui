---
title: 'UI: Installation'
nav_title: Installation
description: 'Composer, UI::panel(Panel::make()), publish tags, and middleware.'
section: packages
package: ui
order: 20
tags: [ui, installation]
status: ready
---

Install UI alongside Core in your Laravel application.

## Require the package

```bash
composer require streams/core:2.0.x-dev streams/ui:1.0.x-dev
```

UI requires `streams/core ^2.0` and Livewire `^3.0`. Neither Core 2.0 nor UI 1.0 has a stable tag yet, so require both development branches explicitly (or set `"minimum-stability": "dev"` with `"prefer-stable": true`). See [Versions and support](/docs/versions).

## Build the frontend assets

The panel layout loads the application's own bundle:
`resources/views/layouts/partials/head.blade.php` calls
`@vite(['resources/js/app.js'])`. Without a built manifest that call throws, so a
fresh app returns **HTTP 500** on every panel page. The package cannot ship your
app's bundle — publishing views does not replace this step.

```bash
npm install && npm run build
```

The build has to produce `public/build/manifest.json` with an entry for
`resources/js/app.js`. A default Laravel app already declares that entry in
`vite.config.js`. If you have customised the config, note that Laravel reads the
manifest from `public/build/manifest.json`, not Vite's default
`public/build/.vite/manifest.json`, so it needs `build: { manifest: 'manifest.json' }`.
During development, `npm run dev` serves the assets from the Vite dev server
instead of the manifest.

## Register a panel

In `AppServiceProvider::boot()`:

```php
use Streams\Ui\Support\Facades\UI;
use Streams\Ui\Builders\Panels\Panel;

UI::panel(
    Panel::make('admin')
        ->default()
        ->path('admin')
        ->brandName('My App')
        ->middleware(['web'])
);
```

## Publish tags

From `UiServiceProvider`:

```bash
php artisan vendor:publish --tag=config --provider="Streams\Ui\UiServiceProvider"
php artisan vendor:publish --tag=laravel-streams --provider="Streams\Ui\UiServiceProvider"
php artisan vendor:publish --tag=ui --provider="Streams\Ui\UiServiceProvider"
```

| Tag | Output |
|-----|--------|
| `config` | `config/streams/ui.php` |
| `laravel-streams` | `streams/` scaffold |
| `ui` | `resources/views/vendor/ui/` view overrides |

Package views use the `ui::` namespace. Assets register via `Assets::addPath('ui', ...)`.

Publishing is optional, and it is only ever about markup. Every view a panel page
needs ships inside the package, so **view resolution** works with no
`vendor:publish` run at all — the `ui` tag exists to override markup, not to make
pages work. It is not a substitute for the build step above: with no
`public/build/manifest.json`, panel pages return HTTP 500 whether or not the views
are published.

## Middleware

UI registers middleware alias `panel` → `Streams\Ui\Http\Middleware\SetUpPanel`. Panel routes apply `panel:{id}` automatically.

## Related

- [Quick start](/docs/ui/quick-start)
- [Panels](/docs/ui/panels)
