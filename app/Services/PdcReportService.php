<?php

namespace App\Services;

use App\Models\TrnTemplateReportModel;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PDC report builder: checks a report config against PdcReportCatalog and builds ONE statement, one row per
 * mst_biodata.nik (docs/superpowers/specs/2026-11-14-pdc-report-builder-design.md).
 *
 *   SELECT b.nik, <picked fields>
 *   FROM mst_biodata b
 *   LEFT JOIN <master tables>              kode + name of master fields on mst_biodata
 *   LEFT JOIN (<one section>) s1 ...       one derived table per section, one row per nik
 *   WHERE <status> AND <criteria>
 *
 * A single section holds the row valid at As At. A many section packs its rows with GROUP_CONCAT.
 */
class PdcReportService
{
    public const MAX_FIELDS = 150;

    public const MAX_CRITERIA = 30;

    public const MAX_SORT = 5;

    public const MAX_IN_VALUES = 200;

    public const PAGE_SIZE = 50;

    public const MAX_PAGE_SIZE = 500;

    public const STATEMENT_TIMEOUT_SECONDS = 60;

    //# MariaDB cuts GROUP_CONCAT at 1024 characters by default, which would silently shorten a packed cell
    public const GROUP_CONCAT_LENGTH = 1048576;

    public const ITEM_SEPARATOR = '; ';

    /** @param array<string, string> $schemas logical database name => physical schema name */
    public function __construct(private PdcReportCatalog $catalog, private array $schemas)
    {
    }

    //# The service of this request: the physical schema names, and the salary components of the payroll database
    public static function make(): self
    {
        $schemas = TrnTemplateReportModel::schemas();
        $components = DB::select('SELECT kode, nama FROM `'.str_replace('`', '``', $schemas['payroll']).'`.mst_komponen_gaji ORDER BY kode');

        return new self(new PdcReportCatalog(array_map(fn (object $row): array => (array) $row, $components)), $schemas);
    }

    public function catalog(): PdcReportCatalog
    {
        return $this->catalog;
    }

    /**
     * Checks a config and resolves every field against the catalog. Null and a reason when it is not valid.
     *
     * @return ?array<string, mixed>
     */
    public function prepare(mixed $config, ?string &$reason): ?array
    {
        if (! is_array($config)) {
            $reason = 'config must be an object!';

            return null;
        }

        $asAt = $config['as_at'] ?? null;
        if ($asAt === null || $asAt === '') {
            $asAt = Carbon::today()->format('Y-m-d');
        } elseif (! $this->isDate($asAt)) {
            $reason = 'config.as_at must be a date in Y-m-d format!';

            return null;
        }

        $status = $config['status'] ?? 'all';
        if (! in_array($status, ['all', 'active', 'inactive'], true)) {
            $reason = 'config.status must be all, active or inactive!';

            return null;
        }

        $mode = $config['mode'] ?? 'current';
        if (! in_array($mode, ['current', 'history'], true)) {
            $reason = 'config.mode must be current or history!';

            return null;
        }

        $fields = $this->prepareFields($config['fields'] ?? null, $mode, $reason);
        if ($fields === null) {
            return null;
        }
        $criteria = $this->prepareCriteria($config['criteria'] ?? [], $mode, $reason);
        if ($criteria === null) {
            return null;
        }
        $sort = $this->prepareSort($config['sort'] ?? [], $mode, $reason);
        if ($sort === null) {
            return null;
        }

        return ['as_at' => $asAt, 'mode' => $mode, 'status' => $status, 'fields' => $fields, 'criteria' => $criteria, 'sort' => $sort];
    }

