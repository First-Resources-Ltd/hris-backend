<?php

namespace Tests\Unit;

use App\Models\TrnPelanggaranModel;
use PHPUnit\Framework\TestCase;

class TrnPelanggaranTanggalAkhirTest extends TestCase
{
    public function test_end_date_is_exactly_the_period_in_months_minus_one_day(): void
    {
        $this->assertSame('2026-12-18', TrnPelanggaranModel::tanggalAkhir('2026-11-19', 1));
        $this->assertSame('2026-11-26', TrnPelanggaranModel::tanggalAkhir('2026-10-27', 1));
        $this->assertSame('2026-11-05', TrnPelanggaranModel::tanggalAkhir('2026-10-06', 1));
        // 2 months from 18 Nov end on 17 Jan, from the 1st they end on the last day of the second month
        $this->assertSame('2027-01-17', TrnPelanggaranModel::tanggalAkhir('2026-11-18', 2));
        $this->assertSame('2026-12-31', TrnPelanggaranModel::tanggalAkhir('2026-11-01', 2));
    }

    public function test_p1_from_10_november_reaches_the_december_payroll_month(): void
    {
        // Payroll cuts Tunjangan Prestasi in every month that has a day between start and end date
        $akhir = TrnPelanggaranModel::tanggalAkhir('2026-11-10', 1);

        $this->assertSame('2026-12-09', $akhir);
        $this->assertGreaterThanOrEqual('2026-12-01', $akhir);
    }

    public function test_a_start_on_the_first_of_the_month_ends_on_the_last_day_of_the_month(): void
    {
        $this->assertSame('2026-11-30', TrnPelanggaranModel::tanggalAkhir('2026-11-01', 1));
        $this->assertSame('2026-12-31', TrnPelanggaranModel::tanggalAkhir('2026-11-01', 2));
    }

    public function test_a_start_late_in_the_month_does_not_overflow_a_shorter_month(): void
    {
        // 31 Jan + 1 month is 28 Feb (not 3 Mar), minus one day
        $this->assertSame('2026-02-27', TrnPelanggaranModel::tanggalAkhir('2026-01-31', 1));
        $this->assertSame('2026-03-30', TrnPelanggaranModel::tanggalAkhir('2026-01-31', 2));
    }

    public function test_minimum_end_date_is_the_day_after_the_last_active_day(): void
    {
        // 1 month from 1 Oct: the end date must not be before 1 Nov
        $this->assertSame('2026-11-01', TrnPelanggaranModel::tanggalAkhirMinimum('2026-10-01', 1));
        $this->assertSame('2026-11-27', TrnPelanggaranModel::tanggalAkhirMinimum('2026-10-27', 1));
        $this->assertSame('2027-01-18', TrnPelanggaranModel::tanggalAkhirMinimum('2026-11-18', 2));
    }

    public function test_the_period_can_cross_the_year(): void
    {
        $this->assertSame('2027-02-14', TrnPelanggaranModel::tanggalAkhir('2026-12-15', 2));
    }
}
