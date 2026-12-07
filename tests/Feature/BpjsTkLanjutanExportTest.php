<?php

namespace Tests\Feature;

use App\Support\BpjsTkLanjutanExport;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/**
 * The workbook builder and the wage sum only: no database. It checks the BPJS layout from template_tk_lanjutan.xlsx survives
 * and the values land in the right cells.
 */
class BpjsTkLanjutanExportTest extends TestCase
{
    private const ROW = [
        'nomor_identitas' => '0123456789012345', 'kpj' => '02315487693', 'no_pegawai' => '9900000002', 'nama' => 'Budi',
        'tgl_lahir' => '1992-12-31', 'upah' => 15000000, 'lokasi_pekerjaan' => '3273', 'status_pegawai' => 'Y',
        'tgl_awal_bekerja' => '2026-01-01', 'tgl_akhir_kontrak' => '2026-12-31',
    ];

    public function test_has_the_three_bpjs_sheets_in_order_and_the_location_list(): void
    {
        $wb = $this->build([]);

        $this->assertSame(['Petunjuk Pengisian', 'data_tk_lanjutan', 'Lokasi Pekerjaan'], $wb->getSheetNames());
        $lokasi = $wb->getSheetByName('Lokasi Pekerjaan');
        $this->assertSame(['NAMA', 'KODE_LOKASI'], [$lokasi->getCell('A1')->getValue(), $lokasi->getCell('B1')->getValue()]);
        $this->assertSame(515, $lokasi->getHighestRow());
    }

    public function test_the_template_has_no_example_row(): void
    {
        $ws = $this->build([])->getSheetByName('data_tk_lanjutan');

        $this->assertSame(['NOMOR_IDENTITAS', 'KPJ', 'NO_PEGAWAI', 'NAMA_LENGKAP', 'TGL_LAHIR', 'UPAH', 'LOKASI_PEKERJAAN', 'STATUS_PEGAWAI', 'TGL_AWAL_BEKERJA', 'TGL_AKHIR_KONTRAK'], $this->rowValues($ws, 1));
        $this->assertSame(array_fill(0, 10, null), $this->rowValues($ws, 2));
    }

    public function test_writes_one_row_per_employee_from_row_2_with_dd_mm_yyyy_dates(): void
    {
        $ws = $this->build([
            self::ROW,
            ['nama' => 'Sari', 'status_pegawai' => 'T', 'tgl_akhir_kontrak' => null, 'tgl_lahir' => null] + self::ROW,
        ])->getSheetByName('data_tk_lanjutan');

        $this->assertSame(['0123456789012345', '02315487693', '9900000002', 'Budi', '31-12-1992', '15000000', '3273', 'Y', '01-01-2026', '31-12-2026'], $this->rowValues($ws, 2));
        $this->assertSame(['0123456789012345', '02315487693', '9900000002', 'Sari', null, '15000000', '3273', 'T', '01-01-2026', null], $this->rowValues($ws, 3));
        $this->assertNull($ws->getCell('A4')->getValue());
    }

    public function test_numbers_with_a_leading_zero_stay_text(): void
    {
        $cell = $this->build([self::ROW])->getSheetByName('data_tk_lanjutan')->getCell('B2');

        $this->assertSame('02315487693', $cell->getValue());
        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
    }

    public function test_wage_adds_the_listed_components_and_subtracts_the_ones_after_a_minus(): void
    {
        $upah = ['I01' => 10000000, 'I07' => 2000000, 'I19' => 500000];

        $this->assertSame(12000000, BpjsTkLanjutanExport::wage('I01+I07', $upah));
        $this->assertSame(11500000, BpjsTkLanjutanExport::wage('I01+I07-I19', $upah));
        $this->assertSame(12500000, BpjsTkLanjutanExport::wage(' I01 + I07 + I19 ', $upah));
    }

    public function test_wage_counts_a_missing_component_as_zero(): void
    {
        $this->assertSame(10000000, BpjsTkLanjutanExport::wage('I01+I66', ['I01' => 10000000]));
        $this->assertSame(0, BpjsTkLanjutanExport::wage('I66', []));
    }

    private function build(array $rows): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'tklanj');
        file_put_contents($path, BpjsTkLanjutanExport::build($rows));
        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function rowValues(Worksheet $ws, int $row): array
    {
        return array_map(fn ($col) => $ws->getCell("$col$row")->getValue(), range('A', 'J'));
    }
}
