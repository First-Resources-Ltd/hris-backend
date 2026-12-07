<?php

namespace Tests\Feature;

use App\Http\Controllers\DinasEmployeeRequestController;
use App\Models\KotaModel;
use App\Models\MstTransportLocationCityModel;
use App\Models\MstTransportLocationModel;
use App\Models\MstTransportTypeModel;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

/**
 * GET dinas_request/locations against the dev database (dummy data). Rows are ZZT* locations and ZZ_* transport types in one
 * existing city, removed again in tearDown. Every search uses text "ZZ_TEST" so the city's real locations never mix in.
 */
class DinasLocationsLookupTest extends TestCase
{
    private string $kota;
    private ?string $sibling;
    private ?string $far;

    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanup();
        // A city whose province has a second city, so the province rule has something to find; any active city otherwise.
        $province = KotaModel::where('aktif', 1)->whereNotNull('kode_provinsi')->whereNotIn('kode_provinsi', ['', '(none)'])
            ->groupBy('kode_provinsi')->havingRaw('count(*) > 1')->value('kode_provinsi');
        $cities = $province ? KotaModel::where('kode_provinsi', $province)->orderBy('kode')->pluck('kode') : collect();
        $this->kota = (string) ($cities[0] ?? KotaModel::where('aktif', 1)->value('kode'));
        $this->sibling = $cities[1] ?? null;
        $this->far = KotaModel::whereNotNull('kode_provinsi')->whereNotIn('kode_provinsi', ['', '(none)', (string) $province])->value('kode');

