<?php

namespace App\Support;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

## Builds the BPJS TK "tenaga kerja NA" upload workbook from resources/templates/template_tk_na.xlsx.
## The template keeps the BPJS layout (three sheets, widths, fills, merged cells), so only values are written here:
##   data_tk_na from row 2, SEBAB NA from row 2. "Petunjuk Pengisian" is left as it is.
## Every value is written as text: KPJ keeps its leading zeros and dates stay in the dd-mm-yyyy format BPJS asks for.
class BpjsTkNaExport
{
    /**
     * @param  array<int, array{kpj: string, nama: string, tgl_lahir: ?string, kode_na: string, tgl_kejadian: ?string, keterangan: ?string}>  $rows  dates as Y-m-d
     * @param  array<int, array{kode_na: string, sebab_na: string}>  $sebabNa  one entry per BPJS code
     * @return string the xlsx file content
     */
    public static function build(array $rows, array $sebabNa): string
    {
        $spreadsheet = IOFactory::load(resource_path('templates/template_tk_na.xlsx'));

        $data = $spreadsheet->getSheetByName('data_tk_na');
        foreach (array_values($rows) as $i => $row) {
            $r = $i + 2;
            self::text($data, "A$r", $row['kpj']);
            self::text($data, "B$r", $row['nama']);
            self::text($data, "C$r", self::date($row['tgl_lahir']));
            self::text($data, "D$r", $row['kode_na']);
            self::text($data, "E$r", self::date($row['tgl_kejadian']));
            self::text($data, "F$r", $row['keterangan']);
        }

        $na = $spreadsheet->getSheetByName('SEBAB NA');
        foreach (array_values($sebabNa) as $i => $option) {
            $r = $i + 2;
            self::text($na, "A$r", $option['kode_na']);
            self::text($na, "B$r", $option['sebab_na']);
        }

        ob_start();
        (new Xlsx($spreadsheet))->save('php://output');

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