    /** @return ?array<int, array<string, mixed>> */
    private function prepareFields(mixed $list, string $reportMode, ?string &$reason): ?array
    {
        if (! is_array($list) || ! array_is_list($list) || $list === []) {
            $reason = 'config.fields must be a non-empty list!';

            return null;
        }
        if (count($list) > self::MAX_FIELDS) {
            $reason = 'Too many fields (max '.self::MAX_FIELDS.')!';

            return null;
        }

        $fields = [];
        $seen = [];
        foreach ($list as $i => $item) {
            $id = is_array($item) ? ($item['id'] ?? null) : null;
            $def = is_string($id) ? $this->catalog->find($id, $reportMode) : null;
            if ($def === null) {
                $reason = "fields[$i]: field ".(is_string($id) ? $id : '')." is unknown!";

                return null;
            }

            $label = $item['label'] ?? $def['label'];
            if (! is_string($label) || trim($label) === '' || mb_strlen($label) > 100) {
                $reason = "fields[$i].label must be a text of 1 to 100 characters!";

                return null;
            }

            $mode = $item['mode'] ?? null;
            if ($def['master'] !== null) {
                $mode ??= 'plus';
                if (! in_array($mode, ['plus', 'amp', 'code', 'name'], true)) {
                    $reason = "fields[$i].mode must be plus (kode + name), amp (kode & name), code (kode only) or name (name only)!";

                    return null;
                }
            } elseif ($mode !== null) {
                $reason = "fields[$i].mode is only for fields that have a kode and a name!";

                return null;
            }

            $key = $id.'|'.($mode ?? '');
            if (isset($seen[$key])) {
                $reason = "fields[$i] is listed twice!";

                return null;
            }
            $seen[$key] = true;
            $fields[] = ['def' => $def, 'label' => trim($label), 'mode' => $mode];
        }

        return $fields;
    }

    /** @return ?array<int, array<string, mixed>> */
    private function prepareCriteria(mixed $list, string $mode, ?string &$reason): ?array
    {
        if (! is_array($list) || ! array_is_list($list)) {
            $reason = 'config.criteria must be a list!';

            return null;
        }
        if (count($list) > self::MAX_CRITERIA) {
            $reason = 'Too many criteria (max '.self::MAX_CRITERIA.')!';

            return null;
        }

        $criteria = [];
        foreach ($list as $i => $item) {
            $id = is_array($item) ? ($item['field'] ?? null) : null;
            $def = is_string($id) ? $this->catalog->find($id, $mode) : null;
            if ($def === null) {
                $reason = "criteria[$i]: field ".(is_string($id) ? $id : '')." is unknown!";

                return null;
            }

            $operator = $item['operator'] ?? null;
            if (! is_string($operator) || ! in_array($operator, $this->catalog->operatorsFor($def['type']), true)) {
                $reason = "criteria[$i]: operator is not allowed on a {$def['type']} field!";

                return null;
            }

            $value = $item['value'] ?? null;
            if (in_array($operator, ['is_null', 'is_not_null'], true)) {
                $value = null;
            } elseif (in_array($operator, ['in', 'not_in'], true)) {
                if (! is_array($value) || ! array_is_list($value) || $value === [] || count($value) > self::MAX_IN_VALUES) {
                    $reason = "criteria[$i].value must be a list of 1 to ".self::MAX_IN_VALUES.' values!';

                    return null;
                }
                foreach ($value as $one) {
                    if (! $this->isValue($def['type'], $one)) {
                        $reason = "criteria[$i].value has a value that is not a valid {$def['type']}!";

                        return null;
                    }
                }
            } elseif (in_array($operator, ['like', 'not_like'], true)) {
                if (! is_string($value) || $value === '' || mb_strlen($value) > 100) {
                    $reason = "criteria[$i].value must be a text of 1 to 100 characters!";

                    return null;
                }
            } elseif (! $this->isValue($def['type'], $value)) {
                $reason = "criteria[$i].value is not a valid {$def['type']}!";

                return null;
            }

            $criteria[] = ['def' => $def, 'operator' => $operator, 'value' => $value];
        }

        return $criteria;
    }

    /** @return ?array<int, array<string, mixed>> */
    private function prepareSort(mixed $list, string $mode, ?string &$reason): ?array
    {
        if (! is_array($list) || ! array_is_list($list)) {
            $reason = 'config.sort must be a list!';

            return null;
        }
        if (count($list) > self::MAX_SORT) {
            $reason = 'Too many sort entries (max '.self::MAX_SORT.')!';

            return null;
        }

        $sort = [];
        $seen = [];
        foreach ($list as $i => $item) {
            $id = is_array($item) ? ($item['field'] ?? null) : null;
            $def = is_string($id) ? $this->catalog->find($id, $mode) : null;
            $dir = is_array($item) ? ($item['dir'] ?? null) : null;
            if ($def === null || ! in_array($dir, ['asc', 'desc'], true)) {
                $reason = "sort[$i] needs a known field and dir (asc or desc)!";

                return null;
            }
            if ($def['kind'] === 'many') {
                $reason = "sort[$i]: $id has many values per employee and cannot be sorted!";

                return null;
            }
            if (isset($seen[$id])) {
                $reason = "sort[$i] is listed twice!";

                return null;
            }
            $seen[$id] = true;
            $sort[] = ['def' => $def, 'dir' => $dir];
        }

        return $sort;
    }

