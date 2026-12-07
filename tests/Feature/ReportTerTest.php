<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;
use Throwable;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ReportTerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'no_database', 'database.connections' => []]);
    }

    public function test_monthly_report_contains_employee_identity_in_template_order(): void
    {
        $result = $this->report();
        $row = $result['data'][0];

        $this->assertSame([
            'masa_pajak', 'tahun_pajak', 'nik', 'nama', 'status_pegawai', 'npwp',
            'nomor_passport', 'status', 'posisi', 'sertifikat_fasilitas',
            'kode_objek_pajak', 'penghasilan_kotor', 'tarif', 'id_tku', 'tanggal_pemotongan',
        ], array_keys($row));
        $this->assertSame('0007', $row['nik']);
        $this->assertSame('UAT Employee', $row['nama']);
        $this->assertSame('0123456789012345', $row['npwp']);
        $this->assertSame('0015550346218000', $result['npwp_pemotong']);
    }

    public function test_gross_income_only_includes_components_01_through_07(): void
    {
        $this->assertSame(700, $this->report()['data'][0]['penghasilan_kotor']);
    }

    public function test_tariff_is_serialized_without_trailing_zeroes(): void
    {
        $this->assertSame(1.5, $this->report()['data'][0]['tarif']);
    }

    #[DataProvider('validKpp')]
    public function test_report_supports_specific_and_all_kpp(?string $kpp, int $count): void
    {
        $this->assertCount($count, $this->report(['kode_kpp' => $kpp])['data']);
    }

    public static function validKpp(): array
    {
        return [[null, 1], ['', 1], ['all', 1], ['ALL', 1], ['KB01', 1], ['KB02', 0]];
    }

    #[DataProvider('invalidKpp')]
    public function test_invalid_kpp_returns_validation_error_before_loading_report(mixed $kpp): void
    {
        $controller = $this->controller();
        try {
            $controller->report_ter(new Request(['date' => '2026-09-01', 'kode_kpp' => $kpp]));
            $this->fail('Expected a validation response.');
        } catch (Throwable $response) {
            $this->assertInstanceOf(ReportTerResponse::class, $response);
            $this->assertFalse($response->payload['success']);
            $this->assertArrayHasKey('kode_kpp', $response->payload['data']);
        }
    }

    public static function invalidKpp(): array
    {
        return [[['KB01']], [123], [true]];
    }

    public function test_kpp_selection_keeps_the_existing_posting_month_rule(): void
    {
        $history = collect([
            (object) ['tanggal_awal' => '2026-09-01', 'kode_kpp' => 'OLD'],
            (object) ['tanggal_awal' => '2026-09-30', 'kode_kpp' => 'KB01'],
            (object) ['tanggal_awal' => '2026-10-01', 'kode_kpp' => 'FUTURE'],
        ]);
        $method = new ReflectionMethod(ReportController::class, 'current_kpp');
        $result = $method->invoke($this->controller(), $history, Carbon::parse('2026-09-20'));

        $this->assertSame('KB01', $result->kode_kpp);
    }

    private function report(array $input = []): array
    {
        // Replace only database queries; exercise the real controller and row calculations.
        $cutoff = Mockery::mock('alias:App\Models\TrnCutoffDateModel');
        $cutoff->shouldReceive('whereMonth')->with('date', 9)->andReturnSelf();
        $cutoff->shouldReceive('whereYear')->with('date', 2026)->andReturnSelf();
        $cutoff->shouldReceive('first')->andReturn((object) ['date' => '2026-09-20']);

        $final = Mockery::mock();
        $final->shouldReceive('whereMonth', 'whereYear')->andReturnSelf();
        $final->shouldReceive('pluck')->with('nik')->andReturn(collect());
        $monthly = Mockery::mock('alias:App\Models\TrnPPhMonthlyModel');
        $monthly->shouldReceive('where')->with('type', 'final')->andReturn($final);
        $monthly->shouldReceive('with', 'where', 'whereMonth', 'whereYear', 'whereNotIn', 'orderBy')->andReturnSelf();

        $details = collect();
        foreach (['00', '01', '02', '03', '04', '05', '06', '07', '08', '10'] as $code) {
            $details->push((object) ['kode_komponen_pph' => $code, 'upah' => 100]);
        }
        $monthly->shouldReceive('get')->andReturn(collect([(object) [
            'nik' => '0007',
            'detail' => $details,
            'biodata' => (object) [
                'nama' => 'UAT Employee',
                'trn_kpp_all' => collect([(object) ['tanggal_awal' => '2026-09-01', 'kode_kpp' => 'KB01']]),
                'trn_ktp' => (object) ['nomor_kartu' => '0123456789012345'],
                'trn_gaji_final' => null,
                'trn_ptkp' => collect([(object) [
                    'tanggal_awal' => '2026-01-01',
                    'kode_tipe_ptkp' => 'TK/0',
                    'ptkp_ter' => (object) ['pph_ter' => collect([(object) [
                        'pendapatan_mulai' => 0, 'pendapatan_akhir' => 10000, 'persentase' => '1.50',
                    ]])],
                ]]),
            ],
        ]]));

        try {
            $this->controller()->report_ter(new Request(array_merge(['date' => '2026-09-01'], $input)));
        } catch (ReportTerResponse $response) {
            $this->assertTrue($response->payload['success']);
            return json_decode(json_encode($response->payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        }

        $this->fail('Expected a report response.');
    }

    private function controller(): ReportController
    {
        return new class extends ReportController {
            public function jsonTrue(mixed $param = false): never
            {
                throw new ReportTerResponse(array_merge(['success' => true], $param));
            }

            public function jsonFalse(mixed $param = false, mixed $code = false): never
            {
                throw new ReportTerResponse(array_merge(['success' => false], $param));
            }
        };
    }
}

class ReportTerResponse extends RuntimeException
{
    public function __construct(public readonly array $payload)
    {
        parent::__construct('Report response intercepted by test.');
    }
}
