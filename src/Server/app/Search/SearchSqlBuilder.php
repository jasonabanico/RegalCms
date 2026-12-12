<?php

namespace App\Search;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Builds the MySQL for a SearchRequest. Column names come from the schema only; every value is
 * passed as a binding.
 */
final class SearchSqlBuilder
{
    public const TABLE = 'search_documents';

    public const FULLTEXT_COLUMNS = 'd.title, d.search_text';

    public static function build(SearchRequest $request, SearchSchemaRegistry $schemas, int $maxTake = 100): SearchSql
    {
        $where = [];
        $bindings = [];

        $where[] = 'd.site_key = ?';
        $bindings[] = $request->siteKey;

        // Visibility: public rows, plus private rows whose access key the caller holds.
        if ($request->accessKeys === []) {
            $where[] = "d.visibility = '".SearchDocument::VISIBILITY_PUBLIC."'";
        } else {
            $where[] = "(d.visibility = '".SearchDocument::VISIBILITY_PUBLIC."' OR d.access_key IN (".self::marks($request->accessKeys).'))';
            array_push($bindings, ...array_values($request->accessKeys));
        }

        if (! blank($request->language)) {
            $where[] = 'd.language = ?';
            $bindings[] = $request->language;
        }

        if (! empty($request->contentTypes)) {
            $where[] = 'd.content_type IN ('.self::marks($request->contentTypes).')';
            array_push($bindings, ...array_values($request->contentTypes));
        }

        $booleanQuery = null;
        if (! blank($request->text)) {
            $booleanQuery = FullTextQuery::toBoolean($request->text);
            if ($booleanQuery === '') {
                $where[] = 'FALSE';
                $booleanQuery = null;
            } else {
                $where[] = 'MATCH('.self::FULLTEXT_COLUMNS.') AGAINST (? IN BOOLEAN MODE)';
                $bindings[] = $booleanQuery;
            }
        }

        $scopes = self::scopes($request, $schemas);

        foreach ($request->terms as $f) {
            $anyOf = array_values($f['anyOf'] ?? []);
            if ($anyOf === []) {
                continue;
            }
            [$sql, $b] = self::forAttribute($scopes, $f['attribute'], SlotKind::Term,
                fn (string $col) => ["JSON_OVERLAPS(d.{$col}, CAST(? AS JSON))", [json_encode($anyOf, JSON_UNESCAPED_UNICODE)]]);
            $where[] = $sql;
            array_push($bindings, ...$b);
        }

        foreach ($request->ranges as $f) {
            $min = $f['min'] ?? null;
            $max = $f['max'] ?? null;
            if ($min === null && $max === null) {
                continue;
            }
            [$sql, $b] = self::forAttribute($scopes, $f['attribute'], SlotKind::Number, fn (string $col) => self::range($col, $min, $max));
            $where[] = $sql;
            array_push($bindings, ...$b);
        }

        foreach ($request->dateRanges as $f) {
            $from = isset($f['from']) ? self::utc($f['from']) : null;
            $to = isset($f['to']) ? self::utc($f['to']) : null;
            if ($from === null && $to === null) {
                continue;
            }
            [$sql, $b] = self::forAttribute($scopes, $f['attribute'], SlotKind::Date, fn (string $col) => self::range($col, $from, $to));
            $where[] = $sql;
            array_push($bindings, ...$b);
        }

        foreach ($request->flags as $f) {
            $value = $f['value'] ? 1 : 0;
            [$sql, $b] = self::forAttribute($scopes, $f['attribute'], SlotKind::Flag, fn (string $col) => ["d.{$col} = ?", [$value]]);
            $where[] = $sql;
            array_push($bindings, ...$b);
        }

        if ($request->near !== null) {
            $lat = (float) $request->near['latitude'];
            $lng = (float) $request->near['longitude'];
            $radius = (float) $request->near['radiusMetres'];
            if ($radius <= 0) {
                throw new InvalidArgumentException('Radius must be above zero.');
            }
            // A bounding box lets the coordinate index trim rows before the exact distance check.
            $dLat = $radius / 111320.0;
            $where[] = 'd.latitude BETWEEN ? AND ?';
            array_push($bindings, $lat - $dLat, $lat + $dLat);
            $cosLat = cos(deg2rad($lat));
            if ($cosLat > 0.01) {
                $dLng = $radius / (111320.0 * $cosLat);
                $where[] = 'd.longitude BETWEEN ? AND ?';
                array_push($bindings, $lng - $dLng, $lng + $dLng);
            }
            $where[] = '(6371000 * 2 * ASIN(SQRT('
                .'POWER(SIN(RADIANS(d.latitude - ?) / 2), 2) + '
                .'COS(RADIANS(?)) * COS(RADIANS(d.latitude)) * POWER(SIN(RADIANS(d.longitude - ?) / 2), 2)'
                .'))) <= ?';
            array_push($bindings, $lat, $lat, $lng, $radius);
        }

        $whereSql = implode("\n  AND ", $where);
        [$order, $orderBindings] = self::orderBy($request, $scopes, $booleanQuery);
        $take = max(1, min($request->take, $maxTake));
        $skip = max(0, $request->skip);

        $table = self::TABLE;
        $select = "SELECT d.* FROM {$table} d\nWHERE {$whereSql}\nORDER BY {$order}\nLIMIT {$take} OFFSET {$skip}";
        $count = "SELECT COUNT(*) AS total FROM {$table} d\nWHERE {$whereSql}";

        return new SearchSql($select, [...$bindings, ...$orderBindings], $count, $bindings);
    }

    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }

    private static function utc(DateTimeInterface|string $value): string
    {
        return Carbon::parse($value)->utc()->format('Y-m-d H:i:s.u');
    }

    /** @return array{0:string, 1:array} */
    private static function range(string $column, mixed $low, mixed $high): array
    {
        return match (true) {
            $low !== null && $high !== null => ["d.{$column} BETWEEN ? AND ?", [$low, $high]],
            $low !== null => ["d.{$column} >= ?", [$low]],
            default => ["d.{$column} <= ?", [$high]],
        };
    }

    /**
     * Each scope is a group of content types that share one schema, with the predicate that selects
     * them. An attribute can live in a different slot per scope.
     *
     * @return array<int, array{schema:?SearchTypeSchema, sql:string, bindings:array}>
     */
    private static function scopes(SearchRequest $request, SearchSchemaRegistry $schemas): array
    {
        $scopes = [];
        if (! empty($request->contentTypes)) {
            $groups = [];
            foreach (array_unique($request->contentTypes) as $type) {
                $schema = $schemas->resolve($request->siteKey, $type);
                $key = $schema === null ? '' : $schema->contentType;
                $groups[$key]['schema'] = $schema;
                $groups[$key]['types'][] = $type;
            }
            foreach ($groups as $g) {
                $scopes[] = ['schema' => $g['schema'], 'sql' => 'd.content_type IN ('.self::marks($g['types']).')', 'bindings' => $g['types']];
            }

            return $scopes;
        }

        $site = $schemas->forSite($request->siteKey);
        $explicit = array_values(array_filter($site, fn ($s) => $s->contentType !== SearchTypeSchema::ANY_TYPE));
        foreach ($explicit as $schema) {
            $scopes[] = ['schema' => $schema, 'sql' => 'd.content_type = ?', 'bindings' => [$schema->contentType]];
        }
        $fallback = current(array_filter($site, fn ($s) => $s->contentType === SearchTypeSchema::ANY_TYPE)) ?: null;
        if ($fallback !== null) {
            $others = array_map(fn ($s) => $s->contentType, $explicit);
            $scopes[] = $others === []
                ? ['schema' => $fallback, 'sql' => 'TRUE', 'bindings' => []]
                : ['schema' => $fallback, 'sql' => 'd.content_type NOT IN ('.self::marks($others).')', 'bindings' => $others];
        }

        return $scopes;
    }

    /**
     * @param  callable(string): array{0:string, 1:array}  $condition
     * @return array{0:string, 1:array}
     */
    private static function forAttribute(array $scopes, string $attribute, SlotKind $kind, callable $condition): array
    {
        $branches = [];
        $bindings = [];
        foreach ($scopes as $scope) {
            if ($scope['schema'] === null || $scope['schema']->find($attribute) === null) {
                continue;
            }
            $column = $scope['schema']->get($attribute, $kind)->column();
            [$sql, $b] = $condition($column);
            $branches[] = "({$scope['sql']} AND {$sql})";
            array_push($bindings, ...$scope['bindings'], ...$b);
        }

        // No searched content type declares this attribute, so nothing can match it.
        if ($branches === []) {
            return ['FALSE', []];
        }

        return ['('.implode(' OR ', $branches).')', $bindings];
    }

    /** @return array{0:string, 1:array} */
    private static function orderBy(SearchRequest $request, array $scopes, ?string $booleanQuery): array
    {
        if ($request->orderByNumber !== null) {
            $name = $request->orderByNumber['attribute'];
            $columns = [];
            foreach ($scopes as $scope) {
                if ($scope['schema'] !== null && $scope['schema']->find($name) !== null) {
                    $columns[] = $scope['schema']->get($name, SlotKind::Number)->column();
                }
            }
            $columns = array_values(array_unique($columns));
            if (count($columns) !== 1) {
                throw new SearchSchemaException("Cannot sort by '{$name}': the searched content types do not share one column for it.");
            }
            $dir = ($request->orderByNumber['descending'] ?? false) ? 'DESC' : 'ASC';

            // NULLS LAST, which MySQL spells as a leading IS NULL sort.
            return ["d.{$columns[0]} IS NULL, d.{$columns[0]} {$dir}, d.item_id", []];
        }

        return match ($request->sort) {
            SearchSort::Newest => ['d.published_at DESC, d.item_id', []],
            SearchSort::Oldest => ['d.published_at ASC, d.item_id', []],
            SearchSort::Updated => ['d.updated_at DESC, d.item_id', []],
            SearchSort::Relevance => $booleanQuery === null
                ? ['d.boost DESC, d.published_at DESC, d.item_id', []]
                : ['MATCH('.self::FULLTEXT_COLUMNS.') AGAINST (? IN BOOLEAN MODE) * d.boost DESC, d.published_at DESC, d.item_id', [$booleanQuery]],
        };
    }
}
