<?php

namespace Tests\Unit;

use App\Services\PdcReportCatalog;
use App\Services\PdcReportService;
use PHPUnit\Framework\TestCase;

/**
 * Config check and SQL text of the PDC report builder. No database: the schema names are fake.
 */
class PdcReportServiceTest extends TestCase
{
    private function service(array $components = []): PdcReportService
    {
        $schemas = [
            'hr_master' => 'm_2026', 'hr_transaksi' => 't_2026', 'payroll' => 'p_2026',
            'ess_master' => 'em', 'ess_transaction' => 'et',
        ];

        return new PdcReportService(new PdcReportCatalog($components), $schemas);
    }

    /** @return array<string, mixed> */
    private function prepared(array $config): array
    {
        $prepared = $this->service()->prepare($config, $reason);
        $this->assertNotNull($prepared, (string) $reason);

        return $prepared;
    }

    private function reason(array $config): string
    {
        $this->assertNull($this->service()->prepare($config, $reason));

        return (string) $reason;
    }

    public function test_a_config_with_one_field_is_valid_and_defaults_to_today_and_all_status(): void
    {
        $prepared = $this->prepared(['fields' => [['id' => 'personal.personal_data.first_name']]]);

        $this->assertSame(date('Y-m-d'), $prepared['as_at']);
        $this->assertSame('all', $prepared['status']);
        $this->assertSame('First Name', $prepared['fields'][0]['label']);
        $this->assertNull($prepared['fields'][0]['mode']);
    }

    public function test_master_fields_default_to_plus_and_other_fields_refuse_a_mode(): void
    {
        $prepared = $this->prepared(['fields' => [['id' => 'personal.personal_data.religion']]]);
        $this->assertSame('plus', $prepared['fields'][0]['mode']);

        $this->assertSame('fields[0].mode is only for fields that have a kode and a name!',
            $this->reason(['fields' => [['id' => 'personal.personal_data.first_name', 'mode' => 'amp']]]));
        $this->assertSame('fields[0].mode must be plus (kode + name), amp (kode & name), code (kode only) or name (name only)!',
            $this->reason(['fields' => [['id' => 'personal.personal_data.religion', 'mode' => 'both']]]));
        $this->assertSame('fields[2] is listed twice!', $this->reason(['fields' => [
            ['id' => 'personal.personal_data.religion', 'mode' => 'code'],
            ['id' => 'personal.personal_data.religion', 'mode' => 'name'],
            ['id' => 'personal.personal_data.religion', 'mode' => 'name'],
        ]]));
    }

    public function test_bad_configs_are_refused_with_a_reason(): void
    {
        $first = ['id' => 'personal.personal_data.first_name'];

        $this->assertSame('config.fields must be a non-empty list!', $this->reason(['fields' => []]));
        $this->assertSame('fields[0]: field nope is unknown!', $this->reason(['fields' => [['id' => 'nope']]]));
        $this->assertSame('fields[1] is listed twice!', $this->reason(['fields' => [$first, $first]]));
        $this->assertSame('config.as_at must be a date in Y-m-d format!', $this->reason(['as_at' => '2026-02-30', 'fields' => [$first]]));
        $this->assertSame('config.status must be all, active or inactive!', $this->reason(['status' => 'x', 'fields' => [$first]]));
        $this->assertSame('criteria[0]: operator is not allowed on a date field!', $this->reason(['fields' => [$first], 'criteria' => [
            ['field' => 'personal.personal_data.birth_date', 'operator' => 'like', 'value' => '19']]]));
        $this->assertSame('criteria[0].value must be a list of 1 to 200 values!', $this->reason(['fields' => [$first], 'criteria' => [
            ['field' => 'personal.personal_data.gender', 'operator' => 'in', 'value' => 'Male']]]));
        $this->assertSame('criteria[0].value is not a valid date!', $this->reason(['fields' => [$first], 'criteria' => [
            ['field' => 'personal.personal_data.birth_date', 'operator' => 'eq', 'value' => 'soon']]]));
        $this->assertSame('sort[0]: personal.family.name has many values per employee and cannot be sorted!', $this->reason(['fields' => [$first], 'sort' => [
            ['field' => 'personal.family.name', 'dir' => 'asc']]]));
        $this->assertSame('Too many fields (max 150)!', $this->reason(['fields' => array_fill(0, 151, $first)]));
    }