    /**
     * One page of the report.
     *
     * @param  array<string, mixed>  $prepared  from prepare()
     * @return ?array<string, mixed>
     */
    public function run(array $prepared, int $page, int $limit, ?string &$reason): ?array
    {
        $built = $this->buildSql($prepared, $page, $limit);

        DB::statement('SET SESSION group_concat_max_len = '.self::GROUP_CONCAT_LENGTH);
        try {
            $rows = DB::select('SET STATEMENT max_statement_time='.self::STATEMENT_TIMEOUT_SECONDS.' FOR '.$built['sql'], $built['binds']);
        } catch (QueryException $e) {
            //# 1969 = max_statement_time reached. Every other database error goes to the handler in bootstrap/app.php
            if ((int) ($e->errorInfo[1] ?? 0) === 1969) {
                $reason = 'Report took too long, add a criteria (e.g. status or a narrower field)';

                return null;
            }
            throw $e;
        }

        $data = array_map(fn (object $row): array => (array) $row, $rows);
        $hasMore = count($data) > $limit;
        if ($hasMore) {
            array_pop($data);
        }

        return [
            'as_at' => $prepared['as_at'],
            'mode' => $prepared['mode'],
            'columns' => $built['columns'],
            'data' => $data,
            'page' => $page,
            'limit' => $limit,
            'has_more' => $hasMore,
        ];
    }

    /**
     * The statement of a report. One extra row is asked for to know whether there is a next page.
     *
     * @param  array<string, mixed>  $prepared  from prepare()
     * @return array{sql: string, binds: array<int, mixed>, columns: array<int, array<string, mixed>>}
     */
    public function buildSql(array $prepared, int $page, int $limit): array
    {
        $ctx = ['values' => [], 'joins' => [], 'masterJoins' => [], 'sections' => [], 'counter' => 0, 'mode' => $prepared['mode']];

        $select = ['b.nik AS nik'];
        $columns = [['key' => 'nik', 'label' => 'NIK', 'type' => 'text', 'field' => null, 'part' => null]];
        foreach ($prepared['fields'] as $pick) {
            foreach ($this->display($ctx, $pick['def'], $pick['mode']) as [$suffix, $part, $expr]) {
                $key = 'c'.(count($columns) - 1);
                $select[] = "$expr AS $key";
                $columns[] = [
                    'key' => $key,
                    'label' => $pick['label'].$suffix,
                    'type' => $pick['def']['kind'] === 'many' ? 'text' : $pick['def']['type'],
                    'field' => $pick['def']['id'],
                    'part' => $part,
                ];
            }
        }

        $where = [];
        if ($prepared['status'] !== 'all') {
            $active = 'EXISTS (SELECT 1 FROM {hr_transaksi}.trn_riwayat_tingkat_jabatan j WHERE j.nik = b.nik AND j.tanggal_awal <= :asat AND j.tanggal_awal <> \'0000-00-00\''
                .' AND (j.tanggal_akhir IS NULL OR j.tanggal_akhir = \'0000-00-00\' OR j.tanggal_akhir >= :asat))';
            $where[] = $prepared['status'] === 'active' ? $active : "NOT $active";
        }
        foreach ($prepared['criteria'] as $criterion) {
            $where[] = $this->criterion($ctx, $criterion['def'], $criterion['operator'], $criterion['value']);
        }

        $order = [];
        foreach ($prepared['sort'] as $item) {
            $order[] = $this->single($ctx, $item['def'], 'code').' '.strtoupper($item['dir']);
        }
        $order[] = 'b.nik';

        $sql = 'SELECT '.implode(', ', $select).' FROM {hr_master}.mst_biodata b';
        foreach ($ctx['joins'] as $join) {
            $sql .= ' '.$join;
        }
        foreach ($ctx['sections'] as $sid => $section) {
            $sql .= ' LEFT JOIN ('.$this->derived($sid, $section, $ctx['mode']).') '.$section['alias'].' ON '.$section['alias'].'.nik = b.nik';
        }
        if ($where) {
            $sql .= ' WHERE '.implode(' AND ', $where);
        }
        $sql .= ' ORDER BY '.implode(', ', $order);
        $sql .= ' LIMIT '.($limit + 1).' OFFSET '.(($page - 1) * $limit);

        [$sql, $binds] = $this->bind($sql, $ctx['values'], $prepared['as_at']);

        return ['sql' => $sql, 'binds' => $binds, 'columns' => $columns];
    }

