# Changelog

All notable changes to `laravel-table-builder` will be documented in this file.

## 1.24.1 - 2026-12-22
* New translation `spreadsheet.open_row` (`Open row :number`, nl `Rij :number openen`), the label of the row number link in the spreadsheet of `tranquil-tools/laravel-vue-table-builder` 1.40.

## 1.24.0 - 2026-12-22
* The payload carries `hidesPaginationOnSinglePage` after `perPageOptions`, set with `TableBuilder::hidePaginationWhenResourceContainsOnePage()`. The setting never reached the renderer before, so it had no effect. It is `false` by default: from `tranquil-tools/laravel-vue-table-builder` 1.39 the pagination, with the total number of results, stays visible on a single page.
* `SCHEMA_VERSION` is now `1.21`.

## 1.23.0 - 2026-12-21
* New `numberFilter(key, label, column, defaultValue, pinned)` filters a numeric column on `min..max`, with either end optional, or on a single number. Decimals take a dot, and a bound that is not a number is ignored. The payload sends it with `type: 'number'`.
* New `Search\SearchSyntax` splits a search term into `key:value` tokens and free text: `key:a,b` lists values, `-key:value` negates, double quotes keep spaces and commas in a value, and a quoted term, a time like `10:30` or a lone `-word` stays free text. `Search\NumberCondition` reads `42`, `=42`, `>`, `>=`, `<`, `<=` and `a..b`, and `Search\DateCondition` reads an ISO date, `today` and `yesterday` in a given timezone, with the same operators and ranges.
* Power search. `withGlobalSearch()` takes `syntax: true`, which reads `key:value` tokens in `filter[global]` and applies them as filters next to the filter dropdowns, with AND between tokens and OR within a list. The text left over goes to the global search over its columns, through `normalize`. Without `syntax` nothing changes.
* Every filter builder takes `searchKey`: `true` (the default) uses the filter key, a string renames it and `false` leaves the filter out of the syntax. A search key that the syntax cannot read throws an `InvalidArgumentException`. Only filters are searchable this way, never other columns.
* A select, toggle or callback filter matches an option key or label case-insensitively, a text filter matches like the filter, a number filter reads `42`, `=42`, `>`, `>=`, `<`, `<=` and `a..b`, and a date or date range filter reads an ISO date, `today` and `yesterday` in its timezone with the same operators and ranges. A negated select, text, number or date token keeps the rows where the column is `NULL`, a negated relation key keeps rows without a matching related row, and a negated toggle or callback token wraps the callback in `whereNot`.
* A token with an unknown key or value, or a number or date that does not parse, is ignored and the rest applies. The new `parsedSearch()` returns the resolved tokens, the free text and a notice per ignored token with a suggestion of the closest key or option, using the new translations under `search_syntax`. On a `Collection` resource only the free text searches, and a Spatie `QueryBuilder` gets no tokens, as it applies its own filters.
* `callbackFilter()` takes `validateUsing` and `applyUsing` for the syntax. `validateUsing(string $value)` decides on a value that is not one of the options and returns `true`, a notice as a string, or `false` for a generic notice. `applyUsing($query, string $value, bool $negated)` replaces the callback for tokens: OR between the values of a list, AND between excluded values. A callback filter without options and without `validateUsing` accepts any value.
* The payload carries `searchSyntax` after `searchPlacement`: `null` without the opt-in, otherwise `keys`, with `key`, `label`, `type` (`select`, `toggle`, `text`, `number` or `date`; a callback filter without options counts as `text`) and `options` per searchable filter, and `notices`, with `token` and `message` per ignored token. New translations `search_syntax.help`, `open_help`, `intro`, `exclude`, `quote`, `either`, `value` and `suggestions` and `filters.min` and `filters.max` for the renderer.
* `SCHEMA_VERSION` is now `1.20`.

