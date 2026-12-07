<?php

return [

    /*
    | Dynamic report builder (ReportController, docs/superpowers/specs/2026-10-28-report-builder-design.md).
    | Logical database names, each resolved at runtime through resolve('db_<name>'), so templates survive the
    | yearly schema rename (_2026 -> _2027).
    */
    'databases' => ['hr_master', 'hr_transaksi', 'payroll', 'ess_master', 'ess_transaction'],

    // Never shown in the tree, never joinable, rejected in custom SQL (fnmatch patterns on the table name).
    'hidden_tables' => ['personal_access_tokens', 'users', '*access_token*'],

    // Access key that may see, run and save custom-SQL templates (kept out of the HRIS Full Access role).
    'sql_key' => 'hris_web.report.report_builder_sql.create',

    // Schemas rejected by name in custom SQL.
    'blocked_schemas' => ['information_schema', 'mysql', 'performance_schema', 'sys'],

    // Metadata cache (tables, columns, relations). refresh=1 on get_report_tree rebuilds it at once.
    'cache_seconds' => 600,

    // Longest join path, counted in tables from the base table (base included).
    'max_path_tables' => 5,

    // Candidate paths returned per table, best first (the frontend shows the first and lets the user switch).
    'path_candidates' => 5,

    // Preview page size: default and maximum rows per request.
    'page_size' => 50,
    'max_page_size' => 500,

    // max_statement_time for every preview query, tree-built or custom SQL.
    'statement_timeout_seconds' => 30,

    // The employee master. Hub columns and FK-less nik columns link here.
    'biodata' => ['table' => 'hr_master.mst_biodata', 'column' => 'nik'],

    // Audit columns pointing at the biodata nik: one-hop links only, never a bridge in a longer path.
    'hub_columns' => ['approved_by', 'rejected_by', 'canceled_by'],

    // Audit columns that never link anywhere: no hub link, no real-FK link, no inferred link. Not just removed from
    // hub_columns, otherwise a real FK on them would become a multi-hop bridge.
    'ignored_link_columns' => ['created_by', 'updated_by'],

    /*
    | Inferred links for columns with no FK: kode_<x> -> <prefix><x> whose primary key is exactly `kode`,
    | id_<x> -> <prefix><x> whose primary key is exactly `id`. Prefixes are tried in order; a name found in
    | more than one database is ambiguous and makes no link.
    */
    'inferred_prefixes' => ['kode' => ['mst_'], 'id' => ['mst_', 'trn_', '']],

    // Never used to infer a link between two tables.
    'generic_columns' => ['id', 'aktif', 'created_at', 'updated_at'],

    /*
    | Many-side numeric columns are summed unless the name matches one of these (fnmatch patterns).
    | Primary-key and FK columns are never summed either; that is checked from the metadata, not here.
    */
    'key_like_patterns' => ['nik', 'kode_*', 'id_*', 'tahun', 'bulan'],
    'rate_patterns' => ['persen*', '*_persen', 'prosen*', 'rate*', '*_rate', 'tarif*', '*_tarif'],

    /*
    | Template config (filters, pick, params): docs/superpowers/specs/2026-10-29-report-builder-aggregates-filters-design.md.
    | Safety caps, checked on save and on preview: nesting depth of condition groups, conditions per template (all trees
    | together), and values in one `in` / `not_in` list.
    */
    'max_condition_depth' => 5,
    'max_conditions' => 50,
    'max_in_values' => 100,

    // information_schema data_type values treated as dates (numbers already use the `numeric` flag of the metadata).
    'date_types' => ['date', 'datetime', 'timestamp'],

    // Operators allowed per column type group. `any` applies to every type; `many` only to a many-side column (filter only).
    'operators' => [
        'number' => ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'between'],
        'date' => ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'between'],
        'text' => ['eq', 'ne', 'contains', 'starts_with', 'in', 'not_in'],
        'any' => ['empty', 'not_empty'],
        'many' => ['has_any', 'has_none'],
    ],

    /*
    | Aggregate columns (config.aggregates) and sort (config.sort): docs/superpowers/specs/2026-10-29-report-builder-phase2-design.md.
    | Caps per template, and the aggregate functions allowed per column type group (`distinct` = list of distinct values).
    */
    'max_aggregates' => 30,
    'max_sort' => 5,
    'aggregates' => [
        'number' => ['sum', 'avg', 'min', 'max', 'count', 'count_distinct', 'distinct'],
        'date' => ['min', 'max', 'count', 'count_distinct', 'distinct'],
        'text' => ['min', 'max', 'count', 'count_distinct', 'distinct'],
    ],

    /*
    | CASE columns (config.calculated): docs/superpowers/specs/2026-10-29-report-builder-phase3-design.md.
    | Caps per template and per CASE column, and the longest text literal in a then / else.
    */
    'max_calculated' => 20,
    'max_cases' => 20,
    'max_literal_length' => 255,

    /*
    | Summary mode (config.mode = summary): docs/superpowers/specs/2026-10-29-report-builder-phase4-design.md.
    | Caps per template, the most rows returned unpaginated (more -> truncated), and the statement timeout of the summary query.
    */
    'max_dimensions' => 10,
    'max_measures' => 30,
    'summary_max_rows' => 1000,
    'summary_statement_timeout_seconds' => 60,

];
