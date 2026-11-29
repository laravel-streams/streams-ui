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

## Related

- [Resources](/docs/ui/resources)
- [Routing](/docs/ui/routing)
- [Livewire integration](/docs/ui/livewire)

## Read-only Display

```php
Display::make([Entry::make('name'), Entry::make('email', 'Contact')])
    ->heading('Profile')->actions([...])->fill($entry);
```

Renders labels and values only; never emits input elements.
