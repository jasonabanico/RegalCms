<?php

namespace App\Search;

use Illuminate\Support\Facades\DB;

/**
 * Indexes for the slots a schema uses. Unused slots get no index. Term slots get a multi-valued
 * index, which JSON_OVERLAPS uses; other slots get (site_key, content_type, slot).
 */
final class SearchSlotIndexes
{
    /** @return array<string, string> index name => CREATE INDEX statement */
    public static function statements(SearchSchemaRegistry $schemas): array
    {
        $used = [];
        foreach ($schemas->all() as $schema) {
            foreach ($schema->attributes as $a) {
                $used[$a->column()] = $a->kind;
            }
        }
        ksort($used, SORT_NATURAL);

        $table = SearchSqlBuilder::TABLE;
        $sql = [];
        foreach ($used as $column => $kind) {
            $name = "ix_{$table}_{$column}";
            $sql[$name] = $kind === SlotKind::Term
                ? "CREATE INDEX {$name} ON {$table} ((CAST({$column} AS CHAR(".SearchDocumentBuilder::MAX_TERM_LENGTH.') ARRAY)))'
                : "CREATE INDEX {$name} ON {$table} (site_key, content_type, {$column})";
        }

        return $sql;
    }

    /** Creates the missing indexes and returns the names it created. */
    public static function apply(SearchSchemaRegistry $schemas): array
    {
        $existing = collect(DB::select(
            'SELECT DISTINCT INDEX_NAME AS name FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [SearchSqlBuilder::TABLE]
        ))->pluck('name')->all();

        $created = [];
        foreach (self::statements($schemas) as $name => $statement) {
            if (! in_array($name, $existing, true)) {
                DB::statement($statement);
                $created[] = $name;
            }
        }

        return $created;
    }
}
