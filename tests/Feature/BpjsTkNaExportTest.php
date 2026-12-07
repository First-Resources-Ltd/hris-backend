<?php

namespace Tests\Feature;

use App\Support\BpjsTkNaExport;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/**
 * The workbook builder only: no database. It checks the BPJS layout from template_tk_na.xlsx survives and the values land in the right cells.
 */
class BpjsTkNaExportTest extends TestCase
{
    private const SEBAB_NA = [
        ['kode_na' => 'A1', 'sebab_na' => 'Mengundurkan Diri'],
        ['kode_na' => 'A6', 'sebab_na' => 'Meninggal Dunia'],
    ];

    public function test_has_the_three_bpjs_sheets_in_order(): void
    {
        $wb = $this->build([], self::SEBAB_NA);

        $this->assertSame(['Petunjuk Pengisian', 'data_tk_na', 'SEBAB NA'], $wb->getSheetNames());
    }

    public function test_writes_one_row_per_employee_from_row_2_with_dd_mm_yyyy_dates(): void
    {
        $wb = $this->build([
            ['kpj' => '06L30077674', 'nama' => 'Budi', 'tgl_lahir' => '1992-12-31', 'kode_na' => 'A6', 'tgl_kejadian' => '2026-11-05', 'keterangan' => 'wafat'],
            ['kpj' => '02315487693', 'nama' => 'Sari', 'tgl_lahir' => '1990-01-02', 'kode_na' => 'A1', 'tgl_kejadian' => null, 'keterangan' => null],
        ], self::SEBAB_NA);
        $ws = $wb->getSheetByName('data_tk_na');

        $this->assertSame(['KPJ', 'NAMA_LENGKAP', 'TGL_LAHIR', 'SEBAB_NA', 'TGL_KEJADIAN', 'KETERANGAN'], $this->rowValues($ws, 1));
        $this->assertSame(['06L30077674', 'Budi', '31-12-1992', 'A6', '05-11-2026', 'wafat'], $this->rowValues($ws, 2));
        $this->assertSame(['02315487693', 'Sari', '02-01-1990', 'A1', null, null], $this->rowValues($ws, 3));
        $this->assertNull($ws->getCell('A4')->getValue());
    }

    public function test_kpj_with_a_leading_zero_stays_text(): void
    {
        $wb = $this->build([
            ['kpj' => '02315487693', 'nama' => 'Sari', 'tgl_lahir' => '1990-01-02', 'kode_na' => 'A1', 'tgl_kejadian' => null, 'keterangan' => null],
        ], self::SEBAB_NA);
        $cell = $wb->getSheetByName('data_tk_na')->getCell('A2');

        $this->assertSame('02315487693', $cell->getValue());
        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType());
    }

    public function test_sebab_na_sheet_lists_the_given_codes(): void
    {
        $wb = $this->build([], self::SEBAB_NA);
        $ws = $wb->getSheetByName('SEBAB NA');

        $this->assertSame(['KODE_NA', 'SEBAB_NA'], $this->rowValues($ws, 1, 'B'));
        $this->assertSame(['A1', 'Mengundurkan Diri'], $this->rowValues($ws, 2, 'B'));
        $this->assertSame(['A6', 'Meninggal Dunia'], $this->rowValues($ws, 3, 'B'));
        $this->assertNull($ws->getCell('A4')->getValue());
    }

    public function test_petunjuk_sheet_is_left_as_the_bpjs_text(): void
    {
        $ws = $this->build([], self::SEBAB_NA)->getSheetByName('Petunjuk Pengisian');

        $this->assertSame('Langkah Penggunaan Sheet "Data Tenaga Kerja Nonaktif"', $ws->getCell('A3')->getValue());
        $this->assertSame('KPJ', $ws->getCell('A5')->getValue());
        $this->assertSame('* Untuk pengisian data tenaga kerja terdapat di sheet data_tk_na ', $ws->getCell('A13')->getValue());
        $this->assertEqualsCanonicalizing(['A3:B3', 'A12:B12', 'A13:B13'], array_values($ws->getMergeCells()));
    }

    public function test_bpjs_styling_and_widths_survive(): void
    {
        $wb = $this->build([], self::SEBAB_NA);
        $data = $wb->getSheetByName('data_tk_na');

        foreach (['A1', 'B1', 'C1', 'D1', 'E1'] as $cell) {
            $this->assertSame('FFFFFF00', $data->getStyle($cell)->getFill()->getStartColor()->getARGB(), "$cell is a required (yellow) column");
        }
        $this->assertSame('none', $data->getStyle('F1')->getFill()->getFillType(), 'KETERANGAN is optional, not yellow');
        $this->assertEqualsWithDelta(25, $data->getColumnDimension('B')->getWidth(), 0.01);
        $this->assertEqualsWithDelta(36.86, $data->getColumnDimension('D')->getWidth(), 0.01);

        $petunjuk = $wb->getSheetByName('Petunjuk Pengisian');
        $this->assertSame('FFAED6F1', $petunjuk->getStyle('A3')->getFill()->getStartColor()->getARGB());
        $this->assertEqualsWithDelta(80, $petunjuk->getColumnDimension('B')->getWidth(), 0.01);
    }

    private function build(array $rows, array $sebabNa): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'tkna');
        file_put_contents($path, BpjsTkNaExport::build($rows, $sebabNa));
        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function rowValues($ws, int $row, string $lastCol = 'F'): array
    {
        $values = [];
        foreach (range('A', $lastCol) as $col) {
            $values[] = $ws->getCell("$col$row")->getValue();
        }

        return $values;
    }
}
