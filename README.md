# Migration NDJSON

## Introduction

This module adds two data parsers to
[Migrate Plus](https://www.drupal.org/project/migrate_plus), so that migrations
can read newline-delimited JSON (NDJSON). In an NDJSON file, each line is a JSON
object:

```
{"id": 1, "name": "First Record"}
{"id": 2, "name": "Second Record"}
```

| | `ndjson` | `ndjson_stream` |
|---|---|---|
| Reads | Files and web addresses | Local files only |
| Memory | Several times the size of the file | One record at a time |
| Malformed line in strict mode | Nothing from that file is imported | Earlier records are imported |

Use `ndjson` unless the file is too large for PHP's memory limit.


## Requirements

- Drupal 11.5 or later
- PHP 8.3 or later
- [Migrate Plus](https://www.drupal.org/project/migrate_plus) 6.0.11 or later
- The [sunaoka/ndjson](https://github.com/sunaoka/ndjson) library

To run migrations with Drush or in the user interface, you may also want
[Migrate Tools](https://www.drupal.org/project/migrate_tools).


## Installation

Install as you would normally install a contributed Drupal module. For further
information, see
[Installing Drupal Modules](https://www.drupal.org/docs/extending-drupal/installing-drupal-modules).

If you copy the module to your site without Composer, install the library
separately: `composer require sunaoka/ndjson`.


## Configuration

The module has no settings page. Choose a parser in the `source` section of a
migration:

```yaml
source:
  plugin: url
  data_fetcher_plugin: file
  data_parser_plugin: ndjson
  urls:
    - 'file:///path/to/data.ndjson'
  fields:
    - name: id
      label: 'Record ID'
      selector: id
    - name: name
      label: 'Name'
      selector: name
  ids:
    id:
      type: integer
```

Migrate Plus requires `fields` and `ids`. There are complete migrations in
`examples/migrations`.

To read from a web address with `ndjson`, set `data_fetcher_plugin` to `http`.
`ndjson_stream` opens files itself and does not use the data fetcher. It accepts
paths, `file://` addresses and Drupal's local file systems, such as `public://`.

### `strict_mode`

What to do with a malformed line, which is one that is not a JSON object.

- `true` (default): stop the migration with an error that names the file and the
  line.
- `false`: skip the line and log a warning.

`ndjson_stream` only finds a malformed line when it gets there, so the records
before it have been imported by then, except for the last one: Migrate reads one
record ahead. Correct the file and run the migration again to import the rest.

Be careful with `strict_mode: false` if you import with Drush's `--sync` option,
which deletes content that is no longer in the source. Skipped lines count as no
longer in the source.

### `item_selector`

The path of the property that has the data, if it is not at the top level of
each line. With `item_selector: /data`, this line gives a record with a `title`:

```
{"id": 1, "data": {"title": "First Record"}}
```

The selectors of the fields start from that property. Each line gives one
record, also if the property is a list. Lines without the property, or where it
is empty, are left out without a message.

### Large files

Migrate may read the whole file an extra time to count the records. Add
`skip_count: true` to the source to prevent that.


## Troubleshooting

- **Malformed NDJSON at line ...:** the line is not a JSON object. Look at it
  with `sed -n '42p' data.ndjson | jq .`, or set `strict_mode: false`.
- **Could not open the NDJSON file ...:** check the path, and that the user that
  runs PHP can read the file.
- **The ndjson_stream parser can only read local files:** use `ndjson`, or
  download the file first.
- **Nothing is imported, without an error:** check the `item_selector`.
- **Only the first page of a paged source is imported:** Migrate Plus's `pager`
  settings that use a `selector` do not work with NDJSON.

Skipped lines are in the log, under the type `migration_ndjson`.


## Maintainers

- [slattery](https://github.com/slattery)
