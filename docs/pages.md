---
title: Pages
nav_title: Pages
description: ListEntries, CreateEntry, EditEntry, and custom Livewire pages.
section: packages
package: ui
order: 80
tags: [ui, pages]
status: ready
---

**Pages** are Livewire components rendered inside a panel layout.

## Resource CRUD pages

| Class | Purpose |
|-------|---------|
| `ListEntries` | Table listing |
| `CreateEntry` | Create form |
| `EditEntry` | Edit form |

Namespace: `Streams\Ui\Livewire\Pages`

Register through resource `getPages()`:

```php
return [
    'index' => ListEntries::route('/'),
    'create' => CreateEntry::route('/create'),
    'edit' => EditEntry::route('/{entry}/edit'),
];
```

Each page sets `protected static string $resource = PostResource::class`.

## Custom pages

A page extends `Streams\Ui\Livewire\Pages\PanelPage` and composes its screen
through `getComponents()` — it declares no view of its own. The component view
ships inside the package, so this needs no `vendor:publish --tag=ui` run:

```php
class DashboardPage extends PanelPage
{
    protected static ?string $navigationLabel = 'Dashboard';

    public function getComponents(): array
    {
        return [
            Heading::make('Dashboard')->priority('h1'),
            Card::make()->components([...]),
        ];
    }
}
```

The app still needs its own asset build (`npm install && npm run build`): the panel
layout calls `@vite(['resources/js/app.js'])`, and with no manifest every panel page
returns HTTP 500 whatever views are published. See [Installation](/docs/ui/installation).

Register on the panel:

```php
Panel::make('admin')->pages([DashboardPage::class]);
```

To take over the markup instead, point `$view` at a view you own. Keep it in
your own namespace; `ui::` belongs to the package, whose views live under
`ui::livewire.*` (`ui::pages.*` no longer exists).

```php
class DashboardPage extends PanelPage
{
    protected static string $view = 'livewire.pages.dashboard';
}
```

## Panel styling

Pages render through the panel layout, whose head partial calls
`@vite(['resources/js/app.js'])`. The panel is therefore styled only by your app's **built** CSS
entry: nothing ships a stylesheet to publish. That entry has to run Tailwind, because the panel's
Blade templates are styled with utility classes and at minimum it needs these lines —

```css
@tailwind base;
@tailwind components;
@tailwind utilities;
```

usually in `resources/css/app.css`, imported from `resources/js/app.js`, which `vite.config.js`
lists as an input. Your `tailwind.config.js` then uses the preset this package ships, and keeps a
`content` array that scans the package's templates — without that line Tailwind never sees the
class names to generate them:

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

The preset requires two Tailwind plugins, so install them as dev dependencies:

```bash
npm install -D @tailwindcss/forms @tailwindcss/typography
```

The preset carries the panel's color palettes and its Tailwind plugins, so do not list them again.
The other two lines are the ones the panel reads through: `resources/js/app.js` imports the CSS
entry,

```js
import '../css/app.css';
```

and `vite.config.js` puts the package's templates in `refresh` so an edited template reloads the
panel in development — `refresh: ['./vendor/streams/ui/**/*.blade.php']`.

`./vendor/streams/ui/**/*.blade.php` is the line panel styling depends on. Drop it and the build
still succeeds and pages still return HTTP 200 — unstyled. Re-run `npm run build` after a
`composer update` that changes the package's views.

See [Installation](/docs/ui/installation) for the full setup: the build step, the manifest
location, the preset's plugin requirements, and the recommended Tailwind plugins.

## Related

- [Resources](/docs/ui/resources)
- [Routing](/docs/ui/routing)
- [Livewire integration](/docs/ui/livewire)
- [Installation](/docs/ui/installation)

## Read-only Display

```php
Display::make([Entry::make('name'), Entry::make('email', 'Contact')])
    ->heading('Profile')->actions([...])->fill($entry);
```

Renders labels and values only; never emits input elements.
