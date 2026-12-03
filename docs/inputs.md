---
title: Inputs
nav_title: Inputs
description: 'Input classes in Streams\\Ui\\Builders\\Inputs.'
section: packages
package: ui
order: 120
tags: [ui, inputs]
status: ready
---

Inputs define form controls. All extend `Streams\Ui\Builders\Inputs\Input` and use `InputClass::make('field_handle')`.

## Available inputs

| Class | Purpose |
|-------|---------|
| `TextInput` | Text, email, url, number (via type) |
| `TextareaInput` | Multi-line text |
| `SelectInput` | Single select |
| `CheckboxInput` | Checkbox |
| `RadioInput` | Radio group |
| `ToggleInput` | Boolean toggle |
| `DateInput` | Date picker |
| `DatetimeInput` | Datetime picker |
| `TimeInput` | Time picker |
| `FileInput` | File upload field |
| `ColorInput` | Color picker |
| `TagsInput` | Tag list |
| `MarkdownInput` | Markdown editor |
| `EditorInput` | Rich text editor |

## Example

```php
TextInput::make('title')
    ->label('Title')
    ->required()
    ->maxLength(255),

SelectInput::make('status')
    ->options(['draft' => 'Draft', 'published' => 'Published']),
```

## Usage in forms

Put inputs directly in the form's `components()` array. `Field` is a layout
element for grouping and has no `input()` method, so never wrap an input in it:

```php
public static function form(Form $form): Form
{
    return $form->components([
        TextInput::make('email')
            ->type('email')
            ->required(),
    ]);
}
```

## Related

- [Forms](/docs/ui/forms)
- [Form layouts](/docs/ui/form-layouts)
