<?php

namespace Tests\Feature;

use App\Http\Controllers\HrMasterController;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

/**
 * GET kota?city_only=1 against the dev database. Read only: nothing is written. Each call searches one code with text=,
 * so only a few rows are loaded.
 */
class KotaCityOnlyTest extends TestCase
{
    public function test_city_only_hides_the_province_level_rows(): void
    {
        foreach (config('dinas.province_level_kota') as $kode) {
            $this->assertNotContains($kode, $this->kode_list(['city_only' => '1', 'text' => $kode]), "$kode is a province and must be hidden");
        }
    }

    public function test_city_only_keeps_real_cities_that_look_like_provinces(): void
    {
        // Singapore has a province-looking code but is a city; Jakarta Barat is a city of the hidden JAKA; Bengkulu Utara is a
        // regency of the hidden BENGKULU.
        foreach (['SIN', 'JAKBAR', 'BNGKUT'] as $kode) {
            $this->assertContains($kode, $this->kode_list(['city_only' => '1', 'text' => $kode]), "$kode is a city and must stay");
        }
    }

    // get_kota() forces city_only on (commit adb2a687), so the flag no longer changes the result.
    public function test_province_level_rows_are_hidden_without_the_flag(): void
    {
        foreach (config('dinas.province_level_kota') as $kode) {
            $this->assertNotContains($kode, $this->kode_list(['text' => $kode]), "$kode must be hidden even without city_only");
        }
    }

    public function test_city_only_zero_does_not_bring_the_province_rows_back(): void
    {
        $this->assertNotContains('RIAU', $this->kode_list(['city_only' => '0', 'text' => 'RIAU']));
    }

    public function test_domestic_keeps_indonesian_cities_and_drops_foreign_ones(): void
    {
        // Jakarta (JAKA) is in INA and active; Jakarta Barat is inactive (aktif = 0) and not offered; Singapore (SIN) is a foreign city.
        $this->assertContains('JAKA', $this->kode_list(['domestic' => '1', 'text' => 'JAKA']));
        $this->assertNotContains('JAKBAR', $this->kode_list(['domestic' => '1', 'text' => 'JAKBAR']));
        $this->assertNotContains('SIN', $this->kode_list(['domestic' => '1', 'text' => 'SIN']));
        $this->assertContains('SIN', $this->kode_list(['text' => 'SIN']));
    }

    /** @return list<string> */
    private function kode_list(array $query): array
    {
        $controller = new class extends HrMasterController {
            public function jsonTrue(mixed $param = false, mixed $code = false): never { throw new KotaCityOnlySent((array) $param); }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new KotaCityOnlySent(['success' => false] + (array) $param); }
        };
        try {
            $controller->get_kota(new Request($query + ['limit' => 100]));
        } catch (KotaCityOnlySent $sent) {
            $this->assertArrayHasKey('data', $sent->payload, json_encode($sent->payload));

            return array_column($sent->payload['data'], 'kode');
        }
        $this->fail('get_kota() sent no response');
    }
}

class KotaCityOnlySent extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
