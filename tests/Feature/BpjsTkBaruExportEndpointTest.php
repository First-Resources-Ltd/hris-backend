<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeeController;
use App\Models\BiodataModel;
use App\Models\NegaraBpjsMapModel;
use App\Models\TrnKartuTandaPengenalModel;
use App\Models\TrnKeluargaModel;
use App\Models\TrnNPPBPJSTKModel;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Tests\TestCase;

/**
 * POST export_bpjs_tk_baru against the dev database. Read only: it picks existing employees and writes nothing.
 * Needs docs/sql/2026-11-19-mst-negara-bpjs-map.sql to have been run.
 */
class BpjsTkBaruExportEndpointTest extends TestCase
{
    /** @var array<string, array>|null results of the endpoint per nik of every employee with a BPJS TK plan, filled once */
    private static ?array $byNik = null;

    public function test_a_complete_employee_gets_a_row_with_the_values_from_their_own_records(): void
    {
        $nik = $this->nikThatPasses();

        $out = $this->export([$nik]);

        $this->assertTrue($out['success'], $out['message'] ?? '');
        $this->assertMatchesRegularExpression('/^template_tk_baru_\d{14}\.xlsx$/', $out['filename']);
        $row = $this->dataRow($this->workbook($out['file']), 2);
        $bio = BiodataModel::find($nik);

        $this->assertSame($nik, $row[0]);
        $this->assertSame($bio->nama, $row[1]);
        $this->assertSame(trim($bio->tempat_lahir), $row[10]);
        $this->assertSame(TrnKeluargaModel::where('nik', $nik)->where('relasi', 'Ibu')->orderBy('id')->value('nama_keluarga'), $row[12]);
        $this->assertContains($row[13], ['KTP', 'PASSPORT']);
        $this->assertSame($bio->jenis_kelamin, $row[16]);
        $this->assertSame($row[18], $row[28], 'TANGGAL_KEPESERTAAN is the same date as TGL_AWAL_BEKERJA');
        $this->assertContains($row[19], ['Y', 'T']);
        $this->assertSame(NegaraBpjsMapModel::where('kode_negara', $bio->kewarganegaraan)->value('kode_bpjs'), $row[22]);
        $this->assertContains($row[27], ['Y', 'T']);
        $this->assertSame($row[27] === 'Y', $row[29] !== null, 'TGL_AKHIR_KONTRAK is filled for Y and only for Y');
    }

    public function test_identity_is_the_ktp_and_a_passport_only_replaces_a_missing_ktp(): void
    {
        $checked = 0;
        foreach (array_keys(array_filter($this->results(), fn ($r) => $r['success'])) as $nik) {
            $nik = (string) $nik;
            $ktp = TrnKartuTandaPengenalModel::where('nik', $nik)->where('tipe_kartu', 'KTP')->orderByDesc('id')->value('nomor_kartu');
            $row = $this->dataRow($this->workbook($this->export([$nik])['file']), 2);

            $this->assertSame($ktp ? 'KTP' : 'PASSPORT', $row[13], $nik);
            if ($ktp) {
                $this->assertSame($ktp, $row[14], $nik);
            }
            $checked++;
        }
        $checked > 0 ?: $this->markTestSkipped('No employee passes the export in the dev database');
    }

    public function test_marital_status_maps_to_y_or_t(): void
    {
        $expected = ['SP001' => 'Y', 'SP002' => 'T', 'SP003' => 'Y', 'SP004' => 'Y'];
        $checked = 0;
        foreach (array_keys(array_filter($this->results(), fn ($r) => $r['success'])) as $nik) {
            $nik = (string) $nik;
            $row = $this->dataRow($this->workbook($this->export([$nik])['file']), 2);

            $this->assertSame($expected[BiodataModel::find($nik)->kode_status_pernikahan], $row[19], $nik);
            $checked++;
        }
        $checked > 0 ?: $this->markTestSkipped('No employee passes the export in the dev database');
    }

    public function test_the_file_has_the_three_sheets(): void
    {
        $wb = $this->workbook($this->export([$this->nikThatPasses()])['file']);

        $this->assertSame(['Petunjuk Pengisian', 'data_tk_baru', 'Lokasi Pekerjaan'], $wb->getSheetNames());
    }

    public function test_a_country_without_a_bpjs_code_is_refused_with_the_country_in_the_message(): void
    {
        $errors = $this->errorsLike('/^\S+: country \S+ has no BPJS country code \(map it in mst_negara_bpjs_map\)$/');

        $errors !== [] ?: $this->markTestSkipped('Every employee in the dev database has a nationality with a BPJS country code');
        $this->assertNotEmpty($errors);
    }