    /**
     * The columns a picked field shows: [label suffix, part, SQL].
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $def
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function display(array &$ctx, array $def, ?string $mode): array
    {
        if ($def['kind'] === 'many') {
            if ($def['master'] === null) {
                return [['', 'value', $this->pack($ctx, $def, 'val')]];
            }

            if ($mode === 'code' || $mode === 'name') {
                return [['', $mode, $this->pack($ctx, $def, $mode)]];
            }

            return $mode === 'amp'
                ? [[' Code', 'code', $this->pack($ctx, $def, 'code')], [' Name', 'name', $this->pack($ctx, $def, 'name')]]
                : [['', 'plus', $this->pack($ctx, $def, 'plus')]];
        }
        if ($def['master'] === null) {
            return [['', 'value', $this->single($ctx, $def, 'code')]];
        }

        if ($mode === 'code' || $mode === 'name') {
            return [['', $mode, $this->single($ctx, $def, $mode)]];
        }

        return $mode === 'amp'
            ? [[' Code', 'code', $this->single($ctx, $def, 'code')], [' Name', 'name', $this->single($ctx, $def, 'name')]]
            : [['', 'plus', $this->single($ctx, $def, 'plus')]];
    }

    /**
     * SQL of a field that has one value per employee, usable in SELECT, WHERE and ORDER BY of the outer query.
     * role: code = the value (the kode of a master field), name = the name of a master field, plus = "kode - name".
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $def
     */
    private function single(array &$ctx, array $def, string $role): string
    {
        if ($def['section'] === null) {
            $key = '('.$def['expr'].')';
            if ($def['master'] === null) {
                return $key;
            }
            $alias = $this->baseMasterJoin($ctx, $def);

            return match ($role) {
                'name' => $alias.'.'.$this->nameColumn($def),
                'plus' => "NULLIF(CONCAT_WS(' - ', $key, $alias.".$this->nameColumn($def).'), \'\')',
                default => $key,
            };
        }

        $section = $this->catalog->section($def['section']);
        if ($def['kind'] === 'count') {
            return 'COALESCE('.$this->slot($ctx, $def['section'], 'cnt', 'COUNT(*)').', 0)';
        }

        $wrap = fn (string $sql): string => $def['null_as'] === null ? $sql : "COALESCE($sql, ".(int) $def['null_as'].')';
        //# A closure that takes $ctx by reference: an arrow function would register the column on a copy
        $value = function (string $selectSql, string $slotKey) use (&$ctx, $def, $section): string {
            return $this->slot($ctx, $def['section'], $slotKey, ($section['agg'] ?? false) ? $selectSql : "MAX($selectSql)");
        };
        $expr = $this->sectionExpr($section, $def['expr']);

        if ($def['master'] === null) {
            return $wrap($value($expr, $def['id'].'|val'));
        }
        $kode = $value($expr, $def['id'].'|code');
        if ($role === 'code') {
            return $kode;
        }
        $name = $value($this->sectionMasterJoin($ctx, $def['section'], $def)['alias'].'.'.$this->nameColumn($def), $def['id'].'|name');

        return $role === 'name' ? $name : "NULLIF(CONCAT_WS(' - ', $kode, $name), '')";
    }

    /**
     * SQL of a many field as one cell: the items of the section joined with "; ", in the order of the section.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $def
     */
    private function pack(array &$ctx, array $def, string $role): string
    {
        $section = $this->catalog->section($def['section']);
        $expr = $this->sectionExpr($section, $def['expr']);
        $item = '('.$expr.')';
        if ($def['master'] !== null) {
            $name = $this->sectionMasterJoin($ctx, $def['section'], $def)['alias'].'.'.$this->nameColumn($def);
            $item = match ($role) {
                'name' => $name,
                'plus' => "CONCAT_WS(' - ', $item, $name)",
                default => $item,
            };
        }
        $packed = "GROUP_CONCAT(COALESCE(NULLIF(CAST($item AS CHAR), ''), '-') ORDER BY ".$this->sectionExpr($section, $section['order'])." SEPARATOR '".self::ITEM_SEPARATOR."')";

        return $this->slot($ctx, $def['section'], $def['id'].'|pack_'.$role, $packed);
    }

