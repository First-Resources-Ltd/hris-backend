<?php

namespace App\Support;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

## Builds the BPJS TK "tenaga kerja lanjutan" upload workbook from resources/templates/template_tk_lanjutan.xlsx.
## The template keeps the BPJS layout (three sheets, widths, formats), so only values are written here:
##   data_tk_lanjutan from row 2. "Petunjuk Pengisian" and "Lokasi Pekerjaan" (the BPJS location codes) are left as they are.
## Every value is written as text: KPJ and KTP keep their leading zeros and dates stay in the dd-mm-yyyy format BPJS asks for.
class BpjsTkLanjutanExport
{
    /**
     * @param  array<int, array{nomor_identitas: string, kpj: string, no_pegawai: string, nama: string, tgl_lahir: ?string, upah: int, lokasi_pekerjaan: string, status_pegawai: string, tgl_awal_bekerja: string, tgl_akhir_kontrak: ?string}>  $rows  dates as Y-m-d
     * @return string the xlsx file content
     */
    public static function build(array $rows): string
    {
        $spreadsheet = IOFactory::load(resource_path('templates/template_tk_lanjutan.xlsx'));

        $data = $spreadsheet->getSheetByName('data_tk_lanjutan');
        foreach (array_values($rows) as $i => $row) {
            $r = $i + 2;
            self::text($data, "A$r", $row['nomor_identitas']);
            self::text($data, "B$r", $row['kpj']);
            self::text($data, "C$r", $row['no_pegawai']);
            self::text($data, "D$r", $row['nama']);
            self::text($data, "E$r", self::date($row['tgl_lahir']));
            self::text($data, "F$r", (string) $row['upah']);
            self::text($data, "G$r", $row['lokasi_pekerjaan']);
            self::text($data, "H$r", $row['status_pegawai']);
            self::text($data, "I$r", self::date($row['tgl_awal_bekerja']));
            self::text($data, "J$r", self::date($row['tgl_akhir_kontrak']));
        }

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');
        $spreadsheet->disconnectWorksheets();

        return (string) ob_get_clean();
    }

    ## The wage base of a BPJS TK formula such as "I01+I07-I19": the sum of the listed components, a "-" subtracts.
    ## A component the employee has no value for counts as 0, like the payroll does.
    ## @param  array<string, int|float>  $upahByKode  current upah per kode_komponen_gaji
    public static function wage(string $formula, array $upahByKode): int
    {
        preg_match_all('/([+-]?[^+-]+)/', $formula, $parts);

        $total = 0;
        foreach ($parts[0] as $part) {
            $part = trim($part);
            $sign = str_starts_with($part, '-') ? -1 : 1;
            $kode = trim(ltrim($part, '+-'));
            $total += $sign * ($upahByKode[$kode] ?? 0);
        }

        return (int) round($total);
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
