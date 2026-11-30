# Changelog

## Unreleased

### Added

- Docs contract: `STYLE.md` states the frontmatter schema and page rules for `docs/`, and `tests/Docs/DocsContentTest.php` enforces them (eight shared keys, no body `# H1`, a language on every fence, root-relative links, unique `order`/`title`). Three pages — `live-updates`, `relation-input`, `tables-and-modal-forms` — shipped with no frontmatter at all and an H1 in the body, which the site's content lint rejects on arrival.
- Modal root and backdrop hooks (`data-ui-modal-root`, `data-ui-modal-backdrop`), unsaved-change guard with Keep editing / Discard, and history: opening pushes one entry and Back closes the dialog without leaving the page.

### Fixed

- Icon-only actions render real SVGs in tests again: `UiTestCase` registers `BladeIconsServiceProvider` and `BladeHeroiconsServiceProvider` so the `@svg` directive in `x-ui::icon` compiles (without them the markup showed raw `@svg(`).

### Added

- `Table::defaultFilters(array $values)` and `Filter::default($value)` seed filter values on first load. Resetting filters clears them.
- `MountableAction::modalForm(Form|array|Closure $form)` attaches a form to the action modal. Submitting it (Enter or button) validates the form, runs the mounted action and closes the modal.
- `Form::handle()` default implementation (validate, then `callMountedAction`) and `Form::submitsMountedAction()`. Existing `handle()` overrides keep working.

- `Resource::$tabs`, `getTabs()`, `getBreadcrumbs()`: declarative tabs with route-derived active state and a breadcrumb chain.
- `Card::table($table, $rowActions)`: host a Table in a Card; row `MountableAction`s mount with the entry, no `UiActions::register` call.
- `Display` and `Display\Entry`: read-only entry rendering via `fill()`, with header actions; never emits input elements.
- Docs: see `docs/resources.md` (tabs, breadcrumbs), `docs/tables.md` (Card::table), `docs/pages.md` (Display).
- `refreshOn($channel, $events, $pollSeconds = 5, $private = false)` on `Container` and `Table`. Re-renders the Livewire component when a broadcast arrives via `window.Echo`; polls when Echo is absent. See `docs/live-updates.md`.
- `Streams\Ui\Widgets\LogTail`: append-only log widget with a line cap and auto-scroll pinning.
- Guarded Echo/Alpine bootstrap in `layouts/partials/assets.blade.php` (no-op without Echo).
- Added `RelationInput`: async searchable single or multiple entity picker with `stream()`, `query()`, `searchable()`, `multiple()`, `display()`, `limit()` and `createUsing()`. Ships one view, `builders/inputs/relation.blade.php`. See `docs/relation-input.md`.
- Added `Streams\Ui\Concerns\SearchesRelationInputs` page trait providing the search and create endpoints.