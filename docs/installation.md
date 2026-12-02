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

### Point your CSS entry at Tailwind

A built bundle is only half of it. Panel markup is styled with Tailwind utility classes
written into the package's Blade templates, and no precompiled stylesheet ships for them: the
classes exist in your CSS only if your own build runs Tailwind over those templates. The
supported path for 1.0 is therefore one CSS entry that belongs to your app —
`resources/css/app.css`, or an equivalent file imported from `resources/js/app.js` — whose
first lines import Tailwind:

```css
@tailwind base;
@tailwind components;
@tailwind utilities;
```

That entry has to be the one your bundle actually loads, so reference it the way a default
Laravel app does: `resources/js/app.js` imports it, and `vite.config.js` lists
`resources/js/app.js` as an input.

Then add the package to the `content` array in your app's `tailwind.config.js`, so the scan
sees the templates the classes are written in:

```js
module.exports = {
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './vendor/streams/ui/**/*.blade.php',
    ],
    plugins: [
        require('@tailwindcss/forms'),
        require('@tailwindcss/typography'),
    ],
}
```

`./vendor/streams/ui/**/*.blade.php` is the line panel styling depends on. Without it the
build still succeeds, `public/build/manifest.json` is still written, and panel pages still
return **HTTP 200** — but they render without styling, because Tailwind never saw the class
names to generate them. Re-run `npm run build` after a `composer update` that changes the
package's views, since a fresh copy of the templates can introduce classes your last build
does not contain.

### The package's own SCSS is legacy

`resources/scss/` in this repository (`theme.scss`, `variables.scss` and the layout partials),
together with the Laravel Mix config that compiles it, is the pre-1.0 way the panel was
styled. It is **not** the supported path for applications: those files are built for package
development, their CSS is hand-written rather than generated from your app's markup, and
publishing views does not copy them into your app. Build the Tailwind entry above instead.

A fresh install through the Streams SDK may write `resources/css/app.css` and
`tailwind.config.js` for you. That scaffolding is the SDK project's responsibility; this page
only states what those files must contain for a panel to render styled.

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