    public function test_single_fields_come_from_one_row_per_nik_with_values_bound_in_text_order(): void
    {
        $built = $this->service()->buildSql($this->prepared([
            'as_at' => '2026-06-30',
            'status' => 'active',
            'fields' => [['id' => 'personal.personal_data.first_name'], ['id' => 'personal.personal_data.age']],
            'criteria' => [['field' => 'personal.personal_data.gender', 'operator' => 'eq', 'value' => 'Male']],
            'sort' => [['field' => 'personal.personal_data.birth_date', 'dir' => 'desc']],
        ]), 2, 10);

        $this->assertStringStartsWith('SELECT b.nik AS nik, ', $built['sql']);
        $this->assertStringContainsString('FROM `m_2026`.mst_biodata b', $built['sql']);
        $this->assertStringContainsString('LIMIT 11 OFFSET 10', $built['sql']);
        $this->assertStringEndsWith('ORDER BY (NULLIF(b.tanggal_lahir, \'0000-00-00\')) DESC, b.nik LIMIT 11 OFFSET 10', $built['sql']);
        $this->assertSame(0, preg_match('/:asat|\{\{v|\{b\}|\{hr_/', $built['sql']), 'a marker or placeholder is left in the SQL');
        //# age: 3 times :asat, status: 2 times, then the one value of the criterion
        $this->assertSame(array_merge(array_fill(0, 3, '2026-06-30'), array_fill(0, 2, '2026-06-30'), ['Male']), $built['binds']);
        $this->assertSame(['nik', 'c0', 'c1'], array_column($built['columns'], 'key'));
    }

