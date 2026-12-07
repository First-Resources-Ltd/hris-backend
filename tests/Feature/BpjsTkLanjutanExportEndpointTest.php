<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeeController;
use App\Models\KotaBpjsMapModel;
use App\Models\TrnBPJSTKModel;
use App\Models\TrnKartuTandaPengenalModel;
use App\Models\TrnNPPBPJSTKModel;
use App\Models\TrnRiwayatTipeKaryawanModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Tests\TestCase;

/**
 * POST export_bpjs_tk_lanjutan against the dev database. Read only: it picks existing employees and writes nothing.
 */
class BpjsTkLanjutanExportEndpointTest extends TestCase
{
    /** @var array<string, array>|null results of the endpoint per nik of every employee with a BPJS TK plan, filled once */
    private static ?array $byNik = null;

    public function test_a_complete_employee_gets_a_row_with_the_values_from_their_own_records(): void
    {
        $nik = $this->nikThatPasses();

        $out = $this->export([$nik]);

        $this->assertTrue($out['success'], $out['message'] ?? '');
        $this->assertMatchesRegularExpression('/^template_tk_lanjutan_\d{14}\.xlsx$/', $out['filename']);
        $row = $this->dataRow($this->workbook($out['file']), 2);

        $this->assertSame(TrnKartuTandaPengenalModel::where('nik', $nik)->where('tipe_kartu', 'KTP')->orderByDesc('id')->value('nomor_kartu'), $row[0]);
        $this->assertSame(TrnBPJSTKModel::where('nik', $nik)->orderByDesc('tanggal_membership')->orderByDesc('id')->value('nomor_member'), $row[1]);
        $this->assertSame($nik, $row[2]);
        $this->assertSame((string) $this->expectedWage($nik), $row[5]);
        $this->assertContains($row[6], KotaBpjsMapModel::whereNotNull('kode_kota')->pluck('kode_lokasi')->all());
        $this->assertContains($row[7], ['Y', 'T']);
        $this->assertMatchesRegularExpression('/^\d{2}-\d{2}-\d{4}$/', $row[8]);
        $this->assertSame($row[7] === 'Y', $row[9] !== null, 'TGL_AKHIR_KONTRAK is filled for Y and only for Y');
    }

    public function test_the_file_has_the_three_sheets(): void
    {
        $wb = $this->workbook($this->export([$this->nikThatPasses()])['file']);

        $this->assertSame(['Petunjuk Pengisian', 'data_tk_lanjutan', 'Lokasi Pekerjaan'], $wb->getSheetNames());
    }

    public function test_status_is_t_for_acting_and_probation_and_y_only_with_a_period(): void
    {
        $passing = array_keys(array_filter($this->results(), fn ($r) => $r['success']));
        $checked = 0;
        foreach ($passing as $nik) {
            $nik = (string) $nik; // numeric array keys come back as int
            $tipe =TrnRiwayatTipeKaryawanModel::with('tipe_karyawan')->where('nik', $nik)->where('tanggal_awal', '<=', date('Y-m-d'))
                ->orderByDesc('tanggal_awal')->orderByDesc('id')->first();
            $expected = $tipe->tipe_karyawan->bulan > 0 && ! in_array($tipe->kode_tipe_karyawan, ['ACT', 'PRB'], true) ? 'Y' : 'T';

            $this->assertSame($expected, $this->dataRow($this->workbook($this->export([$nik])['file']), 2)[7], "$nik ({$tipe->kode_tipe_karyawan})");
            $checked++;
        }
        $checked > 0 ?: $this->markTestSkipped('No employee passes the export in the dev database');
    }

    public function test_a_city_without_a_bpjs_code_is_refused_with_the_city_in_the_message(): void
    {
        $errors = $this->errorsLike('/^\S+: city \S+ has no BPJS location code \(map it in mst_kota_bpjs_map\)$/');

        $this->assertNotEmpty($errors, 'No employee in the dev database sits in a city without a BPJS code');
    }

    public function test_employee_without_kpj_is_refused(): void
    {
        $nik = TrnNPPBPJSTKModel::whereNotIn('nik', TrnBPJSTKModel::select('nik'))->orderBy('nik')->value('nik');
        if ($nik === null) {
            $this->markTestSkipped('Every employee with a BPJS TK plan has a KPJ');
        }

        $this->assertContains("$nik: no BPJS TK number (KPJ)", $this->export([$nik])['errors']);
    }

    public function test_employee_without_ktp_is_refused(): void
    {
        $nik = TrnNPPBPJSTKModel::whereNotIn('nik', TrnKartuTandaPengenalModel::where('tipe_kartu', 'KTP')->select('nik'))->orderBy('nik')->value('nik');
        if ($nik === null) {
            $this->markTestSkipped('Every employee with a BPJS TK plan has a KTP');
        }

        $this->assertContains("$nik: no KTP number", $this->export([$nik])['errors']);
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

    /** The wage by the rules, from raw tables: the formula of the plan and salary template, summed over the newest upah of each component. */
    private function expectedWage(string $nik): int
    {
        $today = date('Y-m-d');
        $plan = DB::table('u1043214_payroll_2026.trn_npp_tk')->where('nik', $nik)->where('tanggal_awal', '<=', $today)->orderByDesc('tanggal_awal')->orderByDesc('id')->first();
        $template = DB::table('u1043214_payroll_2026.trn_template_gaji')->where('nik', $nik)->where('tanggal_efektif', '<=', $today)->orderByDesc('tanggal_efektif')->orderByDesc('id')->first();
        $formula = DB::table('u1043214_payroll_2026.mst_bpjs_tk_formula')->where('kode_bpjs_tk', $plan->kode_bpjs)->where('kode_template_gaji', $template->kode_template_gaji)->value('formula');

        $total = 0;
        foreach (preg_split('/(?=[+-])/', str_replace(' ', '', $formula), -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $kode = ltrim($part, '+-');
            $upah = DB::table('u1043214_payroll_2026.trn_komponen_gaji')->where('id_trn_template_gaji', $template->id)->where('kode_komponen_gaji', $kode)
                ->where('tanggal_efektif', '<=', $today)->orderByDesc('tanggal_efektif')->orderByDesc('id')->value('upah') ?? 0;
            $total += str_starts_with($part, '-') ? -$upah : $upah;
        }

        return $total;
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
        $path = tempnam(sys_get_temp_dir(), 'tklanj');
        file_put_contents($path, base64_decode($base64, true));
        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function dataRow(Spreadsheet $wb, int $row): array
    {
        $ws = $wb->getSheetByName('data_tk_lanjutan');

        return array_map(fn ($col) => $ws->getCell("$col$row")->getValue(), range('A', 'J'));
    }

    /** @param list<string> $niks */
    private function export(array $niks): array
    {
        return $this->exportRaw(array_map(fn ($nik) => ['nik' => $nik], $niks));
    }

    private function exportRaw(array $data): array
    {
        $controller = new class extends EmployeeController {
            public function jsonTrue($param = false) { throw new BpjsTkLanjutanEndpointResponse(['success' => true] + (array) $param); }
            public function jsonFalse($param = false, $code = false) { throw new BpjsTkLanjutanEndpointResponse(['success' => false] + (is_array($param) ? $param : ['message' => $param])); }
        };
        try {
            $controller->export_bpjs_tk_lanjutan(new Request(['data' => $data]));
        } catch (BpjsTkLanjutanEndpointResponse $sent) {
            return $sent->payload;
        }
        $this->fail('export_bpjs_tk_lanjutan() sent no response');
    }
}

class BpjsTkLanjutanEndpointResponse extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
