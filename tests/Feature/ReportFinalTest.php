<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use Illuminate\Http\Request;
use Mockery;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
class ReportFinalTest extends TestCase
{
    public function test_report_contains_template_header_npwp_and_filtered_data(): void
    {
        config(['database.default' => 'no_database', 'database.connections' => []]);
        $cutoff = Mockery::mock('alias:App\Models\TrnCutoffDateModel');
        $cutoff->shouldReceive('whereMonth', 'whereYear')->andReturnSelf();
        $cutoff->shouldReceive('first')->andReturn((object) ['date' => '2026-09-20']);
        $model = Mockery::mock('alias:App\Models\TrnPPhMonthlyModel');
        $model->shouldReceive('with', 'where', 'whereMonth', 'whereYear', 'orderBy')->andReturnSelf();
        $model->shouldReceive('get')->andReturn(collect([(object) [
            'nik' => '0007',
            'detail' => collect([(object) ['kode_komponen_pph' => '01', 'upah' => 15000000]]),
            'biodata' => (object) [
                'trn_kpp_all' => collect([(object) ['tanggal_awal' => '2026-01-01', 'kode_kpp' => 'KB01']]),
                'trn_ktp' => (object) ['nomor_kartu' => '0123456789012345'],
                'trn_gaji_final' => null,
                'trn_ptkp' => collect(),
            ],
        ]]));
        $controller = new class extends ReportController {
            public function jsonTrue(mixed $param = false): never
            {
                throw new ReportFinalResponse($param);
            }
        };
        try {
            $controller->report_final(new Request(['date' => '2026-09-01', 'kode_kpp' => 'KB01']));
            $this->fail('Expected report response.');
        } catch (ReportFinalResponse $response) {
                $this->assertSame('0015550346218000', $response->payload['npwp_pemotong']);
                $this->assertSame([
                    'Pemberi Kerja Selanjutnya', 'Masa Pajak Awal', 'Masa Pajak Akhir', 'Tahun Pajak',
                    'WNI/WNA', 'No. Paspor', 'NPWP', 'Status PTKP', 'Posisi', 'Kode Objek Pajak',
                    'Status Bukti Potong', 'Jumlah Bulan Bekerja', 'Gaji', 'Opsi Gross Up', 'Tunjangan PPh',
                    'Tunjangan Lainnya / Lembur', 'Honorarium', 'Asuransi', 'Natura',
                    'Tantiem, Bonus, Gratifikasi, THR', 'Iuran Pensiun atau Biaya THT/JHT', 'Zakat',
                    'Nomor Bukti Potong Sebelumnya', 'Fasilitas Pajak', 'PPh Pasal 21*',
                    'ID TKU Pemotong', 'Tanggal Pemotongan',
                ], $response->payload['headers']);
                $row = $response->payload['data']->first();
                ## Row keys are the template headers themselves, in the same order
                $this->assertSame($response->payload['headers'], array_keys($row));
                $this->assertSame('0123456789012345', $row['NPWP']);
                $this->assertSame(15000000, $row['Gaji']);
                $this->assertArrayNotHasKey('file', $response->payload);
        }

        foreach (['all' => 1, 'KB02' => 0] as $kpp => $count) {
            try {
                $controller->report_final(new Request(['date' => '2026-09-01', 'kode_kpp' => $kpp]));
                $this->fail('Expected report response.');
            } catch (ReportFinalResponse $response) {
                $this->assertCount($count, $response->payload['data']);
            }
        }
    }
}

class ReportFinalResponse extends RuntimeException
{
    public function __construct(public readonly array $payload)
    {
        parent::__construct('Report response intercepted by test.');
    }
}
