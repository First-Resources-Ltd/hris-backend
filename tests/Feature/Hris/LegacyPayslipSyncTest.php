<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\Bridge\LegacyPayslipSync;
use App\Services\Hris\HrisTime;
use App\Services\Hris\SalaryVault;
use Illuminate\Support\Facades\DB;

/** The posted monthly salaries of HRIS fill the old payslip tables the ESS of the other team reads (the user, 05-12-2026). People, codes and amounts are made up. */
class LegacyPayslipSyncTest extends HrisTestCase
{
    private const P = 'test_legacy_payslip';

    /** @var array<string, int> */
    private array $emp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection('hris');
        $db->statement('DROP DATABASE IF EXISTS '.self::P);
        $db->statement('CREATE DATABASE '.self::P);
        // as the old tables of payroll_2026, without the foreign keys to the other old databases
        $db->statement('CREATE TABLE '.self::P.".trn_gaji_final (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, nik varchar(10) NOT NULL, tanggal_posting date DEFAULT NULL,
            tanggal_periode date NOT NULL, periode int GENERATED ALWAYS AS (year(tanggal_periode) * 100 + month(tanggal_periode)) STORED, tanggal_bergabung date NOT NULL,
            tanggal_resign date DEFAULT NULL, id_detail_perusahaan bigint unsigned NOT NULL, id_trn_posisi bigint unsigned NOT NULL, kode_tingkat_jabatan varchar(3) NOT NULL,
            kode_tipe_karyawan varchar(5) NOT NULL, total_income bigint, total_deduction bigint, total_thp bigint, total_thp_upah bigint, total_thp_non_upah bigint,
            total_thp_ik bigint, total_non_thp bigint, rapel tinyint NOT NULL DEFAULT 0, is_pph_21_final tinyint NOT NULL DEFAULT 0, created_at datetime DEFAULT current_timestamp(),
            updated_at datetime DEFAULT current_timestamp(), created_by varchar(10), updated_by varchar(10), UNIQUE KEY uq_trn_gaji_final_nik_periode (nik, periode))");
        $db->statement('CREATE TABLE '.self::P.'.trn_gaji_final_detail (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, id_trn_gaji bigint unsigned NOT NULL,
            kode_komponen_gaji varchar(10) NOT NULL, id_trn_komponen_gaji bigint unsigned DEFAULT NULL, upah bigint NOT NULL, tanggal_bayar date DEFAULT NULL,
            sk_gaji tinyint NOT NULL DEFAULT 0, created_at datetime DEFAULT current_timestamp(), updated_at datetime DEFAULT current_timestamp(), created_by varchar(10), updated_by varchar(10))');
        $db->statement('CREATE TABLE '.self::P.'.trn_cutoff_period (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, date date NOT NULL, deskripsi text,
            created_at datetime DEFAULT current_timestamp(), updated_at datetime DEFAULT current_timestamp(), created_by varchar(10), updated_by varchar(10))');
        $db->statement('CREATE TABLE '.self::P.".mst_komponen_gaji (kode varchar(5) NOT NULL PRIMARY KEY, nama varchar(100) NOT NULL, iod enum('Income','Deduction') NOT NULL,
            tipe_pembayaran enum('Upah','Non Upah','Insentif Kinerja') NOT NULL DEFAULT 'Upah', type varchar(50) NOT NULL DEFAULT 'Individual', take_home_pay tinyint NOT NULL DEFAULT 1,
            aktif tinyint NOT NULL DEFAULT 1, created_at datetime DEFAULT current_timestamp(), updated_at datetime DEFAULT current_timestamp())");
        // the old components stay as they are
        foreach ([['I01', 'Basic Salary', 'Income', 1], ['I07', 'Rapel (+)', 'Income', 1], ['D03', 'Jamsostek 2%', 'Deduction', 1], ['D04', 'PPh-21', 'Deduction', 1],
            ['I60', 'Jaminan Pensiun Comp', 'Income', 0]] as [$k, $n, $iod, $thp]) {
            $db->table(self::P.'.mst_komponen_gaji')->insert(['kode' => $k, 'nama' => $n, 'iod' => $iod, 'take_home_pay' => $thp]);
        }