    /**
     * Registers a column of a section's derived table, returns it as seen from the outer query.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function slot(array &$ctx, string $sid, string $key, string $selectSql): string
    {
        $this->ensureSection($ctx, $sid);
        $section = &$ctx['sections'][$sid];
        if (! isset($section['slots'][$key])) {
            $section['slots'][$key] = 'x'.(count($section['slots']) + 1);
            $section['select'][] = $selectSql.' AS '.$section['slots'][$key];
        }

        return $section['alias'].'.'.$section['slots'][$key];
    }

    /** @param array<string, mixed> $ctx */
    private function ensureSection(array &$ctx, string $sid): void
    {
        if (! isset($ctx['sections'][$sid])) {
            $ctx['sections'][$sid] = ['alias' => 's'.(count($ctx['sections']) + 1), 'select' => [], 'slots' => [], 'joins' => []];
        }
    }

    /**
     * The master table of a field, joined inside the derived table of its section.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $def
     * @return array{alias: string}
     */
    private function sectionMasterJoin(array &$ctx, string $sid, array $def): array
    {
        $this->ensureSection($ctx, $sid);
        $section = &$ctx['sections'][$sid];
        if (! isset($section['joins'][$def['id']])) {
            $alias = 'mi'.(count($section['joins']) + 1);
            $expr = $this->sectionExpr($this->catalog->section($sid), $def['expr']);
            $section['joins'][$def['id']] = ['alias' => $alias, 'sql' => 'LEFT JOIN '.$this->logicalTable($def['master']['table'])." $alias ON $alias.kode = ($expr)"];
        }

        return ['alias' => $section['joins'][$def['id']]['alias']];
    }

    /**
     * The master table of a field of mst_biodata, joined in the outer query.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $def
     */
    private function baseMasterJoin(array &$ctx, array $def): string
    {
        if (! isset($ctx['masterJoins'][$def['id']])) {
            $alias = 'mb'.(count($ctx['masterJoins']) + 1);
            $ctx['masterJoins'][$def['id']] = $alias;
            $ctx['joins'][] = 'LEFT JOIN '.$this->logicalTable($def['master']['table'])." $alias ON $alias.kode = (".$def['expr'].')';
        }

        return $ctx['masterJoins'][$def['id']];
    }

    /**
     * The derived table of a section: one row per employee.
     *
     * @param  array<string, mixed>  $section  the state of the section in the context
     */
    private function derived(string $sid, array $section, string $mode): string
    {
        $def = $this->catalog->section($sid);
        $nik = $def['nik'] ?? 'r.nik';
        $sql = "SELECT $nik AS nik, ".implode(', ', $section['select']).' FROM '.$def['from'];
        foreach ($section['joins'] as $join) {
            $sql .= ' '.$join['sql'];
        }
        $where = $this->sectionWhere($def, $mode);
        if ($where !== null) {
            $sql .= ' WHERE '.$where;
        }

        return $sql." GROUP BY $nik";
    }

    /**
     * The row filter of a section. In current mode a section that keeps a history (POH, Job History, PCN) is cut to the
     * one row valid at As At; every other section, and history mode, uses the plain filter.
     *
     * @param  array<string, mixed>  $section
     */
    private function sectionWhere(array $section, string $mode): ?string
    {
        $current = $mode === 'current' ? ($section['current'] ?? null) : null;
        if ($current === null) {
            return $section['where'];
        }

        return $section['where'] !== null ? '('.$section['where'].') AND '.$current : $current;
    }

    /**
     * WHERE condition of one criterion. A field with many values per employee matches when at least one item matches;
     * the negative operators (ne, not_in, not_like) match when no item matches the positive one.
     *
     * @param  array<string, mixed>  $ctx
     * @param  array<string, mixed>  $def
     */
    private function criterion(array &$ctx, array $def, string $operator, mixed $value): string
    {
        if ($def['kind'] !== 'many') {
            $isLike = in_array($operator, ['like', 'not_like'], true);
            $lhs = $this->single($ctx, $def, $isLike && $def['master'] !== null ? 'name' : 'code');

            return $this->condition($ctx, $lhs, $def['type'], $operator, $value);
        }

        $section = $this->catalog->section($def['section']);
        $expr = $this->sectionExpr($section, $def['expr']);
        $lhs = '('.$expr.')';
        $joins = '';
        if ($def['master'] !== null && in_array($operator, ['like', 'not_like'], true)) {
            $alias = 'mx'.(++$ctx['counter']);
            $joins = ' LEFT JOIN '.$this->logicalTable($def['master']['table'])." $alias ON $alias.kode = $lhs";
            $lhs = $alias.'.'.$this->nameColumn($def);
        }

        $negative = ['ne' => 'eq', 'not_in' => 'in', 'not_like' => 'like', 'is_null' => 'is_not_null'];
        $positive = $negative[$operator] ?? $operator;
        //# is_null / is_not_null on a many field: no item / at least one item has a value
        $cond = $positive === 'is_not_null'
            ? "($lhs IS NOT NULL AND CAST($lhs AS CHAR) <> '')"
            : $this->condition($ctx, $lhs, $def['type'], $positive, $value);
        $rows = $this->sectionWhere($section, $ctx['mode']);
        $exists = 'EXISTS (SELECT 1 FROM '.$section['from'].$joins.' WHERE '
            .($rows !== null ? '('.$rows.') AND ' : '')
            .'('.($section['nik'] ?? 'r.nik').') = b.nik AND '.$cond.')';

        return isset($negative[$operator]) ? "NOT $exists" : $exists;
    }

