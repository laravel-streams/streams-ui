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
`resources/js/app.js` as an input. Both are written out in full below.

Then point your app's `tailwind.config.js` at the package preset, and keep a `content` array of
your own so the scan still sees your templates and the package's:

```js
import preset from './vendor/streams/ui/tailwind.preset.js'

export default {
    presets: [preset],
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './vendor/streams/ui/**/*.blade.php',
    ],
}
```

**CommonJS alternative.** A current Laravel app sets `"type": "module"` in `package.json`, so a `.js`
config is an ES module and `require` is undefined in it. If your app does not set
`"type": "module"`, or you keep the file as `tailwind.config.cjs`, the CommonJS form works instead —
same `content` array, written out here so the block can be copied as-is:

```js
module.exports = {
    presets: [require('./vendor/streams/ui/tailwind.preset.js')],
    content: [
        './resources/**/*.blade.php',
        './resources/**/*.js',
        './vendor/streams/ui/**/*.blade.php',
    ],
}
```

The preset is `tailwind.preset.js` in this repository, and Composer installs it at that path. It
carries the panel's color palettes and the `@tailwindcss/forms` and `@tailwindcss/typography`
plugins, so your config does not list them again. Because the preset requires both plugins, they
have to resolve from your app's `node_modules`:
`npm install -D @tailwindcss/forms @tailwindcss/typography`. Drop the preset and the panel still
builds, but `primary`, `danger`, and the rest of the panel palette are undefined and the page
renders in default Tailwind grays. See [Theming](/docs/ui/theming) for what those palettes are.

`./vendor/streams/ui/**/*.blade.php` is the line panel styling depends on. Without it the
build still succeeds, `public/build/manifest.json` is still written, and panel pages still
return **HTTP 200** — but they render without styling, because Tailwind never saw the class
names to generate them. Re-run `npm run build` after a `composer update` that changes the
package's views, since a fresh copy of the templates can introduce classes your last build
does not contain.

Those two references are short enough to write out. `resources/js/app.js` imports the CSS entry:

```js
import '../css/app.css';
```

and `vite.config.js` lists that file as an input, with the package's templates in `refresh` so an
edited template reloads the panel in development:

```js
import { defineConfig } from 'vite'
import laravel from 'laravel-vite-plugin'

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.js'],
            refresh: [
                './resources/views/**/*.blade.php',
                './vendor/streams/ui/**/*.blade.php',
            ],
        }),
    ],
    build: { manifest: 'manifest.json' },
})
```

### The package's own SCSS is legacy

`resources/scss/` in this repository (`theme.scss`, `variables.scss` and the layout partials),
together with the Laravel Mix config that compiles it, is the pre-1.0 way the panel was
styled. It is **not** the supported path for applications: those files are built for package
development, their CSS is hand-written rather than generated from your app's markup, and
publishing views does not copy them into your app. Build the Tailwind entry above instead.

### Files a fresh app needs

Check these four files on **every** application, whether or not the Streams SDK created it: each
one has to exist and say what the table says it must. Create any that are missing — the snippets
above are the whole of what each one has to contain:

| File | What it needs to contain |
|------|--------------------------|
| `resources/css/app.css` | the three `@tailwind` directives, as its first lines |
| `resources/js/app.js` | `import '../css/app.css';` |
| `tailwind.config.js` | `import preset from './vendor/streams/ui/tailwind.preset.js'` and `presets: [preset]`, plus the `content` array |
| `vite.config.js` | `input: ['resources/js/app.js']` and the `./vendor/streams/ui/**/*.blade.php` refresh path |

Writing these four files is the Streams SDK's responsibility, not this package's. Streams UI ships
the preset and the Blade templates that preset scans, and does not write into your app's build.
The SDK is expected to emit them, but it does not yet: that work is tracked in
`laravel-streams/streams-sdk#2`. Until it lands, the SDK writes none of the four, so the checklist
above is a manual step on an SDK application just as it is on any other.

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
