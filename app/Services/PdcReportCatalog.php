<?php

namespace App\Services;

/**
 * Catalog of the fields the PDC report builder offers (docs/superpowers/specs/2026-11-14-pdc-report-builder-design.md).
 * One place that says where every PDC field lives. The query builder (PdcReportService) knows nothing about single
 * fields, it reads this.
 *
 * A field id is "<category>.<subcategory>.<field>", for example "personal.personal_data.first_name".
 *
 * Field definition:
 *   id, category, subcategory, label
 *   type     text | number | date
 *   kind     single = one value per employee, many = every row of the section packed into one cell, count = number of rows
 *   section  null = column of mst_biodata (alias {b}); otherwise the id of an entry of sections()
 *   expr     SQL of the value. {b} is mst_biodata, r is the row of the section. A master field's expr is its kode
 *   master   null, or ['table' => logical table, 'name' => name column] when the value is a kode that has a name
 *            (the user picks "kode + name" in one column or "kode & name" in two columns)
 *   null_as  value shown when the employee has no row in a single section (summaries show 0)
 *
 * Section definition (SQL placeholders: {hr_master} {hr_transaksi} {payroll} {ess_master} {ess_transaction} are replaced
 * by the quoted schema names; :asat, :year_start, :year_end by the As At date, bound in text order):
 *   kind   single = one row per employee (the row valid at As At), many = a list of rows per employee
 *   from   FROM clause, the section row is aliased r
 *   where  condition on the rows (null = none)
 *   order  ORDER BY of a many section, shared by all its fields so item N of two fields is the same row
 *   nik    SQL of the employee nik (default r.nik)
 *   agg    true when the field expressions are already aggregates over the rows of one employee
 *   macros SQL pieces a field expression names as {name}
 */
class PdcReportCatalog
{
    /** Operators of the Search Criteria, and the column types each one may be used on. */
    private const OPERATORS = [
        'eq' => ['text', 'number', 'date'],
        'ne' => ['text', 'number', 'date'],
        'like' => ['text'],
        'not_like' => ['text'],
        'in' => ['text', 'number', 'date'],
        'not_in' => ['text', 'number', 'date'],
        'is_null' => ['text', 'number', 'date'],
        'is_not_null' => ['text', 'number', 'date'],
    ];

    /** @var array<string, array<string, mixed>>|null */
    private ?array $fieldCache = null;

    /** @param array<int, array<string, mixed>> $salaryComponents rows of mst_komponen_gaji: kode, nama */
    public function __construct(private array $salaryComponents = [])
    {
    }

    /** @return array<string, string> category => label */
    public function categories(): array
    {
        return [
            'personal' => 'Personal Data',
            'workforce' => 'Workforce',
            'compensation' => 'Compensation',
        ];
    }

    /** @return array<string, array<string, string>> category => [subcategory => label] */
    public function subcategories(): array
    {
        return [
            'personal' => [
                'personal_data' => 'Personal Data',
                'contact_information' => 'Contact Information',
                'point_of_hire' => 'Point of Hire (POH)',
                'family' => 'Family Information',
                'identity' => 'Identity Information',
                'emergency_contact' => 'Emergency Contact',
                'job_history' => 'Job History',
                'job_experience' => 'Job Experience',
                'education' => 'Education Information',
                'violation' => 'Violation',
            ],
            'workforce' => [
                'leave_summary' => 'Leave Summary',
                'annual_leave' => 'Annual Leave',
                'leave_transactions' => 'Leave Transactions',
                'medical_summary' => 'Medical Summary',
                'medical_plafon' => 'Medical Plafon',
                'medical_claims' => 'Medical Claims',
                'pcn_history' => 'PCN History',
            ],
            'compensation' => [
                'salary' => 'Salary',
                'pph_21_status' => 'PPh 21 Status',
                'bpjs_tk' => 'BPJS Ketenagakerjaan',
                'bpjs_kes' => 'BPJS Kesehatan',
                'bank_account' => 'Bank Account',
                'loan_application' => 'Loan Application',
                'salary_schedule' => 'Salary Schedule',
            ],
        ];
    }

    /** @return array<int, string> operators that can be used on a column of this type */
    public function operatorsFor(string $type): array
    {
        $operators = [];
        foreach (self::OPERATORS as $operator => $types) {
            if (in_array($type, $types, true)) {
                $operators[] = $operator;
            }
        }

        return $operators;
    }

    /** @return array<int, string> */
    public function operators(): array
    {
        return array_keys(self::OPERATORS);
    }

    /** @return array<string, array<string, mixed>> every field, keyed by id */
    public function fields(): array
    {
        if ($this->fieldCache === null) {
            $this->fieldCache = [];
            foreach ($this->definitions() as $field) {
                $this->fieldCache[$field['id']] = $field;
            }
        }

        return $this->fieldCache;
    }

    /**
     * A field by id. In history mode a field with a 'history' overlay (the salary fields) is replaced by its history twin:
     * same id and label, but a many field of another section.
     *
     * @return ?array<string, mixed>
     */
    public function find(string $id, string $mode = 'current'): ?array
    {
        $field = $this->fields()[$id] ?? null;
        if ($field !== null && $mode === 'history' && isset($field['history'])) {
            $field = array_merge($field, $field['history']);
        }

        return $field;
    }

    /** @return ?array<string, mixed> */
    public function section(string $id): ?array
    {
        return $this->sections()[$id] ?? null;
    }

    /**
     * The catalog as the frontend shows it: category -> subcategory -> fields.
     * No SQL is sent out, only what the user needs to pick and filter.
     *
     * @return array<int, array<string, mixed>>
     */
    public function tree(): array
    {
        $fields = $this->fields();
        $tree = [];
        foreach ($this->categories() as $category => $categoryLabel) {
            $subcategories = [];
            foreach ($this->subcategories()[$category] as $subcategory => $subcategoryLabel) {
                $items = [];
                foreach ($fields as $field) {
                    if ($field['category'] !== $category || $field['subcategory'] !== $subcategory) {
                        continue;
                    }
                    $items[] = [
                        'id' => $field['id'],
                        'label' => $field['label'],
                        'type' => $field['type'],
                        'kind' => $field['kind'],
                        'master' => $field['master'] !== null,
                        'operators' => $this->operatorsFor($field['type']),
                    ];
                }
                $subcategories[] = ['id' => $subcategory, 'label' => $subcategoryLabel, 'fields' => $items];
            }
            $tree[] = ['id' => $category, 'label' => $categoryLabel, 'subcategories' => $subcategories];
        }

        return $tree;
    }