    /**
     * SQL of one operator on a column. The values are bound, in the order they appear in the statement.
     *
     * @param  array<string, mixed>  $ctx
     */
    private function condition(array &$ctx, string $lhs, string $type, string $operator, mixed $value): string
    {
        $mark = function (mixed $one) use (&$ctx): string {
            $ctx['values'][] = $one;

            return '{{v'.(count($ctx['values']) - 1).'}}';
        };
        $like = fn (string $text): string => '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text).'%';
        $marks = fn (array $list): string => implode(', ', array_map($mark, $list));

        return match ($operator) {
            'eq' => "$lhs = ".$mark($value),
            'ne' => "($lhs <> ".$mark($value)." OR $lhs IS NULL)",
            'like' => "$lhs LIKE ".$mark($like((string) $value))." ESCAPE '!'",
            'not_like' => "($lhs NOT LIKE ".$mark($like((string) $value))." ESCAPE '!' OR $lhs IS NULL)",
            'in' => "$lhs IN (".$marks($value).')',
            'not_in' => "($lhs NOT IN (".$marks($value).") OR $lhs IS NULL)",
            'is_null' => $type === 'text' ? "($lhs IS NULL OR $lhs = '')" : "$lhs IS NULL",
            'is_not_null' => $type === 'text' ? "($lhs IS NOT NULL AND $lhs <> '')" : "$lhs IS NOT NULL",
        };
    }

    /**
     * Replaces the markers by ? in text order and returns the values in that order:
     * {{vN}} = a value of the user, :asat = the As At date, :year_start / :year_end = first and last day of its year.
     * Schema placeholders are replaced by the quoted physical names.
     *
     * @param  array<int, mixed>  $values
     * @return array{0: string, 1: array<int, mixed>}
     */
    private function bind(string $sql, array $values, string $asAt): array
    {
        $year = substr($asAt, 0, 4);
        $binds = [];
        $sql = preg_replace_callback('/\{\{v(\d+)\}\}|:year_start|:year_end|:asat/', function (array $m) use (&$binds, $values, $asAt, $year): string {
            $binds[] = match (true) {
                isset($m[1]) && $m[1] !== '' => $values[(int) $m[1]],
                $m[0] === ':year_start' => $year.'-01-01',
                $m[0] === ':year_end' => $year.'-12-31',
                default => $asAt,
            };

            return '?';
        }, $sql);

        $names = ['{b}' => 'b'];
        foreach ($this->schemas as $logical => $physical) {
            $names['{'.$logical.'}'] = '`'.str_replace('`', '``', $physical).'`';
        }

        return [strtr($sql, $names), $binds];
    }

    //# A field expression of a section, with the macros of the section filled in
    /** @param array<string, mixed> $section */
    private function sectionExpr(array $section, string $expr): string
    {
        $names = [];
        foreach ($section['macros'] ?? [] as $name => $sql) {
            $names['{'.$name.'}'] = $sql;
        }

        return strtr($expr, $names);
    }

    //# hr_master.mst_kota -> {hr_master}.mst_kota
    private function logicalTable(string $logical): string
    {
        [$database, $table] = explode('.', $logical, 2);

        return '{'.$database.'}.'.$table;
    }

    /** @param array<string, mixed> $def */
    private function nameColumn(array $def): string
    {
        return $def['master']['name'];
    }

    private function isDate(mixed $value): bool
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $parsed = \DateTime::createFromFormat('Y-m-d', $value);

        return $parsed !== false && $parsed->format('Y-m-d') === $value;
    }

    private function isValue(string $type, mixed $value): bool
    {
        return match ($type) {
            'number' => is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)),
            'date' => $this->isDate($value),
            default => is_string($value) && $value !== '' && mb_strlen($value) <= 200,
        };
    }
}
