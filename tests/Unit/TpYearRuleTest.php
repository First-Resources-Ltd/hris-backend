<?php

namespace Tests\Unit;

use App\Services\Hris\Payroll\Q;
use App\Services\Hris\Payroll\Rules;
use Tests\TestCase;

/** The performance allowance of a year (the user, 03-12-2026): all payments of the year = TP of each month x the share, less the SP cuts. */
class TpYearRuleTest extends TestCase
{
    private function year(?string $join, ?string $resign, callable $base, array $rates, array $sp = []): array
    {
        $rules = new Rules(array_merge(config('hris.policy_default.pay'), ['tp_method' => 'Year-balanced', 'tp_settle' => 'December and termination month',
            'tp_rate_base' => 'Amount of the month (prorated)', 'prorate' => 'Calendar days', 'cutoff' => 16]), []);
        $out = $rules->allowance(2026, $join, $resign, $base, fn ($p) => $rates[(int) substr($p, 5, 2)] ?? 0, fn ($p) => $sp[(int) substr($p, 5, 2)] ?? 0);

        return array_map(fn ($x) => (int) (string) Q::round($x['paid']), $out);
    }

    public function test_the_year_pays_twelve_times_the_tp_whatever_the_monthly_rate(): void
    {
        $paid = $this->year('2020-01-01', null, fn () => 1000000, [2 => -10, 3 => 10, 7 => 5]);
        $this->assertSame(900000, $paid['2026-02']);
        $this->assertSame(12000000, array_sum($paid));
    }

    public function test_a_warning_letter_cuts_half_of_what_is_paid_that_month(): void
    {
        $paid = $this->year('2020-01-01', null, fn () => 1000000, [2 => -10], [2 => 50]);
        $this->assertSame(450000, $paid['2026-02']);
        $this->assertSame(11550000, array_sum($paid));
    }

    /** File TP Sugarcane (the user, 04-12-2026): +5 % in November gives back the −5 % of September at the TP of September. */
    public function test_a_rate_that_turns_back_an_earlier_rate_gives_back_its_rupiah(): void
    {
        $paid = $this->year('2024-12-02', null, fn ($p) => $p <= '2026-10' ? 5468000 : 7250000, [3 => 5, 4 => -5, 6 => -5, 7 => 5, 9 => -5, 11 => 5]);
        $this->assertSame(5741400, $paid['2026-03']);
        $this->assertSame(5194600, $paid['2026-04']);
        $this->assertSame(7523400, $paid['2026-11']);
        $this->assertSame(7250000, $paid['2026-12']);
        $this->assertSame(5468000 * 10 + 7250000 * 2, array_sum($paid));
    }

    public function test_a_change_of_tp_counts_each_month_at_its_own_tp(): void
    {
        $paid = $this->year('2020-01-01', null, fn ($p) => $p <= '2026-03' ? 1000000 : 2000000, [5 => 10, 6 => -5]);
        $this->assertSame(21000000, array_sum($paid));
    }

    public function test_the_termination_month_is_final_too(): void
    {
        $paid = $this->year('2020-01-01', '2026-06-10', fn () => 1000000, [2 => 10, 3 => 10]);
        $this->assertSame(5000000 + (int) round(1000000 * 10 / 30), array_sum($paid));
        $this->assertArrayNotHasKey('2026-07', $paid);
    }

    public function test_a_warning_letter_in_the_final_month_cuts_the_settlement_too(): void
    {
        // resign with SP3 (100 %): no allowance in the termination month, like Blue (the user, 03-12-2026)
        $paid = $this->year('2020-01-01', '2026-11-11', fn () => 1000000, [3 => 5, 4 => -5, 6 => -5, 7 => 5, 9 => -5, 11 => 5], [10 => 50, 11 => 100]);
        $this->assertSame(500000, $paid['2026-10']);
        $this->assertSame(0, $paid['2026-11']);
        $paid = $this->year('2020-01-01', null, fn () => 1000000, [3 => -10], [12 => 50]);
        $this->assertSame(550000, $paid['2026-12']);
    }
}
