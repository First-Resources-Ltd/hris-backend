<?php

namespace Tests\Unit;

use App\Models\TrnTunjanganModel;
use Tests\TestCase;

/**
 * Only builds the query, nothing reads or writes the database.
 */
class TrnTunjanganSearchScopeTest extends TestCase
{
    /**
     * @return array<int, mixed>
     */
    private function bindings(mixed $text): array
    {
        return TrnTunjanganModel::query()->searchKaryawan($text)->getQuery()->getRawBindings()['where'];
    }

    public function test_no_text_does_not_filter(): void
    {
        foreach ([null, '', ' ; ', ';', ['a']] as $text) {
            $query = TrnTunjanganModel::query()->searchKaryawan($text);

            $this->assertSame([], $query->getQuery()->wheres, 'text: ' . json_encode($text));
        }
    }

    public function test_single_value_searches_nik_and_name(): void
    {
        $query = TrnTunjanganModel::query()->searchKaryawan('budi');

        $this->assertSame(['%budi%', '%budi%'], $this->bindings('budi'));
        $this->assertStringContainsString('`nik` LIKE ?', $query->toSql());
        $this->assertStringContainsString('`nama` LIKE ?', $query->toSql());
    }

    public function test_several_values_are_trimmed_and_empty_ones_dropped(): void
    {
        $this->assertSame(['%budi%', '%budi%', '%1234%', '%1234%'], $this->bindings(' budi ;; 1234;'));
    }
}