    public function test_master_fields_make_one_column_for_plus_and_two_for_amp(): void
    {
        $plus = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'personal.personal_data.religion', 'mode' => 'plus']]]), 1, 5);
        $amp = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'personal.personal_data.religion', 'mode' => 'amp', 'label' => 'Religion']]]), 1, 5);

        $this->assertSame(['NIK', 'Religion'], array_column($plus['columns'], 'label'));
        $this->assertStringContainsString("NULLIF(CONCAT_WS(' - ', (b.kode_agama), mb1.nama), '')", $plus['sql']);
        $this->assertStringContainsString('LEFT JOIN `m_2026`.mst_agama mb1 ON mb1.kode = (b.kode_agama)', $plus['sql']);
        $this->assertSame(['NIK', 'Religion Code', 'Religion Name'], array_column($amp['columns'], 'label'));
    }

    public function test_code_and_name_modes_make_one_column_with_that_part(): void
    {
        $built = $this->service()->buildSql($this->prepared(['fields' => [
            ['id' => 'personal.personal_data.religion', 'mode' => 'code', 'label' => 'Religion'],
            ['id' => 'personal.personal_data.religion', 'mode' => 'name', 'label' => 'Religion Name'],
        ]]), 1, 5);

        $this->assertSame(['NIK', 'Religion', 'Religion Name'], array_column($built['columns'], 'label'));
        $this->assertSame([null, 'code', 'name'], array_column($built['columns'], 'part'));
    }

    public function test_many_fields_are_packed_in_the_order_of_the_section_and_every_field_uses_the_same_order(): void
    {
        $built = $this->service()->buildSql($this->prepared(['fields' => [
            ['id' => 'personal.education.institution', 'mode' => 'plus'],
            ['id' => 'personal.education.level'],
            ['id' => 'personal.education.count'],
        ]]), 1, 5);

        $order = 'ORDER BY r.is_last_education DESC, r.tahun_akhir DESC, r.id DESC SEPARATOR \'; \')';
        $this->assertSame(2, substr_count($built['sql'], $order));
        $this->assertStringContainsString("GROUP_CONCAT(COALESCE(NULLIF(CAST(CONCAT_WS(' - ', (r.kode_institusi), mi1.nama) AS CHAR), ''), '-')", $built['sql']);
        $this->assertStringContainsString('LEFT JOIN `m_2026`.mst_institusi_pendidikan mi1 ON mi1.kode = (r.kode_institusi)', $built['sql']);
        $this->assertStringContainsString('COALESCE(s1.x3, 0) AS c2', $built['sql']);
        $this->assertSame(1, substr_count($built['sql'], 'LEFT JOIN (SELECT r.nik AS nik'), 'one derived table for the section');
        $this->assertStringContainsString('GROUP BY r.nik) s1 ON s1.nik = b.nik', $built['sql']);
    }

    public function test_criteria_on_a_many_field_use_exists_and_negative_operators_use_not_exists(): void
    {
        $in = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'personal.personal_data.first_name']], 'criteria' => [
            ['field' => 'personal.job_history.job_level', 'operator' => 'in', 'value' => ['G3', 'G4']]]]), 1, 5);
        $notIn = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'personal.personal_data.first_name']], 'criteria' => [
            ['field' => 'personal.job_history.job_level', 'operator' => 'not_in', 'value' => ['G3']]]]), 1, 5);
        $none = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'personal.personal_data.first_name']], 'criteria' => [
            ['field' => 'personal.education.faculty', 'operator' => 'is_null']]]), 1, 5);

        $this->assertStringContainsString('WHERE EXISTS (SELECT 1 FROM (SELECT c.nik, c.tanggal_awal,', $in['sql']);
        $this->assertStringContainsString('(r.kode_tingkat_jabatan) IN (?, ?)', $in['sql']);
        $this->assertSame(['G3', 'G4'], array_slice($in['binds'], -2));
        $this->assertStringContainsString('WHERE NOT EXISTS (SELECT 1 FROM (SELECT c.nik, c.tanggal_awal,', $notIn['sql']);
        $this->assertStringContainsString('(r.kode_tingkat_jabatan) IN (?)', $notIn['sql'], 'not_in is NOT EXISTS of the positive in');
        $this->assertStringContainsString("WHERE NOT EXISTS (SELECT 1 FROM `t_2026`.trn_pendidikan r WHERE (r.nik) = b.nik AND ((r.nama_fakultas) IS NOT NULL AND CAST((r.nama_fakultas) AS CHAR) <> ''))", $none['sql']);
    }

    public function test_like_escapes_wildcards_and_compares_the_name_of_a_master_field(): void
    {
        $built = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'personal.personal_data.first_name']], 'criteria' => [
            ['field' => 'personal.personal_data.religion', 'operator' => 'like', 'value' => '50%_x'],
            ['field' => 'personal.contact_information.office_email', 'operator' => 'not_like', 'value' => '@gmail']]]), 1, 5);

        $this->assertStringContainsString("mb1.nama LIKE ? ESCAPE '!'", $built['sql']);
        $this->assertStringContainsString("NOT LIKE ? ESCAPE '!' OR", $built['sql']);
        $this->assertSame(['%50!%!_x%', '%@gmail%'], $built['binds']);
    }

    public function test_nik_can_be_filtered_with_in_and_like(): void
    {
        $built = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'personal.personal_data.first_name']], 'criteria' => [
            ['field' => 'personal.personal_data.nik', 'operator' => 'in', 'value' => ['9900000002', '9900000004']],
            ['field' => 'personal.personal_data.nik', 'operator' => 'like', 'value' => '2021']]]), 1, 5);

        $this->assertStringContainsString('(b.nik) IN (?, ?)', $built['sql']);
        $this->assertStringContainsString("(b.nik) LIKE ? ESCAPE '!'", $built['sql']);
        $this->assertSame(['9900000002', '9900000004', '%2021%'], $built['binds']);
    }

    public function test_leave_transactions_are_bound_to_the_calendar_year_of_as_at(): void
    {
        $built = $this->service()->buildSql($this->prepared(['as_at' => '2025-08-15', 'fields' => [['id' => 'workforce.leave_transactions.leave_date']]]), 1, 5);

        $this->assertStringContainsString('r.date >= ? AND r.date <= ?', $built['sql']);
        $this->assertSame(['2025-01-01', '2025-12-31'], $built['binds']);
    }

    public function test_mode_defaults_to_current_and_refuses_anything_but_current_or_history(): void
    {
        $first = ['id' => 'personal.personal_data.first_name'];

        $this->assertSame('current', $this->prepared(['fields' => [$first]])['mode']);
        $this->assertSame('history', $this->prepared(['mode' => 'history', 'fields' => [$first]])['mode']);
        $this->assertSame('config.mode must be current or history!', $this->reason(['mode' => 'all', 'fields' => [$first]]));
    }

    public function test_job_history_has_one_item_per_change_date_of_job_level_position_company_and_employee_type(): void
    {
        $built = $this->service()->buildSql($this->prepared(['mode' => 'history', 'fields' => [['id' => 'personal.job_history.start_date'], ['id' => 'personal.job_history.end_date']]]), 1, 5);

        foreach (['trn_riwayat_tingkat_jabatan', 'trn_riwayat_posisi', 'trn_riwayat_detail_perusahaan', 'trn_riwayat_tipe_karyawan'] as $table) {
            $this->assertStringContainsString("SELECT nik, tanggal_awal FROM `t_2026`.$table WHERE tanggal_awal IS NOT NULL AND tanggal_awal <> '0000-00-00'", $built['sql']);
        }
        $this->assertStringContainsString("COALESCE((SELECT DATE_SUB(MIN(n.tanggal_awal), INTERVAL 1 DAY)", $built['sql'], 'an item ends the day before the next change');
        $this->assertStringContainsString("'2999-12-31') AS tanggal_akhir", $built['sql'], 'the last item stays open');
    }

    public function test_current_mode_keeps_only_the_row_valid_at_as_at_for_poh_job_history_and_pcn(): void
    {
        $fields = [['id' => 'personal.point_of_hire.effective_date'], ['id' => 'personal.job_history.start_date'], ['id' => 'workforce.pcn_history.effective_date']];
        $current = $this->service()->buildSql($this->prepared(['as_at' => '2026-06-30', 'mode' => 'current', 'fields' => $fields]), 1, 5);
        $history = $this->service()->buildSql($this->prepared(['as_at' => '2026-06-30', 'mode' => 'history', 'fields' => $fields]), 1, 5);

        $this->assertSame(2, substr_count($current['sql'], 'ORDER BY x.'), 'one latest-row subquery for POH and PCN; Job History uses MAX over its change dates');
        $this->assertStringContainsString('SELECT x.id FROM `t_2026`.trn_poh x WHERE x.nik = r.nik AND x.tanggal_efektif <= ?', $current['sql']);
        $this->assertStringContainsString('r.tanggal_awal = (SELECT MAX(x.tanggal_awal) FROM (SELECT nik, tanggal_awal FROM (', $current['sql']);
        $this->assertStringContainsString(') u) x WHERE x.nik = r.nik AND x.tanggal_awal <= ?)', $current['sql']);
        $this->assertStringContainsString('x.approved_at IS NOT NULL AND x.canceled_at IS NULL', $current['sql']);
        $this->assertSame(0, substr_count($history['sql'], 'ORDER BY x.'), 'history mode lists every row up to As At');
        $this->assertSame(3, count($history['binds']), 'history: one :asat per section');
        $this->assertSame(6, count($current['binds']), 'current: the section filter plus the latest-row filter');
    }

    public function test_pcn_from_and_to_are_packed_in_one_section_in_the_same_order_as_the_other_pcn_fields(): void
    {
        $built = $this->service()->buildSql($this->prepared(['mode' => 'history', 'fields' => [
            ['id' => 'workforce.pcn_history.effective_date'],
            ['id' => 'workforce.pcn_history.from_department', 'mode' => 'plus'],
            ['id' => 'workforce.pcn_history.to_department', 'mode' => 'amp'],
            ['id' => 'workforce.pcn_history.from_job_level'],
            ['id' => 'workforce.pcn_history.department_change'],
        ]]), 1, 5);

        $this->assertSame(1, substr_count($built['sql'], 'LEFT JOIN (SELECT r.nik AS nik'), 'one derived table for every PCN field');
        $this->assertStringContainsString('LEFT JOIN `t_2026`.trn_pcn pv ON pv.id = (SELECT q.id FROM `t_2026`.trn_pcn q WHERE q.nik = r.nik AND q.approved_at IS NOT NULL AND q.canceled_at IS NULL', $built['sql']);
        //# From: the previous PCN first, Job History only when there is none; position and department use the physical-location date
        $this->assertStringContainsString('COALESCE(pdp.kode_department, hpd.kode_department)', $built['sql']);
        $this->assertStringContainsString('hp ON pv.id IS NULL AND hp.id = (SELECT y.id FROM `t_2026`.trn_riwayat_posisi y WHERE y.nik = r.nik AND y.tanggal_awal < COALESCE(r.tanggal_lokasi_fisik, r.tanggal_efektif)', $built['sql']);
        $this->assertStringContainsString('hl ON pv.id IS NULL AND hl.id = (SELECT y.id FROM `t_2026`.trn_riwayat_tingkat_jabatan y WHERE y.nik = r.nik AND y.tanggal_awal < r.tanggal_efektif', $built['sql']);
        //# Every PCN column uses the same item order, and a null item is shown as -
        $order = 'ORDER BY r.tanggal_efektif DESC, r.id DESC SEPARATOR \'; \')';
        $this->assertSame(6, substr_count($built['sql'], $order), 'effective date, from, to code, to name, from level, change');
        $this->assertStringContainsString("COALESCE(NULLIF(CAST((CASE WHEN COALESCE(pdp.kode_department, hpd.kode_department) IS NOT NULL", $built['sql']);
        $this->assertSame(['NIK', 'Effective Date', 'Department From', 'Department To Code', 'Department To Name', 'Job Level From', 'Department Change'], array_column($built['columns'], 'label'));
        $this->assertSame(0, preg_match('/:asat|\{\{v|\{b\}|\{hr_/', $built['sql']), 'a marker or placeholder is left in the SQL');
    }

    public function test_pcn_from_and_to_fields_are_master_fields_the_change_fields_are_not_and_none_can_be_sorted(): void
    {
        $catalog = $this->service()->catalog();
        foreach (['company', 'department', 'position', 'job_level', 'employee_type'] as $name) {
            foreach (['from_', 'to_'] as $side) {
                $def = $catalog->find('workforce.pcn_history.'.$side.$name);
                $this->assertNotNull($def, $side.$name);
                $this->assertSame('many', $def['kind']);
                $this->assertNotNull($def['master']);
            }
        }
        $this->assertNull($catalog->find('workforce.pcn_history.department_change')['master']);
        $this->assertSame('sort[0]: workforce.pcn_history.to_department has many values per employee and cannot be sorted!', $this->reason(['fields' => [['id' => 'personal.personal_data.first_name']], 'sort' => [
            ['field' => 'workforce.pcn_history.to_department', 'dir' => 'asc']]]));
    }

    public function test_a_criterion_on_a_pcn_from_field_looks_at_the_pcn_joins(): void
    {
        $built = $this->service()->buildSql($this->prepared(['mode' => 'history', 'fields' => [['id' => 'personal.personal_data.first_name']], 'criteria' => [
            ['field' => 'workforce.pcn_history.from_department', 'operator' => 'eq', 'value' => 'HRD']]]), 1, 5);

        $this->assertStringContainsString('EXISTS (SELECT 1 FROM `t_2026`.trn_pcn r LEFT JOIN', $built['sql']);
        $this->assertStringContainsString('(COALESCE(pdp.kode_department, hpd.kode_department)) = ?', $built['sql']);
        $this->assertContains('HRD', $built['binds']);
    }

    public function test_current_mode_also_cuts_the_rows_a_criterion_on_a_history_field_looks_at(): void
    {
        $config = ['fields' => [['id' => 'personal.personal_data.first_name']], 'criteria' => [
            ['field' => 'personal.job_history.job_level', 'operator' => 'eq', 'value' => 'G3']]];

        $this->assertStringContainsString('x.tanggal_awal <= ?', $this->service()->buildSql($this->prepared($config), 1, 5)['sql']);
        $this->assertStringNotContainsString('ORDER BY x.', $this->service()->buildSql($this->prepared($config + ['mode' => 'history']), 1, 5)['sql']);
    }

    public function test_salary_components_become_number_columns_and_a_bad_code_is_not_offered(): void
    {
        $service = $this->service([['kode' => 'GAPOK', 'nama' => 'Basic Salary'], ['kode' => "X'; DROP", 'nama' => 'Bad']]);

        $this->assertNotNull($service->catalog()->find('compensation.salary.component.GAPOK'));
        $this->assertNull($service->catalog()->find("compensation.salary.component.X'; DROP"));
        $prepared = $service->prepare(['fields' => [['id' => 'compensation.salary.component.GAPOK'], ['id' => 'compensation.salary.total_income']]], $reason);
        $built = $service->buildSql($prepared, 1, 5);

        $this->assertSame('number', $built['columns'][1]['type']);
        $this->assertSame('Basic Salary', $built['columns'][1]['label']);
        $this->assertStringContainsString("SUM(CASE WHEN r.kode_komponen_gaji = 'GAPOK' THEN r.upah END)", $built['sql']);
        $this->assertSame(1, substr_count($built['sql'], 'LEFT JOIN (SELECT t.nik AS nik'), 'both salary fields share one derived table');
    }

    public function test_history_mode_packs_every_salary_set_oldest_first_and_current_mode_keeps_the_single_set(): void
    {
        $service = $this->service([['kode' => 'GAPOK', 'nama' => 'Basic Salary']]);
        $ids = [['id' => 'compensation.salary.effective_date'], ['id' => 'compensation.salary.component.GAPOK'], ['id' => 'compensation.salary.total_income']];
        $current = $service->buildSql($service->prepare(['as_at' => '2026-06-30', 'fields' => $ids], $reason), 1, 5);
        $history = $service->buildSql($service->prepare(['as_at' => '2026-06-30', 'mode' => 'history', 'fields' => $ids], $reason), 1, 5);

        $this->assertStringContainsString("SUM(CASE WHEN r.kode_komponen_gaji = 'GAPOK' THEN r.upah END)", $current['sql']);
        $this->assertStringNotContainsString('GROUP_CONCAT', $current['sql']);
        $this->assertSame('number', $current['columns'][2]['type']);

        $this->assertStringContainsString("c.kode_komponen_gaji = 'GAPOK'", $history['sql']);
        $this->assertStringContainsString("SEPARATOR '; ')", $history['sql']);
        $this->assertSame(3, substr_count($history['sql'], 'ORDER BY r.tanggal_efektif, r.nik'), 'one packed cell per picked field');
        $this->assertSame(1, substr_count($history['sql'], 'LEFT JOIN (SELECT r.nik AS nik'), 'all salary fields share one derived table');
        $this->assertStringContainsString('WHERE r.tanggal_efektif <= ?', $history['sql']);
        $this->assertSame(0, preg_match('/:asat|\{\{v|\{b\}|\{payroll\}/', $history['sql']), 'a marker or placeholder is left in the SQL');
        $this->assertSame(['text', 'text', 'text'], array_column(array_slice($history['columns'], 1), 'type'));
        $this->assertSame(['2026-06-30'], array_unique($history['binds']));
    }

    public function test_salary_history_cannot_be_sorted_but_can_be_filtered_with_exists(): void
    {
        $service = $this->service([['kode' => 'GAPOK', 'nama' => 'Basic Salary']]);
        $first = ['id' => 'personal.personal_data.first_name'];
        $sort = ['mode' => 'history', 'fields' => [$first], 'sort' => [['field' => 'compensation.salary.component.GAPOK', 'dir' => 'asc']]];

        $this->assertNotNull($service->prepare(['fields' => [$first], 'sort' => $sort['sort']], $reason), 'current mode still sorts on salary');
        $this->assertNull($service->prepare($sort, $reason));
        $this->assertSame('sort[0]: compensation.salary.component.GAPOK has many values per employee and cannot be sorted!', $reason);

        $built = $service->buildSql($service->prepare(['mode' => 'history', 'fields' => [$first], 'criteria' => [
            ['field' => 'compensation.salary.component.GAPOK', 'operator' => 'eq', 'value' => 5000000]]], $reason), 1, 5);
        $this->assertStringContainsString('WHERE EXISTS (SELECT 1 FROM (SELECT t.nik AS nik, c.tanggal_efektif AS tanggal_efektif', $built['sql']);
    }

    public function test_a_summary_with_no_rows_shows_zero(): void
    {
        $built = $this->service()->buildSql($this->prepared(['fields' => [['id' => 'workforce.leave_summary.current_balance']]]), 1, 5);

        $this->assertStringContainsString('COALESCE(s1.x1, 0) AS c0', $built['sql']);
    }
}