        foreach ([['/komponen_gaji', 'I01', 'Basic salary HRIS', ['iod' => 'Income']], ['/komponen_gaji', 'X99', 'Transport HRIS', ['iod' => 'Income', 'type' => 'Non Upah']],
            ['/detail_perusahaan', 'O01|OF1', 'O01 OF1', []], ['/trn_posisi', 'TP1', 'Position', ['kode_department' => 'D1', 'kode_posisi' => 'J1']]] as [$c, $k, $n, $d]) {
            $db->table('master_records')->insert(['collection' => $c, 'record_key' => $k, 'name' => $n, 'status' => 'Active', 'data' => json_encode((object) $d), 'created_at' => HrisTime::now()]);
        }
        foreach (['E1', 'E2', '~E3'] as $no) {
            $this->emp[$no] = $db->table('employees')->insertGetId(['employee_no' => $no, 'full_name' => 'Person '.$no, 'employment_status' => 'Active', 'company_code' => 'O01',
                'department_code' => 'D1', 'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'OF1',
                'payroll_location_code' => 'OF1', 'join_date' => '2020-01-15', 'created_at' => HrisTime::now()]);
        }
        config(['hris_legacy.enabled' => true, 'hris_legacy.connection' => 'hris', 'hris_legacy.payroll' => self::P]);
    }

    protected function tearDown(): void
    {
        DB::connection('hris')->statement('DROP DATABASE IF EXISTS '.self::P);
        parent::tearDown();
    }

    private function payrollRun(string $type, string $period): int
    {
        return DB::connection('hris')->table('payroll_runs')->insertGetId(['type' => $type, 'period' => $period, 'status' => 'Posted', 'engine_version' => 't', 'created_at' => HrisTime::now()]);
    }

    /** @param array<int, array{0:string, 1:string, 2:string}> $lines code, kind, amount */
    private function payrollResult(int $run, string $no, string $status, array $lines, int $revision = 1): int
    {
        $db = DB::connection('hris');
        $id = $db->table('payroll_results')->insertGetId(['run_id' => $run, 'employee_id' => $this->emp[$no], 'revision' => $revision, 'status' => $status, 'company_code' => 'O01',
            'physical_location_code' => 'OF1', 'department_code' => 'D1', 'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'join_date' => '2020-01-15',
            'totals_encrypted' => 'x', 'posted_at' => $status === 'Posted' ? '2026-11-26 10:00:00' : null, 'created_at' => HrisTime::now()]);
        foreach ($lines as $i => [$code, $kind, $amount]) {
            $db->table('payroll_result_lines')->insert(['result_id' => $id, 'line_no' => $i + 1, 'item_code' => $code, 'kind' => $kind,
                'amount_encrypted' => app(SalaryVault::class)->seal(SalaryVault::purpose('payroll_result_lines.amount', $this->emp[$no]), $amount)]);
        }

        return $id;
    }

    public function test_posted_salaries_fill_the_old_payslip_and_an_unpost_removes_it(): void
    {
        $nov = $this->payrollRun('Salary', '2026-11');
        $lines = [['I01', 'Income', '10000000'], ['X99', 'Income', '500000'], ['I07', 'Deduction', '200000'], ['D04', 'Tax', '300000'], ['D03', 'Deduction', '200000'],
            ['I60', 'Employer', '100000'], ['INFO', 'Information', '1']];
        $this->payrollResult($nov, 'E1', 'Replaced', [['I01', 'Income', '1']]);
        $slip = $this->payrollResult($nov, 'E1', 'Posted', $lines, 2);
        $this->payrollResult($nov, 'E2', 'Processed', $lines);          // not posted
        $this->payrollResult($nov, '~E3', 'Posted', $lines);            // unposted employee, hidden
        $this->payrollResult($this->payrollRun('THR', '2026-11'), 'E2', 'Posted', [['T01', 'Income', '5000000']]); // not a monthly salary
        $oct = $this->payrollResult($this->payrollRun('Salary', '2026-10'), 'E1', 'Posted', [['I01', 'Income', '10000000']]);
        // as the imported payroll history: no location and department
        DB::connection('hris')->table('payroll_results')->where('id', $oct)->update(['physical_location_code' => null, 'department_code' => null]);

        $count = app(LegacyPayslipSync::class)->run();
        $this->assertSame([1, 2, 2, 0], [$count[self::P.'.mst_komponen_gaji (added)'], $count[self::P.'.trn_gaji_final'], $count[self::P.'.trn_gaji_final (added)'],
            $count[self::P.'.trn_gaji_final (removed)']]);

        $db = DB::connection('hris');
        // the cut-off date is the day before the cut-off day of the Payroll Policy (16), from the first Salary payroll on
        $cut = $db->table(self::P.'.trn_cutoff_period')->orderBy('date')->pluck('date')->all();
        $this->assertSame(['2026-10-15', '2026-11-15'], array_slice($cut, 0, 2));
        $this->assertGreaterThanOrEqual(13, count($cut));

        $h = $db->table(self::P.'.trn_gaji_final')->where('id', $slip)->first();
        $this->assertSame(['E1', '2026-11-26', '2026-11-15', 202611, '2020-01-15', 'C1', 'PMN'],
            [$h->nik, $h->tanggal_posting, $h->tanggal_periode, (int) $h->periode, $h->tanggal_bergabung, $h->kode_tingkat_jabatan, $h->kode_tipe_karyawan]);
        $this->assertGreaterThan(0, (int) $h->id_detail_perusahaan);
        $this->assertGreaterThan(0, (int) $h->id_trn_posisi);
        // totals as the old app counts them: I60 is not take home pay, X99 is Non Upah, I07 shown as a deduction is a negative income
        $this->assertSame([10300000, 500000, 9800000, 9300000, 500000, 0, 100000], array_map('intval', [$h->total_income, $h->total_deduction, $h->total_thp,
            $h->total_thp_upah, $h->total_thp_non_upah, $h->total_thp_ik, $h->total_non_thp]));
        $d = $db->table(self::P.'.trn_gaji_final_detail')->where('id_trn_gaji', $slip)->orderBy('id')->get();
        $this->assertSame([['I01', 10000000], ['X99', 500000], ['I07', -200000], ['D04', 300000], ['D03', 200000], ['I60', 100000]],
            $d->map(fn ($r) => [$r->kode_komponen_gaji, (int) $r->upah])->all());
        $o = $db->table(self::P.'.trn_gaji_final')->where('id', $oct)->first();
        // the place of the employee now
        $this->assertSame(['2026-10-15', (int) $h->id_detail_perusahaan, (int) $h->id_trn_posisi], [$o->tanggal_periode, (int) $o->id_detail_perusahaan, (int) $o->id_trn_posisi]);

        // a Salary Item the old table lacks is added; an old component is not changed
        $this->assertSame(['Transport HRIS', 'Income', 'Non Upah'], array_values((array) $db->table(self::P.'.mst_komponen_gaji')->where('kode', 'X99')->first(['nama', 'iod', 'tipe_pembayaran'])));
        $this->assertSame('Basic Salary', $db->table(self::P.'.mst_komponen_gaji')->where('kode', 'I01')->value('nama'));

        // nothing changed: nothing is written again
        $again = app(LegacyPayslipSync::class)->run();
        $this->assertSame([0, 0, 0], [$again[self::P.'.mst_komponen_gaji (added)'], $again[self::P.'.trn_gaji_final (added)'], $again[self::P.'.trn_gaji_final (removed)']]);
        // fresh: every payslip is written again, with the same ids
        $fresh = app(LegacyPayslipSync::class)->run(true);
        $this->assertSame([2, 2], [$fresh[self::P.'.trn_gaji_final (added)'], $fresh[self::P.'.trn_gaji_final (removed)']]);
        $this->assertSame(7, $db->table(self::P.'.trn_gaji_final_detail')->count());

        // unposted in HRIS: the payslip and its lines leave the old tables
        $db->table('payroll_results')->where('id', $slip)->update(['status' => 'Processed']);
        $this->assertSame(1, app(LegacyPayslipSync::class)->run()[self::P.'.trn_gaji_final (removed)']);
        $this->assertSame([$oct], $db->table(self::P.'.trn_gaji_final')->pluck('id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, $db->table(self::P.'.trn_gaji_final_detail')->where('id_trn_gaji', $slip)->count());

        // posted again (a new revision): the new payslip of the month
        $db->table('payroll_results')->where('id', $slip)->update(['status' => 'Replaced']);
        $newer = $this->payrollResult($nov, 'E1', 'Posted', [['I01', 'Income', '11000000']], 3);
        $this->assertSame(1, app(LegacyPayslipSync::class)->run()[self::P.'.trn_gaji_final (added)']);
        $this->assertSame(11000000, (int) $db->table(self::P.'.trn_gaji_final')->where('id', $newer)->value('total_thp'));
    }

    public function test_the_command_does_nothing_while_the_old_databases_are_off(): void
    {
        config(['hris_legacy.enabled' => false]);
        $this->artisan('hris:legacy-payslip')->expectsOutputToContain('off (HRIS_LEGACY)')->assertSuccessful();
    }
}
