<?php

namespace Tests\Unit;

use App\Models\PelanggaranKomponenGajiDetailModel;
use App\Models\TrnPelanggaranModel;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * UAT 07 ReUAT01 Violation "deduction start in" and the deduction setting per warning level.
 * No database: the salary check is a closure.
 */
class ViolationDeductionStartTest extends TestCase
{
    private function sekarang(): Carbon
    {
        // 15 Nov 2026: the current month is 2026-11, the next month 2026-12
        return Carbon::parse('2026-11-15');
    }

    private function error(string $periode, int $level = 4, bool $punya_tp = true, bool $gaji_diposting = false): ?string
    {
        return TrnPelanggaranModel::periodePotonganError($periode, $level, $punya_tp, $this->sekarang(), fn (string $tanggal): bool => $gaji_diposting);
    }

    public function test_month_text_is_turned_into_the_first_day_of_the_month(): void
    {
        $this->assertSame('2026-12-01', TrnPelanggaranModel::periodePotonganTanggal('2026-12'));
        $this->assertNull(TrnPelanggaranModel::periodePotonganTanggal('2026-13'));
        $this->assertNull(TrnPelanggaranModel::periodePotonganTanggal('2026-12-01'));
        $this->assertNull(TrnPelanggaranModel::periodePotonganTanggal('Dec 2026'));
    }

    public function test_lock_month_is_the_deduction_start_else_the_start_date(): void
    {
        $this->assertSame('2026-10-01', TrnPelanggaranModel::bulanKunciPotongan(4, '2026-10', '2026-11-10'));
        $this->assertSame('2026-10-01', TrnPelanggaranModel::bulanKunciPotongan(5, '2026-10-01', '2026-11-10'));
        $this->assertSame('2026-11-10', TrnPelanggaranModel::bulanKunciPotongan(4, null, '2026-11-10'));
        $this->assertSame('2026-11-10', TrnPelanggaranModel::bulanKunciPotongan(4, '', '2026-11-10 00:00:00'));
    }

    public function test_warning_letter_has_no_lock_month(): void
    {
        $this->assertNull(TrnPelanggaranModel::bulanKunciPotongan(3, '2026-10', '2026-11-10'));
        $this->assertNull(TrnPelanggaranModel::bulanKunciPotongan(1, null, '2026-11-10'));
    }

    public function test_current_and_next_month_are_allowed(): void
    {
        $this->assertNull($this->error('2026-11'));
        $this->assertNull($this->error('2026-12'));
    }

    public function test_other_months_are_refused(): void
    {
        $this->assertSame('Deduction start must be the current month or the next month', $this->error('2026-10'));
        $this->assertSame('Deduction start must be the current month or the next month', $this->error('2027-01'));
    }

    public function test_next_month_across_the_year_end(): void
    {
        $desember = fn (string $periode): ?string => TrnPelanggaranModel::periodePotonganError($periode, 4, true, Carbon::parse('2026-12-20'), fn (string $tanggal): bool => false);

        $this->assertNull($desember('2026-12'));
        $this->assertNull($desember('2027-01'));
        $this->assertNotNull($desember('2027-02'));
    }

    public function test_wrong_format_is_refused(): void
    {
        $this->assertSame('Deduction start has wrong format, use YYYY-MM', $this->error('2026-13'));
        $this->assertSame('Deduction start has wrong format, use YYYY-MM', $this->error('12/2026'));
    }

    public function test_warning_letter_cannot_have_a_deduction_start(): void
    {
        // levels 1 to 3 are warning letters (teguran), they do not cut Tunjangan Prestasi
        $this->assertStringContainsString('warning letter', (string) $this->error('2026-11', 3));
        $this->assertStringContainsString('warning letter', (string) $this->error('2026-11', 1));
        $this->assertNull($this->error('2026-11', 4));
        $this->assertNull($this->error('2026-11', 6));
    }

    public function test_employee_without_tunjangan_prestasi_cannot_have_a_deduction_start(): void
    {
        $this->assertSame('Deduction start cannot be inputted, the employee has no Tunjangan Prestasi', $this->error('2026-11', 4, false));
    }

    public function test_month_with_posted_salary_is_refused(): void
    {
        $this->assertSame('Salary of 2026-11 has been posted, deduction start cannot be the current month', $this->error('2026-11', 4, true, true));
        $this->assertSame('Salary of 2026-12 has been posted, deduction start cannot be that month', $this->error('2026-12', 4, true, true));
    }

    public function test_salary_check_gets_the_first_day_of_the_chosen_month(): void
    {
        $diterima = null;
        TrnPelanggaranModel::periodePotonganError('2026-12', 4, true, $this->sekarang(), function (string $tanggal) use (&$diterima): bool {
            $diterima = $tanggal;

            return false;
        });

        $this->assertSame('2026-12-01', $diterima);
    }

    public function test_deduction_window_starts_at_the_chosen_month(): void
    {
        // P1 (1 month) started 10 Nov, deduction start December: the cut is the month of December only
        $this->assertSame(['2026-12-01', '2026-12-31'], TrnPelanggaranModel::jendelaPotongan('2026-11-10', '2026-12-01', 1));
        // P3 (2 months) from December: December and January
        $this->assertSame(['2026-12-01', '2027-01-31'], TrnPelanggaranModel::jendelaPotongan('2026-11-10', '2026-12-01', 2));
    }

    public function test_deduction_window_runs_the_full_period_from_the_start_date_without_a_deduction_start(): void
    {
        // exactly the period in months from the start date, minus one day
        $this->assertSame(['2026-11-10', '2026-12-09'], TrnPelanggaranModel::jendelaPotongan('2026-11-10', null, 1));
        $this->assertSame(['2026-11-10', '2026-12-09'], TrnPelanggaranModel::jendelaPotongan('2026-11-10', '', 1));
        $this->assertSame(['2026-11-10', '2027-01-09'], TrnPelanggaranModel::jendelaPotongan('2026-11-10', null, 2));
    }

    public function test_percent_that_is_cut_becomes_the_pengali_payroll_reads(): void
    {
        $this->assertSame(0.5, PelanggaranKomponenGajiDetailModel::pengaliDariPersen(50));
        $this->assertSame(0.0, PelanggaranKomponenGajiDetailModel::pengaliDariPersen(100));
        $this->assertSame(1.0, PelanggaranKomponenGajiDetailModel::pengaliDariPersen(0));
        $this->assertSame(0.75, PelanggaranKomponenGajiDetailModel::pengaliDariPersen(25));
    }

    public function test_pengali_becomes_the_percent_the_screen_shows(): void
    {
        $this->assertSame(50.0, PelanggaranKomponenGajiDetailModel::persenDariPengali(0.5));
        $this->assertSame(100.0, PelanggaranKomponenGajiDetailModel::persenDariPengali(0.0));
        $this->assertSame(33.33, PelanggaranKomponenGajiDetailModel::persenDariPengali(0.6667));
    }
}
