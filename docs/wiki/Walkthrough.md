By the end of this page you will have a table in a `table_data` field, filled by pasting a copied table, and shown on a page with every cell sanitized.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-tables#installation)) in a Statamic 6.43.2 or later site. The add-on listens for an event the site dispatches when a trigger field is activated in the Control Panel. The add-on serves the `tables` collection's `table` blueprint, which defines the fields below; the table fieldsets that blueprint imports (`uamsweb_common_table`, `uamsweb_common_table_features` and `uamsweb_common_table_style`) are the add-on's own, and the Table set reads its shared fields from `aether-shared` (`aether-shared::uamsweb_common`), so the site supplies only `uamsweb_computed_content_usage`. The site also creates the `tables` collection itself: the add-on serves that collection's blueprint but does not create the collection. The same holds for the `table_spreadsheets` asset container the importer reads from (see [Importing a spreadsheet](Importing-a-spreadsheet.md)). See [Triggers](Triggers.md) for the contract.

## 1. Paste the table

Copy a table from a spreadsheet, a web page, or HTML or CSV text. In the entry's `table_data_paste` field, paste it.

The add-on recognizes three shapes: an HTML `<table>`, tab-separated values (the format a spreadsheet puts on the clipboard) and comma-separated values.

## 2. Activate the paste trigger

Activate the `table_data_paste_trigger` field. The Control Panel replaces the `table_data` value in the open form with the parsed rows. Nothing is saved until the entry is saved.

Every row has the same number of cells: a short row is padded with empty cells to the width of the widest row.

**Note:** a paste with no usable rows leaves `table_data` unchanged.

## 3. Show the table

In the template that renders the table, pass each cell through the modifier:

```antlers
{{ value | sanitize_table_cell }}
```

Links and basic emphasis in a cell survive. Anything else is removed. See [The sanitize_table_cell modifier](The-sanitize_table_cell-modifier.md).

## Go further

- [Importing a spreadsheet](Importing-a-spreadsheet.md): fill the table from an uploaded file instead of a paste.
- [Showing table cells safely](Showing-table-cells-safely.md): links to entries, and what the modifier does to a cell.