        $this->type('ZZ_FLY', 'AIRPORT');
        $this->type('ZZ_BUS', null);
        $this->location('ZZT1', 'Alpha ZZ_TEST Field', null, 'AIRPORT');
        $this->location('ZZT2', 'ZZ_TEST Beta', 'ZZB', 'AIRPORT');
        $this->location('ZZT3', 'Gamma', 'ZZ_TEST', 'AIRPORT');
        $this->location('ZZT4', 'ZZ_TEST Station', null, 'STATION');
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    public function test_text_ranks_exact_short_code_then_name_prefix_then_the_rest(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'ZZ_TEST']);

        $this->assertSame(['ZZT3', 'ZZT2', 'ZZT1'], array_column($out['data'], 'kode'));
        $this->assertFalse($out['has_more']);
    }

    public function test_limit_cuts_the_list_and_flags_has_more(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'ZZ_TEST', 'limit' => 2]);

        $this->assertSame(['ZZT3', 'ZZT2'], array_column($out['data'], 'kode'));
        $this->assertTrue($out['has_more']);
    }

    public function test_rows_carry_the_city_name(): void
    {
        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'ZZ_TEST', 'limit' => 1]);

        $this->assertSame(KotaModel::where('kode', $this->kota)->value('nama'), $out['data'][0]['nama_kota']);
    }

    public function test_transport_type_picks_the_location_type(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'ZZ_FLY', 'text' => 'ZZ_TEST']);

        $this->assertSame(['ZZT3', 'ZZT2', 'ZZT1'], array_column($out['data'], 'kode'));
    }

    public function test_explicit_location_type_wins_over_the_transport_type(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'ZZ_FLY', 'kode_location_type' => 'STATION', 'text' => 'ZZ_TEST']);

        $this->assertSame(['ZZT4'], array_column($out['data'], 'kode'));
    }

    public function test_transport_type_without_a_location_type_gives_an_empty_list(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'ZZ_BUS', 'text' => 'ZZ_TEST']);

        $this->assertSame([], $out['data']);
        $this->assertFalse($out['has_more']);
    }

    public function test_unknown_transport_type_is_refused(): void
    {
        $out = $this->lookup(['kode_transport_type' => 'ZZ_NONE']);

        $this->assertFalse($out['success']);
        $this->assertSame(__('domain.value_not_found_8f038d', ['arg1' => __('domain.transport_type_77f743')]), $out['message']);
    }

    public function test_city_is_still_required(): void
    {
        $out = $this->lookup(['text' => 'ZZ_TEST'], withCity: false);

        $this->assertFalse($out['success']);
    }

    public function test_an_airport_in_the_same_province_is_listed_but_not_one_from_another_province(): void
    {
        $this->needs_province();
        $this->location('ZZT5', 'ZZ_TEST Sibling Field', null, 'AIRPORT', $this->sibling);
        $this->location('ZZT6', 'ZZ_TEST Far Field', null, 'AIRPORT', $this->far);

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'ZZ_TEST']);

        $this->assertContains('ZZT5', array_column($out['data'], 'kode'));
        $this->assertNotContains('ZZT6', array_column($out['data'], 'kode'));
    }

    public function test_a_station_or_port_in_the_same_province_is_listed_but_not_one_from_another_province(): void
    {
        $this->needs_province();
        $this->location('ZZT7', 'ZZ_TEST Sibling Station', null, 'STATION', $this->sibling);
        $this->location('ZZT8', 'ZZ_TEST Far Station', null, 'STATION', $this->far);
        $this->location('ZZT9', 'ZZ_TEST Sibling Port', null, 'PORT', $this->sibling);
        $this->location('ZZT10', 'ZZ_TEST Far Port', null, 'PORT', $this->far);

        $stations = array_column($this->lookup(['kode_location_type' => 'STATION', 'text' => 'ZZ_TEST'])['data'], 'kode');
        $ports = array_column($this->lookup(['kode_location_type' => 'PORT', 'text' => 'ZZ_TEST'])['data'], 'kode');

        $this->assertContains('ZZT7', $stations);
        $this->assertNotContains('ZZT8', $stations);
        $this->assertContains('ZZT9', $ports);
        $this->assertNotContains('ZZT10', $ports);
    }

    public function test_a_linked_location_is_listed_once_even_from_another_province(): void
    {
        $this->needs_province();
        $this->location('ZZT6', 'ZZ_TEST Far Field', null, 'AIRPORT', $this->far);
        (new MstTransportLocationCityModel)->forceFill(['kode_location' => 'ZZT6', 'kode_kota' => $this->kota])->save();

        $out = $this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'ZZ_TEST']);

        $this->assertSame(1, count(array_keys(array_column($out['data'], 'kode'), 'ZZT6')));
    }

    public function test_city_and_linked_matches_come_before_province_only_matches(): void
    {
        $this->needs_province();
        $this->location('ZZT5', 'AAA ZZ_TEST Sibling Field', null, 'AIRPORT', $this->sibling);
        $this->location('ZZT6', 'ZZZ ZZ_TEST Far Field', null, 'AIRPORT', $this->far);
        (new MstTransportLocationCityModel)->forceFill(['kode_location' => 'ZZT6', 'kode_kota' => $this->kota])->save();

        $codes = array_column($this->lookup(['kode_location_type' => 'AIRPORT', 'text' => 'ZZ_TEST'])['data'], 'kode');

        $this->assertLessThan(array_search('ZZT5', $codes, true), array_search('ZZT6', $codes, true));
    }

    private function needs_province(): void
    {
        if ($this->sibling === null || $this->far === null) {
            $this->markTestSkipped('The dev database has no province with two cities and a city in another province.');
        }
    }

    /** Runs the endpoint and returns what it would have sent; jsonTrue / jsonFalse normally exit(), so they throw the payload here. */
    private function lookup(array $query, bool $withCity = true): array
    {
        $controller = new class extends DinasEmployeeRequestController {
            public function jsonTrue(mixed $param = false, mixed $code = false): never { throw new SentResponse(['success' => true] + (array) $param); }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new SentResponse(['success' => false, 'message' => is_array($param) ? ($param['message'] ?? '') : $param]); }
        };
        $request = new Request($query + ($withCity ? ['kode_kota' => $this->kota] : []));
        try {
            $controller->locations($request);
        } catch (SentResponse $sent) {
            $out = $sent->payload;
            if (isset($out['data'])) {
                $out['data'] = json_decode(json_encode($out['data']), true);
            }

            return $out;
        }
        $this->fail('locations() sent no response');
    }

    private function type(string $kode, ?string $location_type): void
    {
        (new MstTransportTypeModel)->forceFill(['kode' => $kode, 'nama' => $kode, 'is_intercity' => 1, 'kode_location_type' => $location_type, 'active' => 1])->save();
    }

    private function location(string $kode, string $nama, ?string $short_code, string $location_type, ?string $kota = null): void
    {
        (new MstTransportLocationModel)->forceFill(['kode' => $kode, 'nama' => $nama, 'short_code' => $short_code,
            'kode_location_type' => $location_type, 'kode_kota' => $kota ?? $this->kota, 'active' => 1])->save();
    }

    private function cleanup(): void
    {
        MstTransportLocationModel::whereIn('kode', ['ZZT1', 'ZZT2', 'ZZT3', 'ZZT4', 'ZZT5', 'ZZT6', 'ZZT7'])->delete();
        MstTransportTypeModel::whereIn('kode', ['ZZ_FLY', 'ZZ_BUS'])->delete();
    }
}

class SentResponse extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