## 1.22.0 - 2026-12-21
* New layout `spreadsheet`, set with `spreadsheet()` or `layout('spreadsheet')`, for a renderer that shows the table as a grid of cells to navigate, copy and paste. New `stickyFirstColumn()`, sent as `stickyFirstColumn` after `gridBelow`, keeps the first column in view.
* `layoutToggle()` takes a list of layouts, such as `layoutToggle(['table', 'spreadsheet'])`, with at least two known layouts, otherwise it throws an `InvalidArgumentException`. `layoutToggle()` with `true` still offers `table` and `grid`. The payload carries `layouts` after `layoutToggle`, the layouts of the toggle with the default layout always among them, or an empty list without a toggle. A layout in the query that is not on the toggle is ignored.
* New signed endpoint `POST /table/update-cells`, named `table.update-cells`, with `changes`, a list of `id`, `column` and `value`, at most `table-builder.inline_edit.batch_limit` (500) long. It answers 403 when `authorizeEdit()` refuses one of the columns and 404 when one is not editable. Every cell is checked and validated like `table.update-cell` before anything is saved, and a value that does not fit, a row `can()` refuses or a row outside the query answers 422 with the message under `changes.{index}.value`, saving nothing. The saves run in one database transaction. A JSON request gets `updated` and `cells`, each with `id`, `column`, `value`, `display` and `editable`.
* `inlineEdit` carries `batchUrl`, the signed url of the new endpoint, and `batchLimit`. An editor sends `nullable` after `placeholder`, `false` for a checkbox, a toggle or an editor whose `rules()` hold `required`. `updateCells()` on a collection table throws a `LogicException`.
* `UpdateCell` has `prepare()`, `prepareRow()`, `apply()`, `store()`, `storedRow()` and `findMany()`. The new `UpdateCells` action reads all rows of a batch in one `whereIn` query on the query of the table, and once more after the saves, so its reads do not grow with the number of cells. A key the database matches but PHP does not, such as `05` for `5`, is read on its own. The request classes share the new `ValidatesRowKeys` concern and the limit lives in the new `InlineEditLimits` support class.
* New translations `layout.spreadsheet` (`Spreadsheet`, nl `Rekenblad`) and `spreadsheet.label`, `spreadsheet.saved`, `spreadsheet.copied`, `spreadsheet.skipped`, `spreadsheet.too_many` and `spreadsheet.failed` for the renderer.
* `SCHEMA_VERSION` is now `1.19`.

## 1.21.0 - 2026-12-21
* `column()` takes `editable`, an `Editable` editor that lets the renderer change the cell in place: `Editable::text()`, `Editable::select($options)`, `Editable::number($decimals, $min, $max, $step)`, `Editable::checkbox()` or `Editable::toggle()`. An editor takes `rules()` for extra validation rules, `can(fn ($row) => bool)` to allow it per row, `saveUsing(fn ($row, $value) => ...)` to store the value itself and `placeholder()`.
* The column payload carries `editable` after `boolean`: `type`, `options` (a list of `value` and `label`, values as strings), `decimals`, `min`, `max`, `step` and `placeholder`, or `null` on a column that is not editable.
* Every row the user may edit carries `__editable`, a map of column key to the raw value of the cell, only for the editable columns that `AbstractTable::authorizeEdit()` allows and whose `can()` passes for that row. A row without row key gets no `__editable`. A row that already has a `__editable` value throws a `LogicException`. The payload carries `inlineEdit` after `reorder`, with the signed `url` of the new endpoint, or `null` when no column can be edited.
* New signed endpoint `POST /table/update-cell`, named `table.update-cell`, with `id`, `column` and `value`. It answers 403 when `authorizeEdit(Request $request, string $column)` refuses, which it does by default until the table class overrides it, or when `can()` refuses the row, and 404 for a column that is not editable or a row outside the unfiltered query of the table. The value is validated against the rules of the editor type plus `rules()`, with a 422 on `value` for a value that does not fit: a select value must be one of the options, a number must be numeric, an integer without decimals, at most `decimals` decimals otherwise and within `min` and `max`, a checkbox or toggle must be a boolean.
* Without `saveUsing()` the endpoint fills the column on the Eloquent model and saves it, so casts and model events run, or updates the row in the query of the table when it is not built on a model. A JSON request gets `updated`, the new `value`, the rendered `display` and whether the row stays `editable`. Any other request is redirected back.
* Only a table built from a query can be edited. A table on a collection sends no `__editable` and `inlineEdit` is `null`, and `updateCell()` on it throws a `LogicException`. An editable column on a relationship, such as `category.name`, needs `saveUsing()`, otherwise `column()` throws an `InvalidArgumentException`.
* New translations `inline_edit.edit` (`Edit :column`, nl `:column bewerken`), `inline_edit.error`, `inline_edit.forbidden` and `inline_edit.not_found` for the renderer.
* `SCHEMA_VERSION` is now `1.18`.

