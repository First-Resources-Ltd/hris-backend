<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TrnTemplateReportModel extends ParentModel
{
    private const NUMERIC_TYPES = ['tinyint', 'smallint', 'mediumint', 'int', 'bigint', 'decimal', 'float', 'double'];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_template_report";
    }

    public function detail(): HasMany
    {
        return $this->hasMany(TrnTemplateReportDetailModel::class, 'id_trn_template_report', 'id');
    }

    /** Logical db name => physical schema, e.g. 'payroll' => 'u1043214_payroll_2026'. */
    public static function schemas(): array
    {
        $schemas = [];
        foreach (config('report_builder.databases') as $logical) {
            $schemas[$logical] = rtrim(resolve('db_prefix') . resolve('db_' . $logical), '.');
        }
        return $schemas;
    }

    /**
     * Tables, columns and links of the five report databases, cached.
     * tables['payroll.trn_bpjs_kes'] = ['columns' => [name => ['type', 'numeric']], 'pk' => [...], 'unique' => [column => true]]
     * links[] = ['child', 'child_column', 'parent', 'parent_column', 'kind' => fk|hub|inferred], each stored once as child -> parent.
     */
    public static function metadata(bool $refresh = false): array
    {
        $schemas = self::schemas();
        // The key carries the schema names, so the yearly rename starts a fresh cache.
        $cacheKey = 'report_builder:metadata:' . md5(implode(',', $schemas));
        if ($refresh) Cache::forget($cacheKey);

        return Cache::remember($cacheKey, config('report_builder.cache_seconds'), function () use ($schemas) {
            $in = implode(',', array_fill(0, count($schemas), '?'));
            $bind = array_values($schemas);

            $tables = DB::select("SELECT table_schema AS s, table_name AS t FROM information_schema.tables
                WHERE table_schema IN ($in) AND table_type = 'BASE TABLE'", $bind);
            $columns = DB::select("SELECT table_schema AS s, table_name AS t, column_name AS c, data_type AS type
                FROM information_schema.columns WHERE table_schema IN ($in) ORDER BY table_schema, table_name, ordinal_position", $bind);
            $fks = DB::select("SELECT table_schema AS s, table_name AS t, column_name AS c,
                referenced_table_schema AS rs, referenced_table_name AS rt, referenced_column_name AS rc
                FROM information_schema.key_column_usage WHERE table_schema IN ($in) AND referenced_table_name IS NOT NULL", $bind);
            $uniques = DB::select("SELECT table_schema AS s, table_name AS t, index_name AS i, column_name AS c
                FROM information_schema.statistics WHERE table_schema IN ($in) AND non_unique = 0", $bind);

            return self::buildMetadata(array_flip($schemas), $tables, $columns, $fks, $uniques);
        });
    }

    /** Turns the four information_schema results into tables + links. $logicalOf: physical schema => logical name. */
    private static function buildMetadata(array $logicalOf, array $tables, array $columns, array $fks, array $uniques): array
    {
        $hubColumns = config('report_builder.hub_columns');
        $ignored = config('report_builder.ignored_link_columns');
        $biodata = config('report_builder.biodata');
        $generic = config('report_builder.generic_columns');
        $prefixes = config('report_builder.inferred_prefixes');
        $name = fn ($schema, $table) => isset($logicalOf[$schema]) && !self::isHidden($table) ? $logicalOf[$schema] . '.' . $table : null;

        $meta = ['tables' => [], 'links' => []];
        foreach ($tables as $row) {
            if ($key = $name($row->s, $row->t)) $meta['tables'][$key] = ['columns' => [], 'pk' => [], 'unique' => []];
        }
        foreach ($columns as $row) {
            $key = $name($row->s, $row->t);
            if (!isset($meta['tables'][$key])) continue;
            $type = strtolower($row->type);
            $meta['tables'][$key]['columns'][$row->c] = ['type' => $type, 'numeric' => in_array($type, self::NUMERIC_TYPES)];
        }

        // Unique indexes: only single-column ones make a column unique. PRIMARY also gives the pk (all its columns).
        $indexColumns = [];
        foreach ($uniques as $row) {
            if ($key = $name($row->s, $row->t)) $indexColumns[$key][$row->i][] = $row->c;
        }
        foreach ($indexColumns as $key => $indexes) {
            if (!isset($meta['tables'][$key])) continue;
            foreach ($indexes as $index => $cols) {
                if ($index === 'PRIMARY') $meta['tables'][$key]['pk'] = $cols;
                if (count($cols) === 1) $meta['tables'][$key]['unique'][$cols[0]] = true;
            }
        }
        $byName = []; // bare table name => logical keys, to find inferred targets in any database
        foreach (array_keys($meta['tables']) as $key) $byName[explode('.', $key, 2)[1]][] = $key;

        // Real foreign keys. Hub columns are skipped here and added as hub links below.
        $hasFk = [];
        foreach ($fks as $row) {
            $child = $name($row->s, $row->t);
            $parent = $name($row->rs, $row->rt);
            if (!isset($meta['tables'][$child])) continue;
            $hasFk[$child][$row->c] = true;
            if (!isset($meta['tables'][$parent]) || in_array($row->c, $hubColumns) || in_array($row->c, $ignored)) continue;
            $meta['links'][] = ['child' => $child, 'child_column' => $row->c, 'parent' => $parent, 'parent_column' => $row->rc, 'kind' => 'fk'];
        }

        $biodataExists = isset($meta['tables'][$biodata['table']]['columns'][$biodata['column']]);
        foreach ($meta['tables'] as $key => $table) {
            foreach ($table['columns'] as $column => $info) {
                if (in_array($column, $ignored)) continue;
                if (in_array($column, $hubColumns)) {
                    if ($biodataExists && $key !== $biodata['table']) {
                        $meta['links'][] = ['child' => $key, 'child_column' => $column, 'parent' => $biodata['table'],
                            'parent_column' => $biodata['column'], 'kind' => 'hub'];
                    }
                    continue;
                }
                if (isset($hasFk[$key][$column]) || in_array($column, $generic)) continue;
                $target = self::inferredTarget($meta['tables'], $byName, $prefixes, $biodata, $biodataExists, $key, $column);
                if ($target) {
                    $meta['links'][] = ['child' => $key, 'child_column' => $column, 'parent' => $target[0], 'parent_column' => $target[1], 'kind' => 'inferred'];
                }
            }
        }

        // The same FK can be declared twice under two constraint names; keep one link per (child column, parent column).
        $meta['links'] = array_values(array_reduce($meta['links'], function ($carry, $link) {
            $carry[$link['child'] . '.' . $link['child_column'] . '>' . $link['parent'] . '.' . $link['parent_column']] ??= $link;
            return $carry;
        }, []));

        ksort($meta['tables']);
        return $meta;
    }

    /** [parent table, parent column] for an FK-less column by naming convention, or null. */
    private static function inferredTarget(array $tables, array $byName, array $prefixes, array $biodata, bool $biodataExists, string $key, string $column): ?array
    {
        if ($column === $biodata['column']) {
            return $biodataExists && $key !== $biodata['table'] ? [$biodata['table'], $biodata['column']] : null;
        }
        if (!preg_match('/^(kode|id)_(.+)$/', $column, $match)) return null;
        [, $pk, $base] = $match;
        foreach ($prefixes[$pk] as $prefix) {
            $found = array_values(array_filter($byName[$prefix . $base] ?? [], fn ($t) => $tables[$t]['pk'] === [$pk]));
            if (count($found) > 1) return null; // same name in two databases: ambiguous
            if (count($found) === 1) return $found[0] === $key ? null : [$found[0], $pk];
        }
        return null;
    }

    /** True for tables that must never be shown or joined (config report_builder.hidden_tables, fnmatch patterns). */
    public static function isHidden(string $table): bool
    {
        foreach (config('report_builder.hidden_tables') as $pattern) {
            if (fnmatch($pattern, $table)) return true;
        }
        return false;
    }
}
