<?php

namespace Tests\Unit;

use App\Models\TrnPelanggaranModel;
use PHPUnit\Framework\TestCase;

class TrnPelanggaranSetelahResignTest extends TestCase
{
    public function test_nothing_is_refused_for_an_employee_who_has_not_resigned(): void
    {
        $this->assertSame([], TrnPelanggaranModel::setelahResignError(null, ['Warning date' => '2030-01-01', 'Start date' => '2030-01-01']));
        $this->assertSame([], TrnPelanggaranModel::setelahResignError('', ['Start date' => '2030-01-01']));
    }

    public function test_dates_on_or_before_the_resign_date_are_allowed(): void
    {
        $this->assertSame([], TrnPelanggaranModel::setelahResignError('2026-12-31', ['Warning date' => '2026-12-31', 'Start date' => '2026-12-01']));
    }

    public function test_each_date_after_the_resign_date_gets_its_own_error(): void
    {
        $this->assertSame(
            ['Warning date cannot be after the resign date (2026-12-31)', 'Start date cannot be after the resign date (2026-12-31)'],
            TrnPelanggaranModel::setelahResignError('2026-12-31', ['Warning date' => '2027-01-01', 'Start date' => '2027-02-01'])
        );
        $this->assertSame(
            ['Start date cannot be after the resign date (2026-12-31)'],
            TrnPelanggaranModel::setelahResignError('2026-12-31', ['Warning date' => '2026-12-30', 'Start date' => '2027-01-01'])
        );
    }

    public function test_a_resign_date_with_a_time_part_and_empty_dates_are_handled(): void
    {
        $this->assertSame([], TrnPelanggaranModel::setelahResignError('2026-12-31 00:00:00', ['Start date' => '2026-12-31', 'Warning date' => null]));
    }
}
