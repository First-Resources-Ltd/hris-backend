<?php

namespace App\Support;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

## Builds the BPJS TK "tenaga kerja baru" upload workbook from resources/templates/template_tk_baru.xlsx.
## The template keeps the BPJS layout (three sheets, widths, formats), so only values are written here:
##   data_tk_baru from row 2. Row 2 of the BPJS file holds hint text ("opsional", "isi 2999" ...): it is emptied first, so no hint is uploaded.
##   "Petunjuk Pengisian" and "Lokasi Pekerjaan" (the BPJS location codes) are left as they are.
## Every value is written as text: the identity number keeps its leading zeros and dates stay in the dd-mm-yyyy format BPJS asks for.
## The UPAH sum is BpjsTkLanjutanExport::wage(), the same formula as the lanjutan file.
class BpjsTkBaruExport
{
    ## Columns that carry the same value for everyone, from the hints of the BPJS example row.
    private const MASA_LAKU_IDENTITAS = '31-12-2999'; // "isi 2999"
    private const SURAT_MENYURAT_KE = 'E';            // E = email
    private const GOLONGAN_DARAH = 'O';               // not stored in the HR database, so the BPJS example value
    private const KODE_POS = '00000';                 // the HR database has no postal code

    ## Last column of the template (AD). The optional columns (GELAR, phones, EMAIL) stay empty.
    private const COLUMNS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z', 'AA', 'AB', 'AC', 'AD'];

    /**
     * @param  array<int, array{no_pegawai: string, nama: string, tempat_lahir: string, tgl_lahir: string, nama_ibu: string, jenis_identitas: string, nomor_identitas: string, jenis_kelamin: string, status_kawin: string, npwp: string, kode_negara: string, upah: int, alamat: string, lokasi_pekerjaan: string, status_pegawai: string, tgl_awal_bekerja: string, tgl_akhir_kontrak: ?string}>  $rows  dates as Y-m-d
     * @return string the xlsx file content
     */
    public static function build(array $rows): string
    {
        $spreadsheet = IOFactory::load(resource_path('templates/template_tk_baru.xlsx'));

        $data = $spreadsheet->getSheetByName('data_tk_baru');
        foreach (self::COLUMNS as $col) {
            $data->setCellValue($col . '2', null);
        }

        foreach (array_values($rows) as $i => $row) {
            $r = $i + 2;
            self::text($data, "A$r", $row['no_pegawai']);
            self::text($data, "B$r", $row['nama']);
            self::text($data, "K$r", $row['tempat_lahir']);
            self::text($data, "L$r", self::date($row['tgl_lahir']));
            self::text($data, "M$r", $row['nama_ibu']);
            self::text($data, "N$r", $row['jenis_identitas']);
            self::text($data, "O$r", $row['nomor_identitas']);
            self::text($data, "P$r", self::MASA_LAKU_IDENTITAS);
            self::text($data, "Q$r", $row['jenis_kelamin']);
            self::text($data, "R$r", self::SURAT_MENYURAT_KE);
            self::text($data, "S$r", self::date($row['tgl_awal_bekerja']));
            self::text($data, "T$r", $row['status_kawin']);
            self::text($data, "U$r", self::GOLONGAN_DARAH);
            self::text($data, "V$r", $row['npwp']);
            self::text($data, "W$r", $row['kode_negara']);
            self::text($data, "X$r", (string) $row['upah']);
            self::text($data, "Y$r", $row['alamat']);
            self::text($data, "Z$r", self::KODE_POS);
            self::text($data, "AA$r", $row['lokasi_pekerjaan']);
            self::text($data, "AB$r", $row['status_pegawai']);
            self::text($data, "AC$r", self::date($row['tgl_awal_bekerja']));
            self::text($data, "AD$r", self::date($row['tgl_akhir_kontrak']));
        }

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');
        $spreadsheet->disconnectWorksheets();

        return (string) ob_get_clean();
    }

    ## Empty values are left out, so the cell stays empty like in the BPJS example.
    private static function text(Worksheet $sheet, string $cell, ?string $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_STRING);
    }

    private static function date(?string $value): ?string
    {
        return $value === null || $value === '' ? null : Carbon::parse($value)->format('d-m-Y');
    }
}