    public function test_employee_without_mother_is_refused(): void
    {
        $errors = $this->errorsLike('/^\S+: no mother\'s name \(trn_keluarga relasi Ibu\)$/');

        $errors !== [] ?: $this->markTestSkipped('Every employee with a BPJS TK plan has a mother in trn_keluarga');
        $this->assertNotEmpty($errors);
    }

    public function test_employee_without_ktp_and_passport_is_refused(): void
    {
        $nik = TrnNPPBPJSTKModel::whereNotIn('nik', TrnKartuTandaPengenalModel::whereIn('tipe_kartu', ['KTP', 'Paspor'])->select('nik'))->orderBy('nik')->value('nik');
        if ($nik === null) {
            $this->markTestSkipped('Every employee with a BPJS TK plan has a KTP or passport');
        }

        $this->assertContains("$nik: no KTP or passport number", $this->export([$nik])['errors']);
    }

    public function test_unknown_nik_empty_list_and_duplicates(): void
    {
        $nik = $this->nikThatPasses();

        $this->assertSame('data is required', $this->exportRaw([])['message']);
        $this->assertSame(['ZZ_NO_NIK: employee not found'], $this->export(['ZZ_NO_NIK'])['errors']);
        $this->assertSame(["$nik: listed more than once"], $this->export([$nik, $nik])['errors']);
        $this->assertSame(['nik is required'], $this->exportRaw([['kode' => 'x']])['errors']);
    }

    public function test_every_problem_is_listed_and_the_message_counts_the_rest(): void
    {
        $out = $this->export(['ZZ_ONE', 'ZZ_TWO']);

        $this->assertSame(['ZZ_ONE: employee not found', 'ZZ_TWO: employee not found'], $out['errors']);
        $this->assertSame('ZZ_ONE: employee not found (and 1 more)', $out['message']);
        $this->assertArrayNotHasKey('file', $out);
    }

    /** One bad employee stops the whole file: nothing is built for the good ones either. */
    public function test_one_bad_employee_stops_the_whole_file(): void
    {
        $out = $this->export([$this->nikThatPasses(), 'ZZ_NO_NIK']);

        $this->assertFalse($out['success']);
        $this->assertArrayNotHasKey('file', $out);
    }

    private function nikThatPasses(): string
    {
        foreach ($this->results() as $nik => $result) {
            if ($result['success']) {
                return (string) $nik;
            }
        }
        $this->markTestSkipped('No employee passes the export in the dev database');
    }

    /** @return list<string> every error text of the employees that fail, matching the pattern */
    private function errorsLike(string $pattern): array
    {
        $found = [];
        foreach ($this->results() as $result) {
            foreach ($result['errors'] ?? [] as $error) {
                if (preg_match($pattern, $error)) {
                    $found[] = $error;
                }
            }
        }

        return $found;
    }

    /** @return array<string, array> the endpoint's answer for each employee with a BPJS TK plan, one nik at a time */
    private function results(): array
    {
        if (self::$byNik === null) {
            self::$byNik = [];
            foreach (TrnNPPBPJSTKModel::distinct()->orderBy('nik')->pluck('nik') as $nik) {
                $out = $this->export([(string) $nik]);
                unset($out['file']); // each file is large and the callers only need success and errors
                self::$byNik[(string) $nik] = $out;
            }
        }

        return self::$byNik;
    }

    private function workbook(string $base64): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'tkbaru');
        file_put_contents($path, base64_decode($base64, true));
        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function dataRow(Spreadsheet $wb, int $row): array
    {
        $ws = $wb->getSheetByName('data_tk_baru');
        $cols = array_merge(range('A', 'Z'), ['AA', 'AB', 'AC', 'AD']);

        return array_map(fn ($col) => $ws->getCell("$col$row")->getValue(), $cols);
    }

    /** @param list<string> $niks */
    private function export(array $niks): array
    {
        return $this->exportRaw(array_map(fn ($nik) => ['nik' => $nik], $niks));
    }

    private function exportRaw(array $data): array
    {
        $controller = new class extends EmployeeController {
            public function jsonTrue($param = false) { throw new BpjsTkBaruEndpointResponse(['success' => true] + (array) $param); }
            public function jsonFalse($param = false, $code = false) { throw new BpjsTkBaruEndpointResponse(['success' => false] + (is_array($param) ? $param : ['message' => $param])); }
        };
        try {
            $controller->export_bpjs_tk_baru(new Request(['data' => $data]));
        } catch (BpjsTkBaruEndpointResponse $sent) {
            return $sent->payload;
        }
        $this->fail('export_bpjs_tk_baru() sent no response');
    }
}

class BpjsTkBaruEndpointResponse extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
