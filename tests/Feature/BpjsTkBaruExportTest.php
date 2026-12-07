<?php

namespace Tests\Feature;

use App\Support\BpjsTkBaruExport;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Tests\TestCase;

/**
 * The workbook builder only: no database. It checks the BPJS layout from template_tk_baru.xlsx survives, the hint row is gone
 * and the values land in the right cells.
 */
class BpjsTkBaruExportTest extends TestCase
{
    private const ROW = [
        'no_pegawai' => '9900000002', 'nama' => 'Budi', 'tempat_lahir' => 'Bandung', 'tgl_lahir' => '1992-12-31', 'nama_ibu' => 'Siti',
        'jenis_identitas' => 'KTP', 'nomor_identitas' => '0123456789012345', 'jenis_kelamin' => 'L', 'status_kawin' => 'Y',
        'npwp' => '0123456789012345', 'kode_negara' => 'ID', 'upah' => 15000000, 'alamat' => 'Jl. Merdeka 1',
        'lokasi_pekerjaan' => '3273', 'status_pegawai' => 'Y', 'tgl_awal_bekerja' => '2026-01-01', 'tgl_akhir_kontrak' => '2026-12-31',
    ];

    public function test_has_the_three_bpjs_sheets_in_order_and_the_location_list(): void
    {
        $wb = $this->build([]);

        $this->assertSame(['Petunjuk Pengisian', 'data_tk_baru', 'Lokasi Pekerjaan'], $wb->getSheetNames());
        $lokasi = $wb->getSheetByName('Lokasi Pekerjaan');
        $this->assertSame(['NAMA', 'KODE_LOKASI'], [$lokasi->getCell('A1')->getValue(), $lokasi->getCell('B1')->getValue()]);
        $this->assertSame(515, $lokasi->getHighestRow());
    }

    public function test_keeps_the_30_headers_and_empties_the_hint_row(): void
    {
        $ws = $this->build([])->getSheetByName('data_tk_baru');

        $this->assertSame(
            ['NO_PEGAWAI', 'NAMA_LENGKAP', 'GELAR', 'TELEPON_AREA_RUMAH', 'TELEPON_RUMAH', 'TELEPON_AREA_KANTOR', 'TELEPON_KANTOR', 'TELEPON_EXT_KANTOR', 'HP', 'EMAIL',
                'TEMPAT_LAHIR', 'TANGGAL_LAHIR', 'NAMA_IBU_KANDUNG', 'JENIS_IDENTITAS', 'NOMOR_IDENTITAS', 'MASA_LAKU_IDENTITAS', 'JENIS_KELAMIN', 'SURAT_MENYURAT_KE',
                'TANGGAL_KEPESERTAAN', 'STATUS_KAWIN', 'GOLONGAN_DARAH', 'NPWP', 'KODE_NEGARA', 'UPAH', 'ALAMAT', 'KODE_POS', 'LOKASI_PEKERJAAN', 'STATUS_PEGAWAI',
                'TGL_AWAL_BEKERJA', 'TGL_AKHIR_KONTRAK'],
            $this->rowValues($ws, 1)
        );
        $this->assertSame(array_fill(0, 30, null), $this->rowValues($ws, 2), 'the "opsional" / "isi 2999" hints must not be uploaded');
    }

    public function test_writes_the_employee_values_and_the_constants_from_row_2(): void
    {
        $ws = $this->build([self::ROW])->getSheetByName('data_tk_baru');

        $this->assertSame(
            ['9900000002', 'Budi', null, null, null, null, null, null, null, null,
                'Bandung', '31-12-1992', 'Siti', 'KTP', '0123456789012345', '31-12-2999', 'L', 'E',
                '01-01-2026', 'Y', 'O', '0123456789012345', 'ID', '15000000', 'Jl. Merdeka 1', '00000', '3273', 'Y',
                '01-01-2026', '31-12-2026'],
            $this->rowValues($ws, 2)
        );
        $this->assertNull($ws->getCell('A3')->getValue());
    }

    public function test_one_row_per_employee_and_no_contract_end_for_a_permanent_one(): void
    {
        $ws = $this->build([self::ROW, ['no_pegawai' => '9800000002', 'status_pegawai' => 'T', 'tgl_akhir_kontrak' => null] + self::ROW])->getSheetByName('data_tk_baru');

        $this->assertSame('9800000002', $ws->getCell('A3')->getValue());
        $this->assertSame('T', $ws->getCell('AB3')->getValue());
        $this->assertNull($ws->getCell('AD3')->getValue());
        $this->assertNull($ws->getCell('A4')->getValue());
    }

    public function test_identity_number_with_a_leading_zero_stays_text(): void
    {
        $cell = $this->build([['nomor_identitas' => '0123456789012345'] + self::ROW])->getSheetByName('data_tk_baru')->getCell('O2');

        $this->assertSame('0123456789012345', $cell->getValue());
        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
    }

    private function build(array $rows): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'tkbaru');
        file_put_contents($path, BpjsTkBaruExport::build($rows));
        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function rowValues(Worksheet $ws, int $row): array
    {
        $cols = array_merge(range('A', 'Z'), ['AA', 'AB', 'AC', 'AD']);

        return array_map(fn ($col) => $ws->getCell("$col$row")->getValue(), $cols);
    }
}