## 1.20.1 - 2026-12-15
* The payload of a toggle filter carries `defaultValue` after `toggle`, as a string like the option keys. The renderer can then drop the filter from the url when the default option is chosen. Other filters send no `defaultValue`.

## 1.20.0 - 2026-12-15
* New `toggleFilter(key, options, callback, label, defaultValue)`, a single choice filter the renderer shows as a segmented control in the toolbar, such as `['all' => 'All bookings', 'without_subscription' => 'Without subscription']`.
* A toggle filter works like a callback filter without a "no filter" option. Its default value is the first option unless `defaultValue` names another one, and the callback is also called with the default value. A value in the query string that is not one of its options falls back to the default value. As it always has a value, a toggle filter counts as enabled in `hasFiltersEnabled()`, like a select filter with a default value.
* A toggle filter needs at least two options and a default value that is one of them, otherwise `toggleFilter()` throws an `InvalidArgumentException`. It takes no `multiple`, `presets` or `pinned`.
* The filter payload sends a toggle filter like a select filter, without the "no filter" option, plus `toggle: true` after `pinned`. Other filters send no `toggle`.
* `SCHEMA_VERSION` is now `1.17`.

## 1.19.0 - 2026-12-14
* `selectFilter()`, `callbackFilter()`, `textFilter()`, `dateFilter()` and `dateRangeFilter()` take `pinned`. The renderer shows a pinned filter in the toolbar next to the search instead of in the filter dropdown.
* The filter payload carries `pinned: true` on a pinned filter, after `presets`. A filter that is not pinned sends no `pinned`.
* `SCHEMA_VERSION` is now `1.16`.

## 1.18.0 - 2026-12-14
* `selectFilter()` and `callbackFilter()` take `presets`, an ordered map of label to option values, such as `presets: ['Action needed' => [7, 5, 6], 'All open' => [1, 2, 3]]`. The renderer offers each preset as a quick choice that sets the filter to exactly those values.
* The filter payload carries `presets` next to its options, a list of `label` and `values`, with the values as strings like the option keys and without duplicates. A filter without presets sends no `presets`, and a date range filter still sends its own `key` and `label` presets.
* Presets need `multiple: true`, a label and at least one value, and every value must be one of the filter's option keys. Otherwise `selectFilter()` and `callbackFilter()` throw an `InvalidArgumentException`, so a typo in a preset fails at definition instead of filtering on nothing.
* New translations `filters.presets` (`Quick filters`, nl `Snelfilters`), the label of the row of presets, and `filters.only` (`Only`, nl `Alleen`), `filters.only_option` (`Only :label`, nl `Alleen :label`) and `filters.clear_all` (`Clear all`, nl `Alles wissen`) for the actions in the list of a multiple select filter.
* `SCHEMA_VERSION` is now `1.15`.

## 1.17.0 - 2026-12-08
* `selectFilter()` and `callbackFilter()` take `multiple`. The filter payload carries `multiple` (`false` by default), so the renderer can offer several values at once. The value stays one comma separated string in the query, such as `filter[status]=open,in_progress`. A default value can be comma separated too.
* A `multiple` select filter applies a `whereIn` on its values, also on a relationship column such as `category.name`. Values that are not among the filter's options are dropped, and a filter without any known value left applies nothing and does not count as enabled.
* A `multiple` callback filter still receives the raw string as its second argument, plus the known values as a list in a third argument. It is not called when none of its values are among its options. A callback filter without `multiple` is called as before.
* Values are matched case sensitively against the option keys. An option key with a comma can never be chosen in a `multiple` filter, so `selectFilter()` and `callbackFilter()` throw an `InvalidArgumentException` for one when `multiple` is set.
* `SCHEMA_VERSION` is now `1.14`.

