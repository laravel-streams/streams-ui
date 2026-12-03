---
title: Form layouts
nav_title: Form layouts
description: Field, Fieldset, Container, Section, and Grid layout components.
section: packages
package: ui
order: 110
tags: [ui, form, layouts]
status: ready
---

Form layouts organize inputs in the admin UI. All layouts use `::make()` and `->components([...])`.

## Field

`Field` is a layout wrapper. It has no `input()` method: place inputs inside it with
`->components([...])`.

```php
Field::make('Title')
    ->components([
        TextInput::make('title'),
    ]),
```

Namespace: `Streams\Ui\Builders\Forms\Layouts\Field`

## Fieldset

Groups related fields. A `Field` nests inside the fieldset's own `->components([...])`:

```php
Fieldset::make('Meta')->components([
    Field::make('Slug')->components([
        TextInput::make('slug'),
    ]),
]),
```

## Container

Generic wrapper for nested components:

```php
Container::make()->components([/* ... */]),
```

## Section and Grid

Use container builders from `Streams\Ui\Builders\Containers`:

```php
Section::make('Details')->components([
    Grid::make()->columns(2)->components([
        Field::make('First name')->components([
            TextInput::make('first_name'),
        ]),
        Field::make('Last name')->components([
            TextInput::make('last_name'),
        ]),
    ]),
]),
```

## Tabs

Tab navigation uses `Streams\Ui\Builders\Navigation\Tabs` for multi-section forms.

## Related

- [Forms](/docs/ui/forms)
- [Inputs](/docs/ui/inputs)