    /** @return array<string, array<string, mixed>> */
    public function sections(): array
    {
        $x = '{ess_transaction}';
        $p = '{payroll}';
        $t = '{hr_transaksi}';
        $m = '{hr_master}';
        $em = '{ess_master}';

        //# The row of a history table that is valid at As At: the latest one that started on or before it
        $latest = fn (string $schema, string $table, string $date, string $extra = ''): string => "r.id = (SELECT x.id FROM $schema.$table x WHERE x.nik = r.nik AND x.$date <= :asat $extra ORDER BY x.$date DESC, x.id DESC LIMIT 1)";
        //# BPJS membership: the latest one that started on or before As At and has not ended
        $membership = fn (string $table): string => "r.id = (SELECT x.id FROM $p.$table x WHERE x.nik = r.nik AND x.tanggal_membership <= :asat AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir > :asat) ORDER BY x.tanggal_membership DESC, x.id DESC LIMIT 1)";

        //# One row per annual-leave plafon with the leave days taken from it. A day booked before the plafon was created is a previous deduction
        $dayCount = "SELECT COUNT(*) FROM $x.trn_cuti_detail d JOIN $x.trn_cuti c ON c.id = d.id_header WHERE d.id_plafon = p.id AND c.canceled_at IS NULL AND c.rejected_at IS NULL";
        $plafonRows = "(SELECT p.id, p.nik, p.date AS eff_date, p.exp_date, p.amount, ($dayCount) AS n_all, ($dayCount AND COALESCE(d.created_at, d.updated_at) < COALESCE(p.created_at, p.date)) AS prev_ded FROM $x.trn_plafon_cuti p) r";

        //# One row per loan with the instalments paid so far
        $paid = "d.id_trn_pinjaman = p.id AND d.tanggal_bayar IS NOT NULL AND d.tanggal_bayar <> '0000-00-00'";
        $loanRows = "(SELECT p.*, (SELECT COUNT(*) FROM $p.trn_pinjaman_detail d WHERE d.id_trn_pinjaman = p.id) AS n_total, (SELECT COUNT(*) FROM $p.trn_pinjaman_detail d WHERE $paid) AS n_paid, (SELECT COALESCE(SUM(d.harga), 0) FROM $p.trn_pinjaman_detail d WHERE $paid) AS paid_amount FROM $p.trn_pinjaman p) r";

        //# Job History: one item per distinct start date in the job level, position, company and employee type histories.
        //# An item ends the day before the next one starts (the last one stays open), and its job level is the one valid on its start date
        $points = '(SELECT nik, tanggal_awal FROM (';
        foreach (['trn_riwayat_tingkat_jabatan', 'trn_riwayat_posisi', 'trn_riwayat_detail_perusahaan', 'trn_riwayat_tipe_karyawan'] as $i => $table) {
            $points .= ($i > 0 ? ' UNION ' : '')."SELECT nik, tanggal_awal FROM $t.$table WHERE tanggal_awal IS NOT NULL AND tanggal_awal <> '0000-00-00'";
        }
        $points .= ') u)';
        $jobRows = "(SELECT c.nik, c.tanggal_awal,"
            ." COALESCE((SELECT DATE_SUB(MIN(n.tanggal_awal), INTERVAL 1 DAY) FROM $points n WHERE n.nik = c.nik AND n.tanggal_awal > c.tanggal_awal), '2999-12-31') AS tanggal_akhir,"
            ." (SELECT j.kode_tingkat_jabatan FROM $t.trn_riwayat_tingkat_jabatan j WHERE j.nik = c.nik AND j.tanggal_awal <= c.tanggal_awal ORDER BY j.tanggal_awal DESC, j.id DESC LIMIT 1) AS kode_tingkat_jabatan"
            ." FROM $points c) r";
        //# Position, company and employee type of a Job History item are the ones valid on its start date, as user_employee_data does
        $jobFrom = "$jobRows"
            ." LEFT JOIN $t.trn_riwayat_posisi rp ON rp.id = (SELECT y.id FROM $t.trn_riwayat_posisi y WHERE y.nik = r.nik AND y.tanggal_awal <= r.tanggal_awal ORDER BY y.tanggal_awal DESC, y.id DESC LIMIT 1)"
            ." LEFT JOIN $t.trn_posisi tp ON tp.id = rp.id_posisi"
            ." LEFT JOIN $t.trn_department td ON td.id = tp.id_trn_department"
            ." LEFT JOIN $t.trn_riwayat_detail_perusahaan rd ON rd.id = (SELECT y.id FROM $t.trn_riwayat_detail_perusahaan y WHERE y.nik = r.nik AND y.tanggal_awal <= r.tanggal_awal ORDER BY y.tanggal_awal DESC, y.id DESC LIMIT 1)"
            ." LEFT JOIN $t.trn_detail_perusahaan dp ON dp.id = rd.id_detail_perusahaan"
            ." LEFT JOIN $t.trn_riwayat_tipe_karyawan rt ON rt.id = (SELECT y.id FROM $t.trn_riwayat_tipe_karyawan y WHERE y.nik = r.nik AND y.tanggal_awal <= r.tanggal_awal ORDER BY y.tanggal_awal DESC, y.id DESC LIMIT 1)";

        //# PCN From / To. To = the PCN row itself (cd, cp, cdp). From = the previous posted PCN of the same NIK (pv, pd, pp, pdp),
        //# and only for the first PCN the Job History row of the day before (hc.., hp.., hl, ht). Position and department follow
        //# the physical-location date, as approve_pcn writes the position history on that date
        $before = fn (string $table, string $date): string => "(SELECT y.id FROM $t.$table y WHERE y.nik = r.nik AND y.tanggal_awal < $date ORDER BY y.tanggal_awal DESC, y.id DESC LIMIT 1)";
        $pcnFrom = "$t.trn_pcn r"
            ." LEFT JOIN $t.trn_detail_perusahaan cd ON cd.id = r.id_detail_perusahaan"
            ." LEFT JOIN $t.trn_posisi cp ON cp.id = r.id_posisi"
            ." LEFT JOIN $t.trn_department cdp ON cdp.id = cp.id_trn_department"
            ." LEFT JOIN $t.trn_pcn pv ON pv.id = (SELECT q.id FROM $t.trn_pcn q WHERE q.nik = r.nik AND q.approved_at IS NOT NULL AND q.canceled_at IS NULL"
                .' AND (q.tanggal_efektif < r.tanggal_efektif OR (q.tanggal_efektif = r.tanggal_efektif AND q.id < r.id)) ORDER BY q.tanggal_efektif DESC, q.id DESC LIMIT 1)'
            ." LEFT JOIN $t.trn_detail_perusahaan pd ON pd.id = pv.id_detail_perusahaan"
            ." LEFT JOIN $t.trn_posisi pp ON pp.id = pv.id_posisi"
            ." LEFT JOIN $t.trn_department pdp ON pdp.id = pp.id_trn_department"
            ." LEFT JOIN $t.trn_riwayat_detail_perusahaan hc ON pv.id IS NULL AND hc.id = ".$before('trn_riwayat_detail_perusahaan', 'r.tanggal_efektif')
            ." LEFT JOIN $t.trn_detail_perusahaan hcd ON hcd.id = hc.id_detail_perusahaan"
            ." LEFT JOIN $t.trn_riwayat_posisi hp ON pv.id IS NULL AND hp.id = ".$before('trn_riwayat_posisi', 'COALESCE(r.tanggal_lokasi_fisik, r.tanggal_efektif)')
            ." LEFT JOIN $t.trn_posisi hpp ON hpp.id = hp.id_posisi"
            ." LEFT JOIN $t.trn_department hpd ON hpd.id = hpp.id_trn_department"
            ." LEFT JOIN $t.trn_riwayat_tingkat_jabatan hl ON pv.id IS NULL AND hl.id = ".$before('trn_riwayat_tingkat_jabatan', 'r.tanggal_efektif')
            ." LEFT JOIN $t.trn_riwayat_tipe_karyawan ht ON pv.id IS NULL AND ht.id = ".$before('trn_riwayat_tipe_karyawan', 'r.tanggal_efektif');

        //# Children are numbered Anak ke-1, ke-2, ... oldest first (same birth date: lower id first, empty birth date last), as in user_profile_by_nik
        $childKey = fn (string $a): string => "CONCAT(IF($a.tanggal_lahir IS NULL OR $a.tanggal_lahir = '0000-00-00', '9999-12-31', $a.tanggal_lahir), '|', LPAD($a.id, 20, '0'))";

        return [
            //# ---- single sections: one row per employee, the row valid at As At
            'ptkp' => ['kind' => 'single', 'from' => "$p.trn_ptkp r", 'where' => $latest($p, 'trn_ptkp', 'tanggal_awal')],
            'bpjs_kes_member' => ['kind' => 'single', 'from' => "$p.trn_bpjs_kes r", 'where' => $membership('trn_bpjs_kes')],
            'bpjs_tk_member' => ['kind' => 'single', 'from' => "$p.trn_bpjs_tk r", 'where' => $membership('trn_bpjs_tk')],
            'bpjs_kes_npp' => [
                'kind' => 'single',
                'from' => "$p.trn_npp_kes r LEFT JOIN $p.mst_npp_bpjs_kes n ON n.kode = r.kode_npp LEFT JOIN $m.mst_perusahaan pc ON pc.kode = n.kode_perusahaan"
                    ." LEFT JOIN $p.mst_bpjs_kes_detail_date dd ON dd.id = (SELECT y.id FROM $p.mst_bpjs_kes_detail_date y WHERE y.kode_bpjs = r.kode_bpjs AND y.tanggal_efektif <= :asat ORDER BY y.tanggal_efektif DESC, y.id DESC LIMIT 1)",
                'where' => $latest($p, 'trn_npp_kes', 'tanggal_awal', 'AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir >= :asat)'),
            ],
            'bpjs_tk_npp' => [
                'kind' => 'single',
                'from' => "$p.trn_npp_tk r LEFT JOIN $p.mst_npp_bpjs_tk n ON n.kode = r.kode_npp LEFT JOIN $m.mst_perusahaan pc ON pc.kode = n.kode_perusahaan"
                    ." LEFT JOIN $p.mst_bpjs_tk_detail_date dd ON dd.id = (SELECT y.id FROM $p.mst_bpjs_tk_detail_date y WHERE y.kode_bpjs_tk = r.kode_bpjs AND y.tanggal_efektif <= :asat ORDER BY y.tanggal_efektif DESC, y.id DESC LIMIT 1)",
                'where' => $latest($p, 'trn_npp_tk', 'tanggal_awal', 'AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir >= :asat)'),
            ],
            'pph_status' => [
                'kind' => 'single',
                'from' => "$p.trn_pph_status r LEFT JOIN $p.mst_template_pph tp ON tp.id = r.id_pph_template LEFT JOIN $m.mst_biodata pb ON pb.nik = r.nik",
                'where' => $latest($p, 'trn_pph_status', 'tanggal_awal', 'AND (x.tanggal_akhir IS NULL OR x.tanggal_akhir >= :asat)'),
            ],
            'kpp' => [
                'kind' => 'single',
                'from' => "$p.trn_kpp r LEFT JOIN $p.mst_npwp_perusahaan n ON n.id = (SELECT MIN(y.id) FROM $p.mst_npwp_perusahaan y WHERE y.kode_kpp = r.kode_kpp AND y.aktif = 1)",
                'where' => $latest($p, 'trn_kpp', 'tanggal_awal'),
            ],
            'last_spt' => ['kind' => 'single', 'from' => "$p.trn_last_spt r", 'where' => "r.id = (SELECT MAX(x.id) FROM $p.trn_last_spt x WHERE x.nik = r.nik AND x.canceled_at IS NULL)"],
            'company_current' => [
                'kind' => 'single',
                'from' => "$t.trn_riwayat_detail_perusahaan r LEFT JOIN $t.trn_detail_perusahaan d ON d.id = r.id_detail_perusahaan",
                'where' => $latest($t, 'trn_riwayat_detail_perusahaan', 'tanggal_awal'),
            ],
            'salary' => [
                'kind' => 'single',
                'agg' => true,
                'nik' => 't.nik',
                'from' => "$p.trn_komponen_gaji r JOIN $p.trn_template_gaji t ON t.id = r.id_trn_template_gaji LEFT JOIN $p.mst_komponen_gaji k ON k.kode = r.kode_komponen_gaji LEFT JOIN $p.mst_template_gaji tg ON tg.kode = t.kode_template_gaji",
                'where' => "r.tanggal_efektif = (SELECT MAX(c2.tanggal_efektif) FROM $p.trn_komponen_gaji c2 JOIN $p.trn_template_gaji t2 ON t2.id = c2.id_trn_template_gaji WHERE t2.nik = t.nik AND c2.tanggal_efektif <= :asat)",
            ],
            //# History mode only: one row per salary set (employee + effective date), every set up to As At. Same set rule as 'salary'
            'salary_history' => [
                'kind' => 'many',
                'from' => "(SELECT t.nik AS nik, c.tanggal_efektif AS tanggal_efektif FROM $p.trn_komponen_gaji c JOIN $p.trn_template_gaji t ON t.id = c.id_trn_template_gaji GROUP BY t.nik, c.tanggal_efektif) r",
                'where' => 'r.tanggal_efektif <= :asat',
                'order' => 'r.tanggal_efektif, r.nik',
            ],
            'leave_summary' => ['kind' => 'single', 'agg' => true, 'from' => $plafonRows, 'where' => 'r.eff_date <= :asat AND r.exp_date >= :asat'],
            'leave_debt' => [
                'kind' => 'single',
                'agg' => true,
                'from' => "$x.trn_cuti r JOIN $x.trn_cuti_detail d ON d.id_header = r.id",
                'where' => "d.tipe = 'pinjam' AND d.kode_activity = 'ACT004' AND d.id_plafon IS NULL AND r.rejected_at IS NULL AND r.canceled_at IS NULL AND d.date <= :asat",
            ],
            'medical_summary' => ['kind' => 'single', 'agg' => true, 'from' => "$x.trn_saldo_medical r", 'where' => 'r.start_date <= :asat AND r.exp_date >= :asat'],

            //# ---- many sections: a list of rows per employee
            //# 'current' = the extra filter in current mode: only the row valid at As At (history mode lists every row up to As At)
            'poh' => ['kind' => 'many', 'from' => "$t.trn_poh r", 'where' => 'r.tanggal_efektif <= :asat', 'current' => $latest($t, 'trn_poh', 'tanggal_efektif'), 'order' => 'r.tanggal_efektif DESC, r.id DESC'],
            'family' => [
                'kind' => 'many',
                'from' => "$t.trn_keluarga r LEFT JOIN $m.mst_biodata kb ON kb.nik = r.nik_karyawan",
                'where' => null,
                //# Same as user_profile_by_nik: other members by id, then the children oldest first
                'order' => "(r.relasi = 'Anak'), IF(r.relasi = 'Anak', ".$childKey('r').", ''), r.id",
                'macros' => ['child_rank' => "1 + (SELECT COUNT(*) FROM $t.trn_keluarga y WHERE y.nik = r.nik AND y.relasi = 'Anak' AND ".$childKey('y').' < '.$childKey('r').')'],
            ],
            'identity' => ['kind' => 'many', 'from' => "$t.trn_kartu_tanda_pengenal r", 'where' => null, 'order' => 'r.id'],
            'emergency' => ['kind' => 'many', 'from' => "$t.trn_emergency_contact r", 'where' => null, 'order' => 'r.id'],
            'job_history' => ['kind' => 'many', 'from' => $jobFrom, 'where' => 'r.tanggal_awal <= :asat', 'current' => "r.tanggal_awal = (SELECT MAX(x.tanggal_awal) FROM $points x WHERE x.nik = r.nik AND x.tanggal_awal <= :asat)", 'order' => 'r.tanggal_awal'],
            'job_experience' => ['kind' => 'many', 'from' => "$t.trn_pengalaman_kerja r", 'where' => null, 'order' => 'r.id'],
            'education' => ['kind' => 'many', 'from' => "$t.trn_pendidikan r", 'where' => null, 'order' => 'r.is_last_education DESC, r.tahun_akhir DESC, r.id DESC'],
            'violation' => [
                'kind' => 'many',
                'from' => "$t.trn_pelanggaran r JOIN $m.mst_tingkat_peringatan_detail d ON d.id = r.id_tingkat_peringatan_detail LEFT JOIN $m.mst_tingkat_peringatan tpg ON tpg.kode = d.kode_tingkat_peringatan",
                'where' => 'r.canceled_at IS NULL AND r.rejected_at IS NULL',
                'order' => 'r.tanggal_mulai DESC, r.id DESC',
            ],
            'annual_leave' => ['kind' => 'many', 'from' => $plafonRows, 'where' => null, 'order' => 'r.eff_date DESC, r.id DESC'],
            'leave_transactions' => [
                'kind' => 'many',
                'nik' => 'c.nik',
                'from' => "$x.trn_cuti_detail r JOIN $x.trn_cuti c ON c.id = r.id_header LEFT JOIN $x.trn_plafon_cuti pf ON pf.id = r.id_plafon",
                'where' => 'r.date >= :year_start AND r.date <= :year_end',
                'order' => 'r.date DESC, r.id DESC',
            ],
            'medical_plafon' => [
                'kind' => 'many',
                'from' => "$x.trn_saldo_medical r LEFT JOIN $em.mst_template_medical tm ON tm.id = r.id_template_medical LEFT JOIN $t.trn_keluarga k ON k.id = r.id_keluarga",
                'where' => null,
                'order' => 'r.start_date DESC, r.kode_medical, r.id_keluarga, r.id',
            ],
            'medical_claims' => [
                'kind' => 'many',
                'from' => "$x.trn_medical r LEFT JOIN $t.trn_keluarga k ON k.id = r.id_keluarga",
                'where' => 'r.canceled_at IS NULL AND r.rejected_superior_at IS NULL AND r.rejected_hrd_at IS NULL AND r.tgl_dokumen <= :asat',
                'order' => 'r.tgl_dokumen DESC, r.id DESC',
            ],
            'pcn' => [
                'kind' => 'many',
                'from' => $pcnFrom,
                'where' => 'r.approved_at IS NOT NULL AND r.canceled_at IS NULL AND r.tanggal_efektif <= :asat',
                'current' => $latest($t, 'trn_pcn', 'tanggal_efektif', 'AND x.approved_at IS NOT NULL AND x.canceled_at IS NULL'),
                'order' => 'r.tanggal_efektif DESC, r.id DESC',
            ],
            'bank' => [
                'kind' => 'many',
                'from' => "$t.trn_bank_karyawan r LEFT JOIN $t.trn_bank_perusahaan bp ON bp.id = r.id_bank_perusahaan LEFT JOIN $m.mst_perusahaan pc ON pc.kode = bp.kode_perusahaan",
                'where' => null,
                'order' => 'r.id',
            ],
            'loan' => ['kind' => 'many', 'from' => $loanRows, 'where' => '(r.tanggal_efektif IS NULL OR r.tanggal_efektif <= :asat)', 'order' => 'r.kode_tipe_pinjaman, r.id'],
            'schedule' => ['kind' => 'many', 'from' => "$p.trn_jadwal_gaji r", 'where' => 'r.tanggal_awal <= :asat', 'order' => 'r.tanggal_awal DESC, r.id DESC'],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function definitions(): array
    {
        $fields = [];
        $add = function (array $batch) use (&$fields): void {
            foreach ($batch as $field) {
                $fields[] = $field;
            }
        };
        $add($this->personalFields());
        $add($this->workforceFields());
        $add($this->compensationFields());

        return $fields;
    }

    /** @return array<int, array<string, mixed>> */
    private function personalFields(): array
    {
        $nama = 'TRIM({b}.nama)';
        $dob = "NULLIF({b}.tanggal_lahir, '0000-00-00')";
        $f = fn (string $sub, string $key, string $label, string $type, string $expr, ?string $section = null, string $kind = 'single', ?array $master = null, mixed $nullAs = null): array => $this->field('personal', $sub, $key, $label, $type, $expr, $section, $kind, $master, $nullAs);
        $kode = fn (string $table, string $name = 'nama'): array => ['table' => $table, 'name' => $name];

        return [
            //# Personal Data. NIK is a field so it can be filtered (the report always shows NIK as its first column anyway).
            //# First name is the first word of nama, last name is the rest, same split as user_profile_by_nik
            $f('personal_data', 'nik', 'NIK', 'text', '{b}.nik'),
            $f('personal_data', 'first_name', 'First Name', 'text', "SUBSTRING_INDEX($nama, ' ', 1)"),
            $f('personal_data', 'last_name', 'Last Name', 'text', "CASE WHEN LOCATE(' ', $nama) > 0 THEN TRIM(SUBSTRING($nama, LOCATE(' ', $nama) + 1)) END"),
            $f('personal_data', 'gender', 'Gender', 'text', "CASE {b}.jenis_kelamin WHEN 'L' THEN 'Male' WHEN 'P' THEN 'Female' END"),
            $f('personal_data', 'birth_place', 'Birth Place', 'text', '{b}.tempat_lahir', null, 'single', $kode('hr_master.mst_kota')),
            $f('personal_data', 'birth_date', 'Birth Date', 'date', $dob),
            $f('personal_data', 'age', 'Age', 'text', $this->ageText($dob)),
            $f('personal_data', 'marital_status', 'Marital Status', 'text', '{b}.kode_status_pernikahan', null, 'single', $kode('hr_master.mst_status_pernikahan')),
            $f('personal_data', 'citizenship', 'Citizenship', 'text', '{b}.kewarganegaraan', null, 'single', $kode('hr_master.mst_negara')),
            $f('personal_data', 'religion', 'Religion', 'text', '{b}.kode_agama', null, 'single', $kode('hr_master.mst_agama')),
            $f('personal_data', 'npwp', 'NPWP', 'text', '{b}.nomor_npwp'),
            $f('personal_data', 'ptkp', 'PTKP', 'text', 'r.kode_tipe_ptkp', 'ptkp'),
            $f('personal_data', 'bpjs_kes', 'BPJS Kes Number', 'text', 'r.nomor_member', 'bpjs_kes_member'),
            $f('personal_data', 'bpjs_tk', 'BPJS TK Number', 'text', 'r.nomor_member', 'bpjs_tk_member'),

            //# Contact Information. no_telp_01 is the self phone and no_telp_02 the work phone
            $f('contact_information', 'self_phone', 'Self Phone Number', 'text', '{b}.no_telp_01'),
            $f('contact_information', 'work_phone', 'Work Phone Number', 'text', '{b}.no_telp_02'),
            $f('contact_information', 'office_email', 'Office Email', 'text', '{b}.email_kantor'),
            $f('contact_information', 'personal_email', 'Personal Email', 'text', '{b}.email_pribadi'),
            $f('contact_information', 'residential_address', 'Residential Address', 'text', '{b}.alamat_domisili'),
            $f('contact_information', 'ktp_address', 'KTP Address', 'text', '{b}.alamat_ktp'),

            //# Point of Hire
            $f('point_of_hire', 'province', 'Province', 'text', 'r.kode_provinsi', 'poh', 'many', $kode('hr_master.mst_provinsi')),
            $f('point_of_hire', 'effective_date', 'Effective Date', 'date', 'r.tanggal_efektif', 'poh', 'many'),
            $f('point_of_hire', 'inactive_date', 'Inactive Date', 'date', $this->date('r.tanggal_inaktif'), 'poh', 'many'),
            $f('point_of_hire', 'description', 'Description', 'text', 'r.deskripsi', 'poh', 'many'),
            $f('point_of_hire', 'active', 'Active', 'text', $this->yesNo('r.tanggal_inaktif IS NULL'), 'poh', 'many'),
            $f('point_of_hire', 'count', 'POH Count', 'number', 'COUNT(*)', 'poh', 'count'),

            //# Family
            $f('family', 'name', 'Name', 'text', 'r.nama_keluarga', 'family', 'many'),
            $f('family', 'relation', 'Relation', 'text', "CASE WHEN r.relasi = 'Anak' THEN CONCAT('Anak ke-', {child_rank}) ELSE r.relasi END", 'family', 'many'),
            $f('family', 'birth_date', 'Birth Date', 'date', $this->date('r.tanggal_lahir'), 'family', 'many'),
            $f('family', 'age', 'Age', 'text', $this->ageText($this->date('r.tanggal_lahir')), 'family', 'many'),
            $f('family', 'marriage_date', 'Marriage Date', 'date', $this->date('r.tanggal_nikah'), 'family', 'many'),
            $f('family', 'marital_status', 'Marital Status', 'text', 'r.kode_status_pernikahan', 'family', 'many', $kode('hr_master.mst_status_pernikahan')),
            $f('family', 'alive', 'Alive', 'text', "CASE WHEN r.hidup = 1 THEN 'yes' ELSE 'no' END", 'family', 'many'),
            $f('family', 'gender', 'Gender', 'text', "CASE r.jenis_kelamin WHEN 'L' THEN 'Male' WHEN 'P' THEN 'Female' END", 'family', 'many'),
            $f('family', 'employee_nik', 'Employee NIK', 'text', 'r.nik_karyawan', 'family', 'many'),
            $f('family', 'employee_name', 'Employee Name', 'text', 'kb.nama', 'family', 'many'),
            $f('family', 'count', 'Family Count', 'number', 'COUNT(*)', 'family', 'count'),

            //# Identity
            $f('identity', 'card_type', 'Card Type', 'text', 'r.tipe_kartu', 'identity', 'many'),
            $f('identity', 'card_number', 'Card Number', 'text', 'r.nomor_kartu', 'identity', 'many'),
            $f('identity', 'count', 'Identity Count', 'number', 'COUNT(*)', 'identity', 'count'),

            //# Emergency Contact
            $f('emergency_contact', 'name', 'Name', 'text', 'r.nama', 'emergency', 'many'),
            $f('emergency_contact', 'relation', 'Relation', 'text', 'r.relasi', 'emergency', 'many'),
            $f('emergency_contact', 'number', 'Number', 'text', 'r.nomor', 'emergency', 'many'),
            $f('emergency_contact', 'count', 'Emergency Contact Count', 'number', 'COUNT(*)', 'emergency', 'count'),

            //# Job History. One item per change of job level, position, company or employee type, oldest first
            $f('job_history', 'position', 'Position', 'text', 'tp.kode_posisi', 'job_history', 'many', $kode('hr_master.mst_posisi')),
            $f('job_history', 'department', 'Department', 'text', 'td.kode_department', 'job_history', 'many', $kode('hr_master.mst_department')),
            $f('job_history', 'company', 'Company', 'text', 'dp.kode_perusahaan', 'job_history', 'many', $kode('hr_master.mst_perusahaan')),
            $f('job_history', 'payroll_location', 'Payroll Location', 'text', 'dp.kode_lokasi', 'job_history', 'many', $kode('hr_master.mst_lokasi')),
            $f('job_history', 'physical_location', 'Physical Location', 'text', 'td.kode_lokasi', 'job_history', 'many', $kode('hr_master.mst_lokasi')),
            $f('job_history', 'employee_type', 'Employee Type', 'text', 'rt.kode_tipe_karyawan', 'job_history', 'many', $kode('hr_master.mst_tipe_karyawan')),
            $f('job_history', 'job_level', 'Job Level', 'text', 'r.kode_tingkat_jabatan', 'job_history', 'many', $kode('hr_master.mst_tingkat_jabatan')),
            $f('job_history', 'start_date', 'Start Date', 'date', $this->date('r.tanggal_awal'), 'job_history', 'many'),
            $f('job_history', 'end_date', 'End Date', 'date', $this->date('r.tanggal_akhir'), 'job_history', 'many'),
            $f('job_history', 'count', 'Job History Count', 'number', 'COUNT(*)', 'job_history', 'count'),

            //# Job Experience
            $f('job_experience', 'job_title', 'Job Title', 'text', 'r.nama_jabatan', 'job_experience', 'many'),
            $f('job_experience', 'company', 'Company', 'text', 'r.nama_perusahaan', 'job_experience', 'many'),
            $f('job_experience', 'start_date', 'Start Date', 'date', $this->date('r.tanggal_awal'), 'job_experience', 'many'),
            $f('job_experience', 'end_date', 'End Date', 'date', $this->date('r.tanggal_akhir'), 'job_experience', 'many'),
            $f('job_experience', 'count', 'Job Experience Count', 'number', 'COUNT(*)', 'job_experience', 'count'),

            //# Education. Last education first, then newest
            $f('education', 'last_education', 'Last Education', 'text', $this->yesNo('r.is_last_education = 1'), 'education', 'many'),
            $f('education', 'institution', 'Institution', 'text', 'r.kode_institusi', 'education', 'many', $kode('hr_master.mst_institusi_pendidikan')),
            $f('education', 'major', 'Major', 'text', 'r.kode_jurusan_pendidikan', 'education', 'many', $kode('hr_master.mst_jurusan_pendidikan')),
            $f('education', 'level', 'Education Level', 'text', 'r.tingkat_pendidikan', 'education', 'many'),
            $f('education', 'faculty', 'Faculty', 'text', 'r.nama_fakultas', 'education', 'many'),
            $f('education', 'grade', 'Grade', 'text', 'r.nilai', 'education', 'many'),
            $f('education', 'gpa', 'GPA', 'number', 'r.gpa_score', 'education', 'many'),
            $f('education', 'start_year', 'Start Year', 'number', 'r.tahun_mulai', 'education', 'many'),
            $f('education', 'end_year', 'End Year', 'number', 'r.tahun_akhir', 'education', 'many'),
            $f('education', 'count', 'Education Count', 'number', 'COUNT(*)', 'education', 'count'),

            //# Violation. Canceled and rejected are skipped. End date is the last day of the month that is period_month - 1 months after the start month (same as TrnPelanggaranModel::tanggalAkhir)
            $f('violation', 'number', 'Violation Number', 'text', 'r.nomor_pelanggaran', 'violation', 'many'),
            $f('violation', 'warning_date', 'Warning Date', 'date', $this->date('r.tanggal_peringatan'), 'violation', 'many'),
            $f('violation', 'start_date', 'Start Date', 'date', $this->date('r.tanggal_mulai'), 'violation', 'many'),
            $f('violation', 'end_date', 'End Date', 'date', 'LAST_DAY(DATE_ADD(r.tanggal_mulai, INTERVAL tpg.period_month - 1 MONTH))', 'violation', 'many'),
            $f('violation', 'violation', 'Violation', 'text', 'd.kode_pelanggaran', 'violation', 'many', $kode('hr_master.mst_pelanggaran')),
            $f('violation', 'warning_level', 'Warning Level', 'text', 'd.kode_tingkat_peringatan', 'violation', 'many', $kode('hr_master.mst_tingkat_peringatan')),
            $f('violation', 'level', 'Level', 'number', 'tpg.level', 'violation', 'many'),
            $f('violation', 'notes', 'Notes', 'text', 'r.catatan', 'violation', 'many'),
            $f('violation', 'status', 'Status', 'text', "CASE WHEN r.approved_at IS NOT NULL THEN 'Approved' ELSE 'Open' END", 'violation', 'many'),
            $f('violation', 'count', 'Violation Count', 'number', 'COUNT(*)', 'violation', 'count'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function workforceFields(): array
    {
        $f = fn (string $sub, string $key, string $label, string $type, string $expr, ?string $section = null, string $kind = 'single', ?array $master = null, mixed $nullAs = null): array => $this->field('workforce', $sub, $key, $label, $type, $expr, $section, $kind, $master, $nullAs);
        $planStatus = fn (string $start, string $end): string => "CASE WHEN $start > :asat THEN 'Upcoming' WHEN $end < :asat THEN 'Expired' ELSE 'Active' END";
        $kode = fn (string $table, string $name = 'nama'): array => ['table' => $table, 'name' => $name];
        $change = fn (string $from, string $to, string $master): string => "CASE WHEN $from IS NOT NULL AND $to IS NOT NULL AND $from <> $to THEN CONCAT("
            ."(SELECT m.nama FROM {hr_master}.$master m WHERE m.kode = $from), ' > ', (SELECT m.nama FROM {hr_master}.$master m WHERE m.kode = $to)) END";

        return [
            //# Leave summary: the plafon periods active at As At, canceled and rejected leave ignored
            $f('leave_summary', 'current_balance', 'Current Balance', 'number', 'SUM(r.amount - r.n_all)', 'leave_summary', 'single', null, 0),
            $f('leave_summary', 'total_balance', 'Total Balance', 'number', 'SUM(r.amount)', 'leave_summary', 'single', null, 0),
            $f('leave_summary', 'used_balance', 'Used Balance', 'number', 'SUM(r.n_all - r.prev_ded)', 'leave_summary', 'single', null, 0),
            $f('leave_summary', 'prev_deduction', 'Prev Deduction', 'number', 'SUM(r.prev_ded)', 'leave_summary', 'single', null, 0),
            $f('leave_summary', 'debt_leave', 'Debt Leave', 'number', 'COUNT(*)', 'leave_debt', 'single', null, 0),

            //# Annual leave: every plafon period, newest first
            $f('annual_leave', 'period', 'Leave Period', 'number', 'YEAR(r.eff_date)', 'annual_leave', 'many'),
            $f('annual_leave', 'effective_date', 'Effective Date', 'date', 'r.eff_date', 'annual_leave', 'many'),
            $f('annual_leave', 'expired_date', 'Expired Date', 'date', 'r.exp_date', 'annual_leave', 'many'),
            $f('annual_leave', 'entitlement', 'Entitlement', 'number', 'r.amount', 'annual_leave', 'many'),
            $f('annual_leave', 'realized', 'Realized', 'number', '(r.n_all - r.prev_ded)', 'annual_leave', 'many'),
            $f('annual_leave', 'prev_deduction', 'Prev Deduction', 'number', 'r.prev_ded', 'annual_leave', 'many'),
            $f('annual_leave', 'remaining', 'Remaining', 'number', '(r.amount - r.n_all)', 'annual_leave', 'many'),
            $f('annual_leave', 'status', 'Status', 'text', $planStatus('r.eff_date', 'r.exp_date'), 'annual_leave', 'many'),
            $f('annual_leave', 'count', 'Annual Leave Count', 'number', 'COUNT(*)', 'annual_leave', 'count'),

            //# Leave transactions: one item per leave day in the calendar year of As At
            $f('leave_transactions', 'leave_date', 'Leave Date', 'date', 'r.date', 'leave_transactions', 'many'),
            $f('leave_transactions', 'leave_type', 'Leave Type', 'text', 'r.kode_activity', 'leave_transactions', 'many', ['table' => 'ess_master.mst_activity', 'name' => 'nama']),
            $f('leave_transactions', 'tipe', 'Tipe', 'text', 'r.tipe', 'leave_transactions', 'many'),
            $f('leave_transactions', 'status', 'Status', 'text',
                "CASE WHEN c.canceled_at IS NOT NULL OR c.cancel_approved_at IS NOT NULL THEN 'Canceled' WHEN c.rejected_at IS NOT NULL THEN 'Rejected'"
                    ." WHEN c.cancel_requested_at IS NOT NULL AND c.cancel_rejected_at IS NULL THEN 'Cancel Requested'"
                    ." WHEN c.approved_final_at IS NOT NULL THEN IF(r.date <= :asat, 'Realized', 'Approved')"
                    ." WHEN c.approved_at IS NOT NULL THEN 'Waiting Final Approval' ELSE 'Pending' END", 'leave_transactions', 'many'),
            $f('leave_transactions', 'advance', 'Advance', 'text', "CASE WHEN r.tipe = 'pinjam' THEN 'Yes' ELSE 'No' END", 'leave_transactions', 'many'),
            $f('leave_transactions', 'plafon_period', 'Annual Leave Period', 'number', 'YEAR(pf.date)', 'leave_transactions', 'many'),
            $f('leave_transactions', 'reason', 'Reason', 'text', 'c.reason', 'leave_transactions', 'many'),
            $f('leave_transactions', 'apply_date', 'Apply Date', 'date', 'DATE(c.created_at)', 'leave_transactions', 'many'),
            $f('leave_transactions', 'count', 'Leave Transactions Count', 'number', 'COUNT(*)', 'leave_transactions', 'count'),

            //# Medical summary: the plafon rows active at As At
            $f('medical_summary', 'total_plafon', 'Total Plafon', 'number', 'SUM(r.amount)', 'medical_summary', 'single', null, 0),
            $f('medical_summary', 'used', 'Used', 'number', 'SUM(r.used)', 'medical_summary', 'single', null, 0),
            $f('medical_summary', 'remaining', 'Remaining', 'number', 'SUM(GREATEST(0, r.amount - r.used))', 'medical_summary', 'single', null, 0),

            //# Medical plafon
            $f('medical_plafon', 'medical_type', 'Medical Type', 'text', 'r.kode_medical', 'medical_plafon', 'many', ['table' => 'ess_master.mst_medical_type', 'name' => 'medical_type']),
            $f('medical_plafon', 'template', 'Template', 'text', 'tm.kode', 'medical_plafon', 'many', ['table' => 'ess_master.mst_template_medical', 'name' => 'nama']),
            $f('medical_plafon', 'family_member', 'Family Member', 'text', 'k.nama_keluarga', 'medical_plafon', 'many'),
            $f('medical_plafon', 'relation', 'Relation', 'text', 'k.relasi', 'medical_plafon', 'many'),
            $f('medical_plafon', 'amount', 'Amount', 'number', 'r.amount', 'medical_plafon', 'many'),
            $f('medical_plafon', 'used', 'Used', 'number', 'r.used', 'medical_plafon', 'many'),
            $f('medical_plafon', 'remaining', 'Remaining', 'number', 'GREATEST(0, r.amount - r.used)', 'medical_plafon', 'many'),
            $f('medical_plafon', 'start_date', 'Start Date', 'date', 'r.start_date', 'medical_plafon', 'many'),
            $f('medical_plafon', 'exp_date', 'Expiry Date', 'date', 'r.exp_date', 'medical_plafon', 'many'),
            $f('medical_plafon', 'source', 'Source', 'text', 'r.sumber', 'medical_plafon', 'many'),
            //# Same as employee_workforce: Used Up = current period, amount > 0 and nothing left
            $f('medical_plafon', 'status', 'Status', 'text',
                "CASE WHEN r.start_date <= :asat AND r.exp_date >= :asat AND r.amount > 0 AND r.amount - r.used <= 0 THEN 'Used Up' ELSE ".$planStatus('r.start_date', 'r.exp_date').' END', 'medical_plafon', 'many'),
            $f('medical_plafon', 'period_status', 'Period Status', 'text', $planStatus('r.start_date', 'r.exp_date'), 'medical_plafon', 'many'),
            $f('medical_plafon', 'count', 'Medical Plafon Count', 'number', 'COUNT(*)', 'medical_plafon', 'count'),

            //# Medical claims: canceled and rejected skipped
            $f('medical_claims', 'document_date', 'Document Date', 'date', 'r.tgl_dokumen', 'medical_claims', 'many'),
            $f('medical_claims', 'medical_type', 'Medical Type', 'text', 'r.kode_medical_type', 'medical_claims', 'many', ['table' => 'ess_master.mst_medical_type', 'name' => 'medical_type']),
            $f('medical_claims', 'patient', 'Patient', 'text', 'k.nama_keluarga', 'medical_claims', 'many'),
            $f('medical_claims', 'relation', 'Relation', 'text', 'k.relasi', 'medical_claims', 'many'),
            $f('medical_claims', 'diagnosis', 'Diagnosis', 'text', 'r.diagnosa', 'medical_claims', 'many'),
            $f('medical_claims', 'total_claim', 'Total Claim', 'number', 'r.klaim_total', 'medical_claims', 'many'),
            $f('medical_claims', 'adjusted_claim', 'Adjusted Claim', 'number', 'r.klaim_total_penyesuaian', 'medical_claims', 'many'),
            $f('medical_claims', 'plafon_deducted', 'Plafon Deducted', 'number', '(SELECT SUM(u.amount) FROM {ess_transaction}.trn_saldo_medical_usage u WHERE u.id_trn_medical = r.id)', 'medical_claims', 'many'),
            $f('medical_claims', 'status', 'Status', 'text', "CASE WHEN r.approved_hrd_at IS NOT NULL THEN 'Approved by HR' WHEN r.approved_superior_at IS NOT NULL THEN 'Approved' ELSE 'Pending' END", 'medical_claims', 'many'),
            $f('medical_claims', 'count', 'Medical Claims Count', 'number', 'COUNT(*)', 'medical_claims', 'count'),

            //# PCN history: posted PCN only
            $f('pcn_history', 'pcn_number', 'PCN Number', 'text', 'r.no_pcn', 'pcn', 'many'),
            $f('pcn_history', 'effective_date', 'Effective Date', 'date', 'r.tanggal_efektif', 'pcn', 'many'),
            $f('pcn_history', 'type', 'Type', 'text', 'r.tipe_pcn', 'pcn', 'many'),
            $f('pcn_history', 'description', 'Description', 'text', 'r.deskripsi', 'pcn', 'many'),
            //# From / To: the state before and after this PCN (the joins are in sections()['pcn']['from'])
            $f('pcn_history', 'from_company', 'Company From', 'text', 'COALESCE(pd.kode_perusahaan, hcd.kode_perusahaan)', 'pcn', 'many', $kode('hr_master.mst_perusahaan')),
            $f('pcn_history', 'to_company', 'Company To', 'text', 'cd.kode_perusahaan', 'pcn', 'many', $kode('hr_master.mst_perusahaan')),
            $f('pcn_history', 'from_department', 'Department From', 'text', 'COALESCE(pdp.kode_department, hpd.kode_department)', 'pcn', 'many', $kode('hr_master.mst_department')),
            $f('pcn_history', 'to_department', 'Department To', 'text', 'cdp.kode_department', 'pcn', 'many', $kode('hr_master.mst_department')),
            $f('pcn_history', 'from_position', 'Position From', 'text', 'COALESCE(pp.kode_posisi, hpp.kode_posisi)', 'pcn', 'many', $kode('hr_master.mst_posisi')),
            $f('pcn_history', 'to_position', 'Position To', 'text', 'cp.kode_posisi', 'pcn', 'many', $kode('hr_master.mst_posisi')),
            $f('pcn_history', 'from_job_level', 'Job Level From', 'text', 'COALESCE(pv.kode_tingkat_jabatan, hl.kode_tingkat_jabatan)', 'pcn', 'many', $kode('hr_master.mst_tingkat_jabatan')),
            $f('pcn_history', 'to_job_level', 'Job Level To', 'text', 'r.kode_tingkat_jabatan', 'pcn', 'many', $kode('hr_master.mst_tingkat_jabatan')),
            $f('pcn_history', 'from_employee_type', 'Employee Type From', 'text', 'COALESCE(pv.kode_tipe_karyawan, ht.kode_tipe_karyawan)', 'pcn', 'many', $kode('hr_master.mst_tipe_karyawan')),
            $f('pcn_history', 'to_employee_type', 'Employee Type To', 'text', 'r.kode_tipe_karyawan', 'pcn', 'many', $kode('hr_master.mst_tipe_karyawan')),
            //# "From name > To name" when both are known and differ, otherwise null
            $f('pcn_history', 'company_change', 'Company Change', 'text', $change('COALESCE(pd.kode_perusahaan, hcd.kode_perusahaan)', 'cd.kode_perusahaan', 'mst_perusahaan'), 'pcn', 'many'),
            $f('pcn_history', 'department_change', 'Department Change', 'text', $change('COALESCE(pdp.kode_department, hpd.kode_department)', 'cdp.kode_department', 'mst_department'), 'pcn', 'many'),
            $f('pcn_history', 'count', 'PCN Count', 'number', 'COUNT(*)', 'pcn', 'count'),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function compensationFields(): array
    {
        $f = fn (string $sub, string $key, string $label, string $type, string $expr, ?string $section = null, string $kind = 'single', ?array $master = null, mixed $nullAs = null): array => $this->field('compensation', $sub, $key, $label, $type, $expr, $section, $kind, $master, $nullAs);
        $kode = fn (string $table, string $name = 'nama'): array => ['table' => $table, 'name' => $name];
        $yn = fn (string $col): string => "CASE WHEN r.$col IS NULL THEN NULL WHEN r.$col = 1 THEN 'Yes' ELSE 'No' END";

        //# Salary history (history mode): the value of one salary set, which is one row (r) of the salary_history section.
        //# A sub-select on the rows of that set, so the section itself stays the same for every picked field
        $set = fn (string $select, string $extra = ''): string => "(SELECT $select FROM {payroll}.trn_komponen_gaji c JOIN {payroll}.trn_template_gaji tt ON tt.id = c.id_trn_template_gaji"
            .' LEFT JOIN {payroll}.mst_komponen_gaji k ON k.kode = c.kode_komponen_gaji LEFT JOIN {payroll}.mst_template_gaji tg ON tg.kode = tt.kode_template_gaji'
            ." WHERE tt.nik = r.nik AND c.tanggal_efektif = r.tanggal_efektif$extra)";

        $fields = [
            //# Salary: the salary set valid at As At (history mode: every salary set up to As At, oldest first)
            $this->withHistory($f('salary', 'effective_date', 'Salary Effective Date', 'date', 'MAX(r.tanggal_efektif)', 'salary'), 'r.tanggal_efektif'),
            $this->withHistory($f('salary', 'template', 'Salary Template', 'text', 'MAX(tg.nama)', 'salary'), $set('MAX(tg.nama)')),
            $this->withHistory($f('salary', 'total_income', 'Total Income', 'number', "COALESCE(SUM(CASE WHEN k.iod = 'Income' THEN r.upah END), 0)", 'salary'),
                'COALESCE('.$set('SUM(c.upah)', " AND k.iod = 'Income'").', 0)'),
            $this->withHistory($f('salary', 'total_deduction', 'Total Deduction', 'number', "COALESCE(SUM(CASE WHEN k.iod = 'Deduction' THEN r.upah END), 0)", 'salary'),
                'COALESCE('.$set('SUM(c.upah)', " AND k.iod = 'Deduction'").', 0)'),
        ];
        //# One column per salary component, the amount in the salary set valid at As At
        foreach ($this->salaryComponents as $component) {
            $kodeComponent = (string) ($component['kode'] ?? '');
            if (! preg_match('/^[A-Za-z0-9_.\-]+$/', $kodeComponent)) {
                continue;
            }
            $fields[] = $this->withHistory(
                $this->field('compensation', 'salary', 'component.'.$kodeComponent, (string) ($component['nama'] ?? $kodeComponent), 'number',
                    "SUM(CASE WHEN r.kode_komponen_gaji = '$kodeComponent' THEN r.upah END)", 'salary', 'single', null, null),
                $set('SUM(c.upah)', " AND c.kode_komponen_gaji = '$kodeComponent'")
            );
        }

        return array_merge($fields, [
            //# PPh 21 Status
            $f('pph_21_status', 'company_npwp', 'Company NPWP', 'text', "CONCAT_WS(' - ', n.kode_kpp, n.npwp)", 'kpp'),
            $f('pph_21_status', 'company', 'Company', 'text', 'd.kode_perusahaan', 'company_current', 'single', $kode('hr_master.mst_perusahaan')),
            $f('pph_21_status', 'kpp', 'KPP', 'text', 'r.kode_kpp', 'kpp', 'single', $kode('payroll.mst_kpp')),
            $f('pph_21_status', 'template', 'Template', 'text', 'tp.nama', 'pph_status'),
            $f('pph_21_status', 'ptkp', 'PTKP', 'text', 'r.kode_tipe_ptkp', 'ptkp'),
            $f('pph_21_status', 'start_date', 'PPh Start Date', 'date', $this->date('r.tanggal_awal'), 'pph_status'),
            $f('pph_21_status', 'end_date', 'PPh End Date', 'date', $this->date('r.tanggal_akhir'), 'pph_status'),
            $f('pph_21_status', 'ktp_as_npwp', 'KTP as NPWP', 'text', $yn('ktp_as_npwp'), 'pph_status'),
            $f('pph_21_status', 'link_to_payroll', 'Link to Payroll', 'text', $yn('link_to_payroll'), 'pph_status'),
            $f('pph_21_status', 'npwp', 'NPWP', 'text', 'pb.nomor_npwp', 'pph_status'),
            $f('pph_21_status', 'npwp_address', 'NPWP Address', 'text', 'pb.alamat_npwp', 'pph_status'),
            $f('pph_21_status', 'last_spt_process', 'Process at Last SPT', 'date', $this->date('r.spt_process'), 'last_spt'),
            $f('pph_21_status', 'spt_13', 'SPT 13 Last', 'number', 'r.spt13', 'last_spt'),
            $f('pph_21_status', 'spt_18', 'SPT 18 Last', 'number', 'r.spt18', 'last_spt'),

            //# BPJS Ketenagakerjaan. The rates are the latest rate row at As At
            $f('bpjs_tk', 'npp', 'NPP', 'text', 'r.kode_npp', 'bpjs_tk_npp', 'single', $kode('payroll.mst_npp_bpjs_tk')),
            $f('bpjs_tk', 'npp_company', 'NPP Company', 'text', 'pc.nama', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'member_number', 'Member Number', 'text', 'r.nomor_member', 'bpjs_tk_member'),
            $f('bpjs_tk', 'template', 'BPJS Template', 'text', 'r.kode_bpjs', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'membership_start', 'Membership Start', 'date', $this->date('r.tanggal_membership'), 'bpjs_tk_member'),
            $f('bpjs_tk', 'membership_end', 'Membership End', 'date', $this->date('r.tanggal_akhir'), 'bpjs_tk_member'),
            $f('bpjs_tk', 'jkk', 'JKK', 'number', 'dd.jkk', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'jk', 'JK', 'number', 'dd.jk', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'jpk', 'JPK', 'number', 'dd.jpk', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'jht_p', 'JHT Company', 'number', 'dd.jht_p', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'jht_tk', 'JHT Employee', 'number', 'dd.jht_tk', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'jp_p', 'JP Company', 'number', 'dd.jp_p', 'bpjs_tk_npp'),
            $f('bpjs_tk', 'jp_tk', 'JP Employee', 'number', 'dd.jp_tk', 'bpjs_tk_npp'),

            //# BPJS Kesehatan
            $f('bpjs_kes', 'npp', 'NPP', 'text', 'r.kode_npp', 'bpjs_kes_npp', 'single', $kode('payroll.mst_npp_bpjs_kes')),
            $f('bpjs_kes', 'npp_company', 'NPP Company', 'text', 'pc.nama', 'bpjs_kes_npp'),
            $f('bpjs_kes', 'member_number', 'Member Number', 'text', 'r.nomor_member', 'bpjs_kes_member'),
            $f('bpjs_kes', 'template', 'BPJS Template', 'text', 'r.kode_bpjs', 'bpjs_kes_npp'),
            $f('bpjs_kes', 'membership_start', 'Start Membership', 'date', $this->date('r.tanggal_membership'), 'bpjs_kes_member'),
            $f('bpjs_kes', 'membership_end', 'End Membership', 'date', $this->date('r.tanggal_akhir'), 'bpjs_kes_member'),
            $f('bpjs_kes', 'premium_company', 'Premium Company', 'number', 'dd.perusahaan', 'bpjs_kes_npp'),
            $f('bpjs_kes', 'premium_employee', 'Premium Employee', 'number', 'dd.karyawan', 'bpjs_kes_npp'),

            //# Bank Account
            $f('bank_account', 'bank', 'Bank', 'text', 'r.kode_bank', 'bank', 'many', $kode('hr_master.mst_bank')),
            $f('bank_account', 'account_number', 'Account Number', 'text', 'r.nomor_akun', 'bank', 'many'),
            $f('bank_account', 'account_name', 'Account Name', 'text', 'r.atas_nama', 'bank', 'many'),
            $f('bank_account', 'account_type', 'Account Type', 'text', 'r.tipe_akun', 'bank', 'many', $kode('hr_master.mst_tipe_akun_bank')),
            $f('bank_account', 'company_account', 'Company Account', 'text', "CONCAT_WS(' - ', bp.nomor_akun, pc.nama)", 'bank', 'many'),
            $f('bank_account', 'active', 'Active', 'text', $this->yesNo('r.aktif = 1'), 'bank', 'many'),
            $f('bank_account', 'count', 'Bank Account Count', 'number', 'COUNT(*)', 'bank', 'count'),

            //# Loan Application
            $f('loan_application', 'loan_number', 'Loan Number', 'text', 'r.nomor_pinjaman', 'loan', 'many'),
            $f('loan_application', 'application_date', 'Application Date', 'date', 'DATE(r.created_at)', 'loan', 'many'),
            $f('loan_application', 'loan_type', 'Loan Type', 'text', 'r.kode_tipe_pinjaman', 'loan', 'many', $kode('payroll.mst_tipe_pinjaman')),
            $f('loan_application', 'loan_amount', 'Loan Amount', 'number', 'r.harga', 'loan', 'many'),
            $f('loan_application', 'loan_outstanding', 'Loan Outstanding', 'number', '(r.harga - r.paid_amount)', 'loan', 'many'),
            $f('loan_application', 'status', 'Status', 'text',
                "CASE WHEN r.rejected_at IS NOT NULL THEN 'REJECTED' WHEN r.approved_at IS NOT NULL THEN"
                    ." (CASE WHEN r.eliminated_at IS NOT NULL THEN 'ELIMINATED' WHEN r.n_total > 0 AND r.n_paid = r.n_total THEN 'Lunas' WHEN r.n_paid > 0 THEN 'On Progress' ELSE 'APPROVED' END) END", 'loan', 'many'),
            $f('loan_application', 'effective_date', 'Effective Date', 'date', $this->date('r.tanggal_efektif'), 'loan', 'many'),
            $f('loan_application', 'count', 'Loan Count', 'number', 'COUNT(*)', 'loan', 'count'),

            //# Salary Schedule. An end date more than 50 years away means no end date
            $f('salary_schedule', 'component', 'Component', 'text', 'r.kode_komponen_gaji', 'schedule', 'many', $kode('payroll.mst_komponen_gaji')),
            $f('salary_schedule', 'number', 'Number', 'text', 'r.nomor', 'schedule', 'many'),
            $f('salary_schedule', 'start_date', 'Start Date', 'date', $this->date('r.tanggal_awal'), 'schedule', 'many'),
            $f('salary_schedule', 'end_date', 'End Date', 'date', $this->scheduleEnd(), 'schedule', 'many'),
            $f('salary_schedule', 'interval', 'Interval per Period', 'number', 'r.interval_per_periode', 'schedule', 'many'),
            $f('salary_schedule', 'amount', 'Amount per Period', 'number', 'r.upah_per_periode', 'schedule', 'many'),
            $f('salary_schedule', 'status', 'Status', 'text',
                "CASE WHEN r.eliminated_at IS NOT NULL THEN 'Eliminated' WHEN ".$this->scheduleEnd()." < DATE_FORMAT(:asat, '%Y-%m-01') THEN 'Completed' ELSE 'Ongoing' END", 'schedule', 'many'),
            $f('salary_schedule', 'description', 'Description', 'text', 'r.deskripsi', 'schedule', 'many'),
            $f('salary_schedule', 'count', 'Salary Schedule Count', 'number', 'COUNT(*)', 'schedule', 'count'),
        ]);
    }

    /** @return array<string, mixed> */
    private function field(string $category, string $subcategory, string $key, string $label, string $type, string $expr, ?string $section, string $kind, ?array $master, mixed $nullAs): array
    {
        return [
            'id' => $category.'.'.$subcategory.'.'.$key,
            'category' => $category,
            'subcategory' => $subcategory,
            'label' => $label,
            'type' => $type,
            'kind' => $kind,
            'section' => $section,
            'expr' => $expr,
            'master' => $master,
            'null_as' => $nullAs,
        ];
    }

    /**
     * Adds the history twin of a salary field: in history mode it is a many field of the salary_history section.
     *
     * @param  array<string, mixed>  $field
     * @return array<string, mixed>
     */
    private function withHistory(array $field, string $expr): array
    {
        $field['history'] = ['section' => 'salary_history', 'kind' => 'many', 'expr' => $expr];

        return $field;
    }

    //# A date column, with the empty date 0000-00-00 read as no date
    private function date(string $column): string
    {
        return "NULLIF($column, '0000-00-00')";
    }

    private function yesNo(string $condition): string
    {
        return "CASE WHEN $condition THEN 'Yes' ELSE 'No' END";
    }

    //# "50 Years 10 Months" at As At, the same text as the PDC page
    private function ageText(string $date): string
    {
        return "CASE WHEN $date IS NULL THEN NULL ELSE CONCAT(TIMESTAMPDIFF(YEAR, $date, :asat), ' Years ', TIMESTAMPDIFF(MONTH, DATE_ADD($date, INTERVAL TIMESTAMPDIFF(YEAR, $date, :asat) YEAR), :asat), ' Months') END";
    }

    //# End date of a salary schedule: empty, or more than 50 years away, means it has no end date
    private function scheduleEnd(): string
    {
        return "CASE WHEN r.tanggal_akhir IS NULL OR r.tanggal_akhir = '0000-00-00' OR r.tanggal_akhir > DATE_ADD(CURDATE(), INTERVAL 50 YEAR) THEN NULL ELSE r.tanggal_akhir END";
    }
}
