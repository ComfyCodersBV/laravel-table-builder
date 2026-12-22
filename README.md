# A TableBuilder core package for Laravel

Define Laravel tables in PHP: columns, filters, search, sorting, pagination, totals, bulk and row actions, CSV export,
reordering and inline cell editing. This package knows nothing about any frontend — it produces a JSON payload that a
renderer consumes, and serves the signed bulk-action, reorder, cell update and export endpoints.

## You probably want the Vue package instead

Unless you are writing a renderer, install
**[tranquil-tools/laravel-vue-table-builder](https://gitlab.comfycoders.nl/tranquil-tools/laravel-vue-table-builder)**.
It requires this package, so you get both:

```bash
composer require tranquil-tools/laravel-vue-table-builder
```

**Full documentation lives at
[docs.comfycoders.nl](https://docs.comfycoders.nl/laravel-vue-table-builder)**. This package ships no `docs/` directory
on purpose: one documentation site, one version stream, no duplication.

## What lives here

|                            |                                                                                          |
|----------------------------|------------------------------------------------------------------------------------------|
| `src/`                     | `AbstractTable`, `TableBuilder`, `QueryBuilder`, components, export, the `make:table` command |
| `src/Http/`, `routes/`     | the signed `table.bulk-action`, `table.reorder`, `table.update-cell`, `table.update-cells` and `table.export` endpoints |
| `config/table-builder.php` | per page defaults, route middleware, signature lifetime, display timezone, export options, the batch limit of `table.update-cells` |
| `resources/lang/`          | texts the payload carries, such as the search label and date presets                      |

The boundary rule: **what produces the payload belongs here, what renders it belongs in a renderer.**

## Normalizing the search term

A search input takes a `normalize` callable that transforms the typed term before it is applied, so a phone number
typed as `06 1234 5678` finds `0612345678`. It runs on the whole term, before the term is split into words. A result
that is empty skips the search input, but still counts as an active search filter. The payload keeps the value as typed,
so the schema does not change.

`normalizeSearch` on `column()` only works together with `searchable: true`. A global search bar has one normalizer for
all its columns: when columns need different normalizers, register a separate `searchInput()` per column.

```php
$table->column('phone', searchable: true, normalizeSearch: fn (string $term) => str_replace(' ', '', $term));
$table->withGlobalSearch(columns: ['phone', 'name'], normalize: fn (string $term) => trim($term));
$table->searchInput(key: 'phone', normalize: fn (string $term) => preg_replace('/\D/', '', $term));
```

## Power search

`withGlobalSearch(columns: [...], syntax: true)` reads `key:value` tokens in the global search, such as
`status:blocked country:nl,be -admin:yes logins:>2000 joined:>=2026-01-01 john`. Without `syntax: true` nothing changes.

- `key:a,b` matches either value, `-key:value` excludes, `key:"two words"` quotes a value with spaces or commas.
- Tokens combine with AND, also the same key twice. The text left over goes to the normal global search over the columns,
  through `normalize` when it is set. A quoted term such as `"status:open"` stays text.
- A key is the `searchKey` of a filter, by default its key. Every filter builder takes `searchKey`: a string to rename
  it, `false` to leave the filter out. A key holds letters, digits, underscores and dots and starts with a letter or an
  underscore, otherwise the builder throws an `InvalidArgumentException`. Other columns can never be searched this way.
- A select, toggle or callback filter matches an option key or label, case-insensitive. A text filter matches like the
  filter itself. A number filter reads `42`, `=42`, `>`, `>=`, `<`, `<=` and `a..b`. A date or date range filter reads
  an ISO date, `today` and `yesterday` in the timezone of the filter, with the same operators and ranges.
- An excluded select, text, number or date token also keeps the rows where the column is `NULL`, so `-status:active`
  keeps rows without a status. A relation key excludes the rows that have a matching related row. A toggle or callback
  filter is excluded with `whereNot` around its callback.
- A token with an unknown key or value, a number or date that does not parse is ignored. The rest still applies.
- Tokens work next to the filter dropdowns: both apply. The dropdowns do not change.

A `callbackFilter()` takes two hooks for the syntax. `validateUsing` gets a value that is not one of its options and
returns `true` to accept it, a string as the notice, or `false` for a generic notice. `applyUsing` gets the query, the
value and whether the token is negated, and replaces the callback for tokens. Without `applyUsing` a token calls the
callback inside a nested `where`, or a `whereNot` when negated. A callback filter without options and without
`validateUsing` accepts any value.

```php
$table->callbackFilter(
    'company',
    [],
    fn ($query, string $value) => $query->where('company', 'like', "%{$value}%"),
    validateUsing: fn (string $value): bool|string => preg_match('/^#\d+$/', $value) === 1 ? true : 'Use # and a number.',
    applyUsing: fn ($query, string $value, bool $negated) => $query->where('id', $negated ? '!=' : '=', (int) ltrim($value, '#')),
);
```

`parsedSearch()` returns the tokens, the free text and the notices of the current request, or `null`. On a
`Collection` resource only the free text searches, as filters are not applied there either, and a Spatie
`QueryBuilder` applies its own filters and search, so the package applies no tokens on it.

## Linking a cell

A column takes a `url` callable that receives the row and returns the url its cell links to, or `null` for no link on
that row. The url is resolved from the rows already loaded, so it adds no queries. A renderer shows the cell as a link
that does not trigger the row link.

```php
$table->column('subscribed_count', url: fn (MailingList $list) => route('subscribers.index', [
    'filter' => ['list' => $list->id],
]));
```

## Table density

A table takes `density('normal'|'compact')`. `compact` asks the renderer for smaller cell and header padding, so more
rows fit on screen. Set it for every table of the app in a service provider; a table's own `density()` still wins.

```php
TableBuilder::defaultDensity('compact');

$table->density('normal');
```

## Choosing several values in a select filter

`selectFilter()` and `callbackFilter()` take `multiple: true`, so the renderer offers several values at once. The value
stays one comma separated string in the query, such as `filter[status]=open,in_progress`, and a default value can be
comma separated too. A select filter applies a `whereIn` on the values that are among its options and ignores the rest.
Without any known value left it applies nothing. A callback filter receives the raw string and, as a third argument, the
known values as a list. Unlike a single value callback filter, it is not called when no value matches a known option.
Values are matched case sensitively against the option keys. An option key with a comma can never be chosen, so a
`multiple` filter with one throws an `InvalidArgumentException`.

```php
$table->selectFilter('status', TicketStatus::options(), defaultValue: 'open,in_progress', multiple: true);
$table->callbackFilter('status', TicketStatus::options(), fn ($query, string $value, array $values) => $query->whereIn('status', $values), multiple: true);
```

### Presets of a multiple filter

A `multiple` select or callback filter takes `presets`, an ordered map of label to option values. The renderer shows
each preset as a quick choice that sets the filter to exactly those values. A preset needs a label and at least one
value, and every value must be one of the filter's option keys: anything else throws an `InvalidArgumentException`,
as do presets on a filter without `multiple: true`. Duplicate values are dropped.

```php
$table->selectFilter('status', TicketStatus::options(), multiple: true, presets: [
    'Action needed' => [7, 5, 6],
    'All open' => [1, 2, 3],
]);
```

## Pinning a filter

Every filter builder except `toggleFilter()` takes `pinned: true`. The renderer then shows the filter in the toolbar,
next to the search, instead of in the filter dropdown. The payload carries `pinned: true` on that filter, and no
`pinned` key otherwise. A toggle filter always sits in the toolbar.

```php
$table->selectFilter('status', TicketStatus::options(), multiple: true, pinned: true);
```

## Toggle filters

`toggleFilter()` is a single choice filter the renderer shows as a segmented control in the toolbar. It works like a
`callbackFilter()` without a "no filter" option: it always has a value, so the callback is called with the chosen
value, also with the default value. The default value is the first option unless `defaultValue` names another one. A
value in the query string that is not one of the options falls back to the default value. As it always has a value,
it counts as enabled in `hasFiltersEnabled()`, like a select filter with a default value. A toggle filter needs at
least two options, and its default value must be one of them, otherwise it throws an `InvalidArgumentException`. It
takes no `multiple`, `presets` or `pinned`.

```php
$table->toggleFilter('scope', [
    'all' => 'All bookings',
    'without_subscription' => 'Without subscription',
], fn ($query, string $value) => $value === 'without_subscription' ? $query->whereNull('subscription_id') : $query);
```

The payload sends it like a select filter, without the "no filter" option, plus `toggle: true` after `pinned` and
`defaultValue`, the default option key as a string, after `toggle`. Other filters send no `toggle` or `defaultValue` key.

## Number filters

`numberFilter()` filters a numeric column on a range. Its value is `min..max` with either end optional, such as
`filter[logins]=10..50`, `10..` or `..50`, or a single number for an exact match. Decimals take a dot. A bound that is
not a number is ignored. `column` names the column when it differs from the key.

```php
$table->numberFilter('logins', 'Logins', column: 'login_count');
```

The payload sends it with `type: 'number'`, without options.

## Editing a cell in place

A column takes `editable`, an editor the renderer shows in the cell. The signed `table.update-cell` endpoint validates
and stores the value, so the table needs an `AbstractTable` class and a query. Editing is gated twice, the same way in
the payload and in the endpoint: `authorizeEdit(Request $request, string $column)` on the table class, which refuses
by default, and `can()` on the editor per row.

```php
use TranquilTools\TableBuilder\Components\Editable;

$table
    ->column('title', editable: Editable::text()->rules(['required', 'max:255']))
    ->column('status', editable: Editable::select(TaskStatus::options()))
    ->column('hours', editable: Editable::number(decimals: 2, min: 0, max: 999.99))
    ->column('estimate', editable: Editable::number(min: 0, step: 1))
    ->column('billable', editable: Editable::checkbox())
    ->column('is_locked', editable: Editable::toggle()->can(fn (Task $task) => $task->user_id === auth()->id()))
    ->column('owner.name', editable: Editable::text()->saveUsing(fn (Task $task, ?string $name) => $task->owner->update(['name' => $name])));
```

Every editor type brings its own rules: a select value must be an option, a number must be numeric with at most
`decimals` decimals and within `min` and `max`, a checkbox or toggle must be a boolean. `rules()` adds to those. A row
outside the unfiltered query of the table answers 404, so a user cannot edit a row the table would never show.

Without `saveUsing()` the endpoint fills the column on the model and saves it, which runs casts and model events, also
for a column that is not in `$fillable`: declaring the column editable is the permission. A row carries the raw value of
each cell it may edit in `__editable`, also when the column renders it with `as`, so do not make a column editable whose
raw value the user may not see.

### Editing many cells at once

The signed `table.update-cells` endpoint takes `changes`, a list of `{id, column, value}`, for a paste over a range of
cells. Every cell gets the same checks as `table.update-cell`. A column that `authorizeEdit()` refuses answers 403 and a
column that is not editable 404, for the whole batch. Every cell is validated before anything is stored: a value that
does not fit, a row `can()` refuses or a row outside the query answers 422 with the message under `changes.{index}.value`,
and nothing is saved. The saves then run in one database transaction, so a save that throws rolls back the cells stored
before it. A `saveUsing()` callback that writes outside that database connection is not rolled back. A JSON request gets
`updated` and `cells`, a list of `id`, `column`, `value`, `display` and `editable` in the order of the changes.

A batch reads all its rows in one query on the query of the table before it validates, and once more after the saves
for the new values, so the reads do not grow with the number of cells. A key the database matches but PHP does not, such as `05` for `5` or another case under a case-insensitive collation, is read on its own. Each cell is still saved on its own. A batch
holds at most 500 changes, set by `table-builder.inline_edit.batch_limit`. The payload sends the limit and the signed
url in `inlineEdit` as `batchLimit` and `batchUrl`. An editor sends `nullable`, `false` for a checkbox, a toggle
or an editor whose `rules()` hold `required`, so a renderer knows which cells it may empty.

## The spreadsheet layout

`spreadsheet()` renders the table as a grid of cells with a cell cursor, keyboard navigation, copy as TSV and paste into
the editable cells. `stickyFirstColumn()` keeps the first column in view while scrolling sideways. `layoutToggle()`
takes the layouts to offer, so a table can switch between the list and the spreadsheet:

```php
$table
    ->layoutToggle(['table', 'spreadsheet'])
    ->stickyFirstColumn();
```

`layoutToggle()` without layouts offers the list and the grid as before. The default layout is always on the toggle,
and a layout in the query that is not on the toggle is ignored.

## The schema contract

`TableBuilder::SCHEMA_VERSION` is emitted as `schemaVersion` in every payload. A renderer compares it against the
version it supports. Bump the major for changes that would misrender in an older renderer, the minor for additions
that can be ignored safely.

## Payload additions per version

- 1.24 (schema 1.21): the payload carries `hidesPaginationOnSinglePage` after `perPageOptions`, `true` after
  `TableBuilder::hidePaginationWhenResourceContainsOnePage()`, so the renderer can hide the pagination when all results
  fit on one page. It is `false` by default. `tranquil-tools/laravel-vue-table-builder` reads it from 1.39.
- 1.23 (schema 1.20): `numberFilter()`, sent as a filter with `type: 'number'`. The payload carries `searchSyntax`
  after `searchPlacement`: `null` without `withGlobalSearch(syntax: true)`, otherwise `keys`, a list of `key`, `label`,
  `type` (`select`, `toggle`, `text`, `number` or `date`) and `options` (`value` and `label`) per searchable filter, and
  `notices`, a list of `token` and `message` per ignored token of the current search.
- 1.22 (schema 1.19): tables take `spreadsheet()`, a third `layout`, and `stickyFirstColumn()`, sent as
  `stickyFirstColumn`. `layoutToggle()` takes a list of layouts, sent as `layouts` (empty without a toggle). An editor
  sends `nullable`. `inlineEdit` carries `batchUrl`, the signed url of `table.update-cells`, and `batchLimit`.
- 1.21 (schema 1.18): columns take `editable`, sent as `editable` on every column (`null` without one). Rows carry
  `__editable`, the raw values of the cells they may edit, and the payload carries `inlineEdit` with the signed `url`
  of `table.update-cell`, or `null`.
- 1.20.1 (schema 1.17): a toggle filter also sends `defaultValue` after `toggle`.
- 1.20 (schema 1.17): `toggleFilter()`, sent as a select filter with `toggle: true`, without the "no filter" option.
- 1.19 (schema 1.16): every filter builder takes `pinned`, sent as `pinned: true` on a pinned filter only.
- 1.18 (schema 1.15): `selectFilter()` and `callbackFilter()` take `presets`, sent as `presets` on a multiple filter
  that has them: a list of `label` and `values`, with the values as strings like the option keys.
- 1.17 (schema 1.14): `selectFilter()` and `callbackFilter()` take `multiple`, sent as `multiple` on every filter
  (`false` by default). The value of a multiple filter is a comma separated string of option values.
- 1.16 (schema 1.13): bulk actions take `icon`, sent as `icon` on every bulk action (`null` without one), resolved
  by the renderer like a row action icon. `selectionPreset()` takes `icon` too, sent as `icon` on every entry of
  `selectionPresets`. Tables take `selectionNoun(singular, plural)`, sent as `selectionNoun` (`singular` and `plural`,
  `null` without one), the noun the renderer counts the selection with.
- 1.15 (schema 1.12): bulk actions take `button`, sent as `button` on every bulk action, so the renderer shows the
  action as a button on the bulk actions bar. Tables take `selectionPreset(label, matches)`, sent as
  `selectionPresets` (`key` and `label`); each row that matches carries the preset keys in `__selectionPresets`.
- 1.14 (schema 1.11): row actions take the Inertia visit options `replace`, `preserveState`, `preserveScroll` and
  `only`, sent under `visit` on the resolved action with only the options that are set. Not on an action that
  downloads or opens in a new tab.
- 1.13 (schema 1.10): row actions take `newTab`, sent as `newTab: true` on the resolved action. Only a `get` action
  without `download` can open in a new tab; anything else throws an `InvalidArgumentException`.
- 1.11 (schema 1.9): tables take `density('normal'|'compact')`, sent as `density`; `TableBuilder::defaultDensity()`
  sets it app-wide.
- 1.10 (schema 1.8): columns take a `url` callable. The payload carries `columnLinks`, per row a map of column key to
  url, in the same order as `rowLinks`.
- 1.9 (schema 1.7): `rowLink()` takes a `method`, sent as `rowLinkMethod` (`get` by default). A non-GET row link
  cannot be a modal, a plain href or open in a new tab.
- 1.7 (schema 1.6): tables take `searchPlacement('inline'|'above')`, sent as `searchPlacement`;
  `TableBuilder::defaultSearchPlacement()` sets it app-wide.
- 1.6 (schema 1.5): tables take `bulkActionsAlwaysVisible()`, sent as `bulkActionsAlwaysVisible`.
- 1.5 (schema 1.4): columns take `headerClasses` and `hideBelow` (`head_class` and `hide_below` in the payload);
  tables take `gridBelow()`, sent as `gridBelow`.
- 1.4 (schema 1.3): every resolved row action carries `rowKey`, the row key of its row (the same value as the
  row's `__key`), so a consumer matches an action to its row without parsing the url.
- 1.3 (schema 1.2): row actions take `iconOnly`, with `rowActionsIconOnly()` per table and
  `TableBuilder::defaultRowActionsIconOnly()` / `TableBuilder::defaultRowActionIcons()` for the app. Tables take
  `grid()`, `layout()` and `layoutToggle()`; the payload carries `layout`, `defaultLayout`, `layoutToggle` and
  `queryKeys.layout`.
- 1.2 (schema 1.1): row actions take `icon`.

The full usage lives in the documentation of the Vue package: row actions, columns and grid layout.

## Coming from laravel-vue-table-builder

The namespace `TranquilTools\TableBuilder\` did **not** change, so table classes keep working. Exactly one installed
package may claim that namespace: this one.

- Configuration lives in `config/table-builder.php`. A published `config/vue-table-builder.php` is still read and wins
  over the defaults, and `config('vue-table-builder.*')` still resolves. Rename the file when convenient.
- Translations live under `table-builder::`; `vue-table-builder::` keeps resolving to the same files. Overrides
  published in `lang/vendor/vue-table-builder` keep applying until a `lang/vendor/table-builder` directory exists.

## Credits

Built by [ComfyCoders BV](https://comfycoders.nl). Licensed under MIT — see [LICENSE.md](LICENSE.md).