## 1.16.0 - 2026-12-07
* `bulkAction()` takes `icon`, a name the renderer resolves the same way as a row action icon, such as `archive`. The bulk action payload carries `icon` (`null` by default).
* `selectionPreset()` takes `icon`. Every entry of `selectionPresets` carries `icon` (`null` by default).
* A table takes `selectionNoun(singular, plural)`, such as `selectionNoun('message', 'messages')`. The payload carries `selectionNoun`, `singular` and `plural`, or `null` without one, so the renderer counts "1 message selected" with `selected_simple`.
* New translation `bulk_actions.selected_count` (`:count selected`, nl `:count geselecteerd`), a shorter count for the bulk actions bar without the word for row. `selected_simple` stays.
* `SCHEMA_VERSION` is now `1.13`.

## 1.15.0 - 2026-12-07
* `bulkAction()` takes `button`. The bulk action payload carries `button` (`false` by default), so the renderer can show the action as a button on the bulk actions bar instead of only in its menu.
* A table takes `selectionPreset(label, matches)`, such as "Select all unread". The payload carries `selectionPresets`, a list of `key` and `label`, and every row the `matches` callable returns `true` for carries `__selectionPresets`, the keys of the presets it matches.
  A row that matches no preset has no `__selectionPresets` key. A row that already has a `__selectionPresets` value throws a `LogicException`.
* `SCHEMA_VERSION` is now `1.12`.

## 1.14.0 - 2026-12-04
* `rowAction()` takes the Inertia visit options `replace`, `preserveState`, `preserveScroll` and `only`. The resolved action then carries them under `visit`, only the ones that are set.
  An action without visit options has no `visit` key, so its payload is unchanged. An empty `only` list counts as not set.
  An action that downloads or opens in a new tab makes no Inertia visit, so visit options on it throw an `InvalidArgumentException`.
* `SCHEMA_VERSION` is now `1.11`.

## 1.13.0 - 2026-12-02
* `rowAction()` takes `newTab`. The resolved action then carries `newTab: true`, so the renderer opens its url in a new tab as a plain link.
  Only a `get` action without `download` can open in a new tab. Any other combination throws an `InvalidArgumentException`.
* `SCHEMA_VERSION` is now `1.10`.

## 1.12.0 - 2026-12-02
* `dateFilter()` and `dateRangeFilter()` take `dateOnly`. A date only column is compared by day in the display timezone, never as a moment.
  The `upcoming` preset then counts today's rows and `past` leaves them out, the same on MySQL, PostgreSQL and SQLite.
  Before, a moment was compared with the date column, so today counted as upcoming on PostgreSQL only.
* Without `dateOnly`, a column with a `date` or `immutable_date` cast on the Eloquent model is treated as date only, also when the column is qualified with the model's table. Other columns keep comparing moments.
  `dateOnly` covers both the column and the `endColumn`, and cuts the bounds of a custom preset to the start of their day.

## 1.11.2 - 2026-12-01
* A `sort` query parameter only sorts on columns marked `sortable`. A request naming any other column is ignored and the default sort applies.
  The payload marks the default sort column as `sorted` then, so the renderer shows the sort that is applied.
