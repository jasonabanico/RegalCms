# Ledger and Search

Both live in the API (`src/Server/app/Ledger`, `src/Server/app/Search`). Neither depends on `Item`
except the Item search mapper and sync, so any site on this base can use them for its own data.

Storage model: **Item** for content, **LedgerEntry** for events and series, **SearchDocument** as a
derived table.

## Ledger (`App\Ledger`)

An append-only table, `ledger_entries`. One row records one thing that happened.

| Column | Use |
|---|---|
| `kind` | Registered category: `enquiry`, `fx-rate`, `price-change`, `audit` |
| `subject_item_id` | The Item the entry concerns |
| `key` | Natural key inside the kind: a currency code, an enquiry id, a field name |
| `occurred_at`, `recorded_at` | When it happened and when it was written (UTC) |
| `number`, `text` | A queryable amount (`DECIMAL(18,4)`) and a short label |
| `data` | `JSON` for everything else |
| `actor_id` | The user, tool or system that wrote it |
| `expires_at` | Retention date. `ledger:purge` deletes expired rows daily |

Rules the code enforces:

- A site registers the kinds it accepts in `config/ledger.php`. An unregistered kind throws `UnknownLedgerKindException`.
- Each kind declares what it needs (`require_key`, `require_number`, `required_data`, ...) and a retention period.
- Saving a change to an entry throws. Deleting one throws unless it has expired. (Eloquent model events,
  in place of the EF Core interceptor.)
- The current value of anything is the newest entry for its kind and key: `$ledger->latest('fx-rate', 'USD')`.

```php
// config/ledger.php
'kinds' => [
    'audit'   => ['require_key' => true],
    'fx-rate' => ['require_key' => true, 'require_number' => true],
    'enquiry' => ['require_key' => true, 'required_data' => ['email'], 'retention_days' => 730],
],

// anywhere
app(\App\Ledger\Ledger::class)->append(new LedgerDraft('fx-rate', key: 'USD', number: 56.12, actorId: 'fx-tool'));
```

## Search (`App\Search`)

One derived table, `search_documents`, for every searchable thing on every site that shares the database.
The table is rebuildable: `php artisan search:reindex` regenerates this site's rows from Items.

Generic filter slots, allocated up front so a new filter needs no migration:

| Slots | MySQL type | Use |
|---|---|---|
| `term1` to `term10` | `JSON` array of strings | Multi-value labels: developer, district, status, tags |
| `num1` to `num10` | `DECIMAL(18,4)` | Ranges and sorting: price, area, bedrooms |
| `date1` to `date5` | `DATETIME(6)`, UTC | Turnover date, last checked |
| `flag1` to `flag5` | `BOOLEAN` | Ready for occupancy, featured |
| `extras` | `JSON` | Display-only values for result cards. Never filtered |

A schema gives each slot a name per content type, so one name can map to different slots on different types.

```php
// config/search.php
'schemas' => [
    'philpropertyguide' => [
        'project' => [
            'developer' => ['term', 1], 'district' => ['term', 2], 'status' => ['term', 3],
            'priceMinPhp' => ['number', 1], 'areaMinM2' => ['number', 2],
            'turnoverDate' => ['date', 1], 'rfo' => ['flag', 1],
        ],
        'guide' => ['topic' => ['term', 1], 'country' => ['term', 2]],
        '*' => ['tag' => ['term', 1]],
    ],
],
```

The same registry can be built in code with `SearchSchemaRegistry::build()->forSite(...)->forType(...)`.

Rows are written through `SearchDocumentBuilder`, which throws on an undeclared name or a value of the
wrong kind. Queries use `SearchRequest`; `SearchSqlBuilder` takes column names from the schema only and
passes every value as a binding.

`php artisan search:indexes` creates indexes for the slots a schema uses: a multi-valued index
(`CAST(termN AS CHAR(191) ARRAY)`) for term slots, which `JSON_OVERLAPS` uses, and
`(site_key, content_type, slot)` for the rest. Unused slots get no index.

### MySQL in place of PostgreSQL

| PostgreSQL (RedGraniteCms) | MySQL (RegalCms) |
|---|---|
| `tsvector` generated column, GIN index, `websearch_to_tsquery` | `FULLTEXT(title, search_text)`, `MATCH ... AGAINST` in boolean mode. `FullTextQuery` turns web-search input into boolean syntax |
| `ts_rank * Boost` | `MATCH ... AGAINST` score `* boost` |
| `text[]` with `&&` and a GIN index | `JSON` array with `JSON_OVERLAPS` and a multi-valued index |
| `NULLS LAST` | `col IS NULL, col` |
| Partial indexes | Plain indexes |
| Composite primary key (site, item, language) | Auto-increment id plus a unique key on (site, item, language) |

Known limits:

- InnoDB full-text ignores words shorter than `innodb_ft_min_token_size` (3) and its stopword list, and
  only sees committed rows. There is no per-language stemming, unlike PostgreSQL's `english` configuration.
- Term values are at most 191 characters (the multi-valued index key).
- Distance uses a bounding box plus a haversine check on `latitude` and `longitude`. Move to a spatial
  `POINT` column with an SRID when you need polygons.
- No facet counts yet.