* Search inputs and text filters work on a table built from a plain `DB::table()` query. They threw a `TypeError` before.
* `%` and `_` in a search term or text filter value match literally. They acted as `LIKE` wildcards, so searching `%` matched every row.
  A `\` in the term now matches literally on MySQL too.

## 1.11.1 - 2026-12-01
* A select filter payload carries `optionList`, the options as an ordered list of `value` and `label`, next to `options`.
  A JSON object lists integer-like keys first, so filter options keyed by id (`pluck('name', 'id')`) pushed the "show all" option to the bottom of the select.
  `options` is unchanged, so older renderers keep working.

## 1.11.0 - 2026-11-30
* A table takes `density('normal'|'compact')`: `compact` asks the renderer for smaller cell and header padding.
  `TableBuilder::defaultDensity('compact')` sets it for every table of the app; a table's own `density()` still wins.
  The payload carries `density` (`normal` by default), and an unknown density throws an `InvalidArgumentException`.
* `SCHEMA_VERSION` is now `1.9`.

## 1.10.0 - 2026-11-30
* `column()` takes a `url` callable that receives the row and returns the url its cell links to, or `null` for no link
  on that row. The payload carries `columnLinks`: per row, in the same order as `rowLinks`, a map of column key to url
  holding only the columns that link on that row. It is an empty list when no column has a `url`.
* `SCHEMA_VERSION` is now `1.8`.

## 1.9.0 - 2026-11-30
* `rowLink()` takes a `method` (`get`, `post`, `put`, `patch` or `delete`, `get` by default), sent as `rowLinkMethod`,
  so a row click can send a non-GET request, for example to switch into a company. An unknown method throws an
  `InvalidArgumentException`, as does a non-GET row link combined with `modal`, `href` or `newTab`.
* `SCHEMA_VERSION` is now `1.7`.

## 1.8.0 - 2026-11-27
* `searchInput()` and `withGlobalSearch()` take a `normalize` callable, and `column()` takes `normalizeSearch`, that
  transform the typed search term before it is applied, for example to strip spaces from a phone number. It runs on the
  whole term before the term is split into words, also for a collection resource, and a search input whose normalized
  term is empty is skipped. A global search bar has one normalizer for all its columns, and `normalizeSearch` needs
  `searchable: true`. Without it nothing changes, and the payload keeps the value as typed.

## 1.7.0 - 2026-11-24
* A table takes `searchPlacement('inline'|'above')`: `above` asks the renderer to put the global search on its own row
  above the filters, pagination and other toolbar buttons. `TableBuilder::defaultSearchPlacement('above')` sets it for
  every table of the app; a table's own `searchPlacement()` still wins. The payload carries `searchPlacement`
  (`inline` by default), and an unknown placement throws an `InvalidArgumentException`.
* `SCHEMA_VERSION` is now `1.6`.

## 1.6.0 - 2026-11-23
* A table takes `bulkActionsAlwaysVisible()`: the renderer keeps the bulk actions bar visible when no rows are
  selected, with its actions disabled until a row is. The payload carries `bulkActionsAlwaysVisible` (`false` by
  default); `bulkActionsAlwaysVisible(false)` turns it off again.
* `SCHEMA_VERSION` is now `1.5`.

## 1.5.0 - 2026-11-07
* A column takes `headerClasses`: classes for its header cell, sent as `head_class`. The `classes` of a column keep
  reaching the body and totals cells only, so existing tables render as before.
* A column takes `hideBelow: 'sm'|'md'|'lg'|'xl'`, sent as `hide_below`: the renderer hides its header, cells and
  total below that breakpoint, so a less important column drops off on phones without hand-written responsive classes.
  An unknown breakpoint throws an `InvalidArgumentException`. `Column::BREAKPOINTS` lists the valid ones.
* A table takes `gridBelow('md')`: the renderer shows tiles below that breakpoint and the table from it, without a
  toggle. The payload carries `gridBelow` (`null` by default); `gridBelow(null)` turns it off again.
* `SCHEMA_VERSION` is now `1.4`.

## 1.4.0 - 2026-11-07
* Every resolved row action carries `rowKey`: the row key of its row, the same value as the row's `__key` (the model
  key, or the column set with `rowKey()`). A dialog or other consumer can match an action to its row without parsing
  the url. A row without a key sends its actions without `rowKey`.
* `SCHEMA_VERSION` is now `1.3`.

## 1.3.0 - 2026-11-05
* A row action can show only its icon: `iconOnly: true` on `rowAction()`, or `rowActionsIconOnly()` on the table for
  every action that has an icon. An action can opt out of the table default with `iconOnly: false`. The payload
  carries `iconOnly: true` only for an action whose icon resolves for that row, so an action without an icon keeps its
  label and actions without the option are sent exactly as before.
* App-wide row action defaults, both off by default: `TableBuilder::defaultRowActionsIconOnly()` makes the actions
  with an icon icon only on every table (a table overrides it with `rowActionsIconOnly(false)`), and
  `TableBuilder::defaultRowActionIcons()` gives an action without an icon a default icon by its key: `pencil` for
  `edit` and `trash-2` for `delete`, and the `delete` icon for any action with the `delete` method. Pass your own map
  for other keys, such as `['bewerken' => 'pencil', 'verwijderen' => 'trash-2']`. Call them once, in a service
  provider.
* A table can render as a grid of tiles instead of rows: `->grid()`, or `->layout('grid')`. `->layoutToggle()` lets
  the user switch between the list and the grid; the choice lives in the `layout` query key (prefixed like the other
  keys, e.g. `products_layout`) and an unknown value falls back to the configured layout. The payload carries
  `layout` (the layout to render now), `defaultLayout` and `layoutToggle`, and `queryKeys` gains `layout`.
* New translations for the layout toggle (`layout.*`), the sort select of the grid (`sort.*`) and the tile checkbox
  (`select_row`), in English and Dutch.
* `SCHEMA_VERSION` is now `1.2`.

## 1.2.0 - 2026-10-24
* A row action takes an optional `icon`: a name such as `icon: 'power'`, or a closure that gets the row, like `url`,
  `visible` and `confirm`, for an icon per row: `icon: fn (AppTool $tool) => $tool->enabled ? 'power-off' : 'power'`.
  The payload carries `icon` only when there is one, so actions without an icon are sent exactly as before. The core
  only passes the name on; the renderer decides which icon it stands for.
* `SCHEMA_VERSION` is now `1.1`.

## 1.1.0 - 2026-10-20
* The `confirm` of a row action also takes a closure. It gets the row, like `url`, `visible` and `disabled`, and is
  resolved per row, so the payload still carries a string or `null`:
  `confirm: fn (App $app) => "Disconnect {$app->name}?"`. A closure that returns `null` or an empty string asks no
  confirmation for that row. A string confirm works as before.

## 1.0.0 - 2026-10-13
* The PHP side of `tranquil-tools/laravel-vue-table-builder` 1.8.1 plus its unreleased bulk action choices, polling
  and row classes, extracted into a package of its own: `AbstractTable`, `TableBuilder`, `QueryBuilder`, the
  components and concerns, CSV export, the signed bulk-action, reorder and export endpoints, and `make:table`. The
  namespace `TranquilTools\TableBuilder\` is unchanged.
* The payload carries `schemaVersion` (`TableBuilder::SCHEMA_VERSION`, starting at `1.0`) for renderers to check.
* Configuration is read from `config/table-builder.php`. A published `config/vue-table-builder.php` is merged over it
  at registration, logged as deprecated in debug mode, and `config('vue-table-builder.*')` keeps resolving to the merged
  values. Changing `vue-table-builder.*` at runtime no longer affects the tables; set `table-builder.*` instead. List values
  such as `per_page_options` and `routes.middleware` in the legacy file replace the defaults instead of being merged
  by index.
* Translations use the `table-builder::` namespace, with `vue-table-builder::` as an alias. Overrides published in
  `lang/vendor/vue-table-builder` are used until `lang/vendor/table-builder` exists.
* `rowClass()` sends its classes as a list of class names: empty entries and false conditions are dropped, so a
  list like `['', 'font-semibold']` no longer arrives as an object keyed by position.
* The bulk-action and reorder endpoints answer JSON whenever the request expects JSON, without checking for an
  `X-Inertia` header. An Inertia visit asks for HTML, so it still gets the redirect back.
