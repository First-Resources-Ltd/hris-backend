<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeeController;
use App\Models\BiodataModel;
use App\Models\TerminasiBpjsMapModel;
use App\Models\TrnBPJSTKModel;
use App\Models\TrnTerminasiModel;
use Illuminate\Http\Request;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use RuntimeException;
use Tests\TestCase;

/**
 * POST export_bpjs_tk_na against the dev database. Read only: it picks existing employees and writes nothing.
 */
class BpjsTkNaExportEndpointTest extends TestCase
{
    public function test_kode_na_comes_from_the_approved_termination_through_the_map(): void
    {
        $emp = $this->employeeWithApprovedTermination();

        $out = $this->export([['nik' => $emp['nik']]]);

        $this->assertTrue($out['success'], $out['message'] ?? '');
        $this->assertMatchesRegularExpression('/^template_tk_na_\d{14}\.xlsx$/', $out['filename']);
        $row = $this->dataRow($this->workbook($out['file']), 2);
        $this->assertSame([$emp['kpj'], $emp['nama'], $emp['tgl_lahir'], $emp['kode_na']], array_slice($row, 0, 4));
        $this->assertNull($row[4]);
    }

    public function test_the_file_has_the_three_sheets_and_all_ten_codes(): void
    {
        $emp = $this->employeeWithApprovedTermination();

        $wb = $this->workbook($this->export([['nik' => $emp['nik']]])['file']);

        $this->assertSame(['Petunjuk Pengisian', 'data_tk_na', 'SEBAB NA'], $wb->getSheetNames());
        $na = $wb->getSheetByName('SEBAB NA');
        $this->assertSame(['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7', 'A8', 'A9', 'A10'], array_map(fn ($r) => $na->getCell("A$r")->getValue(), range(2, 11)));
        $this->assertSame('Meninggal Dunia', $na->getCell('B7')->getValue());
    }

    public function test_a_sent_kode_na_overrides_the_termination(): void
    {
        $emp = $this->employeeWithApprovedTermination();
        $override = $emp['kode_na'] === 'A8' ? 'A9' : 'A8';

        $out = $this->export([['nik' => $emp['nik'], 'kode_na' => $override, 'keterangan' => 'catatan']]);

        $row = $this->dataRow($this->workbook($out['file']), 2);
        $this->assertSame($override, $row[3]);
        $this->assertSame('catatan', $row[5]);
    }

    public function test_a6_needs_tgl_kejadian_and_writes_it_as_dd_mm_yyyy(): void
    {
        $emp = $this->employeeWithApprovedTermination();

        $refused = $this->export([['nik' => $emp['nik'], 'kode_na' => 'A6']]);
        $this->assertFalse($refused['success']);
        $this->assertSame(["{$emp['nik']}: tgl_kejadian is required for A6 (Meninggal Dunia)"], $refused['errors']);

        $out = $this->export([['nik' => $emp['nik'], 'kode_na' => 'A6', 'tgl_kejadian' => '2026-11-05']]);
        $row = $this->dataRow($this->workbook($out['file']), 2);
        $this->assertSame(['A6', '05-11-2026'], [$row[3], $row[4]]);
    }

    public function test_bad_tgl_kejadian_and_unknown_code_are_refused(): void
    {
        $emp = $this->employeeWithApprovedTermination();

        $this->assertSame(["{$emp['nik']}: tgl_kejadian must be Y-m-d"], $this->export([['nik' => $emp['nik'], 'kode_na' => 'A1', 'tgl_kejadian' => '05-11-2026']])['errors']);
        $this->assertSame(["{$emp['nik']}: unknown BPJS NA code A11"], $this->export([['nik' => $emp['nik'], 'kode_na' => 'A11']])['errors']);
    }

    public function test_employee_without_kpj_is_refused(): void
    {
        $nik = BiodataModel::whereNotIn('nik', TrnBPJSTKModel::select('nik'))->orderBy('nik')->value('nik');
        if ($nik === null) {
            $this->markTestSkipped('Every employee in the dev database has a KPJ');
        }

        $out = $this->export([['nik' => $nik, 'kode_na' => 'A1']]);

        $this->assertFalse($out['success']);
        $this->assertContains("$nik: no BPJS TK number (KPJ)", $out['errors']);
    }

    public function test_employee_without_approved_termination_needs_a_kode_na(): void
    {
        $nik = TrnBPJSTKModel::whereNotIn('nik', $this->approvedTerminationNiks())->orderBy('nik')->value('nik');
        if ($nik === null) {
            $this->markTestSkipped('Every employee with a KPJ has an approved termination');
        }

        $out = $this->export([['nik' => $nik]]);

        $this->assertSame(["$nik: no approved termination, send kode_na"], $out['errors']);
    }

    public function test_unknown_nik_empty_list_and_duplicates(): void
    {
        $emp = $this->employeeWithApprovedTermination();

        $this->assertSame('data is required', $this->export([])['message']);
        $this->assertSame(['ZZ_NO_NIK: employee not found'], $this->export([['nik' => 'ZZ_NO_NIK', 'kode_na' => 'A1']])['errors']);
        $this->assertSame(["{$emp['nik']}: listed more than once"], $this->export([['nik' => $emp['nik']], ['nik' => $emp['nik']]])['errors']);
        $this->assertSame(['nik is required'], $this->export([['kode_na' => 'A1']])['errors']);
    }

    public function test_every_problem_is_listed_and_the_message_counts_the_rest(): void
    {
        $out = $this->export([['nik' => 'ZZ_ONE', 'kode_na' => 'A1'], ['nik' => 'ZZ_TWO', 'kode_na' => 'A1']]);

        $this->assertSame(['ZZ_ONE: employee not found', 'ZZ_TWO: employee not found'], $out['errors']);
        $this->assertSame('ZZ_ONE: employee not found (and 1 more)', $out['message']);
        $this->assertArrayNotHasKey('file', $out);
    }

    /** @return array{nik: string, nama: string, tgl_lahir: string, kpj: string, kode_na: string} dd-mm-yyyy birth date, as it appears in the sheet */
    private function employeeWithApprovedTermination(): array
    {
        $map = TerminasiBpjsMapModel::whereNotNull('kode_terminasi')->pluck('kode_na', 'kode_terminasi');
        $candidates = TrnTerminasiModel::whereNotNull('approved_at')->whereNull('canceled_at')->whereNull('rejected_at')
            ->whereIn('kode_terminasi', $map->keys())->whereIn('nik', TrnBPJSTKModel::select('nik'))
            ->groupBy('nik')->havingRaw('COUNT(*) = 1')->pluck('kode_terminasi', 'nik');

        foreach ($candidates as $nik => $kodeTerminasi) {
            /** @var ?BiodataModel $bio */
            $bio = BiodataModel::where('nik', $nik)->first();
            $lahir = $bio?->getRawOriginal('tanggal_lahir');
            // The termination must be the employee's only one in total, or "latest approved" could differ.
            if (! $lahir || $lahir === '0000-00-00' || TrnTerminasiModel::where('nik', $nik)->count() !== 1) {
                continue;
            }
            $kpj = TrnBPJSTKModel::where('nik', $nik)->orderByDesc('tanggal_membership')->orderByDesc('id')->value('nomor_member');

            return [
                'nik' => (string) $nik,
                'nama' => $bio->nama,
                'tgl_lahir' => date('d-m-Y', strtotime($lahir)),
                'kpj' => $kpj,
                'kode_na' => $map[$kodeTerminasi],
            ];
        }
        $this->markTestSkipped('No employee with one approved, mapped termination and a KPJ in the dev database');
    }

    private function approvedTerminationNiks(): array
    {
        return TrnTerminasiModel::whereNotNull('approved_at')->whereNull('canceled_at')->whereNull('rejected_at')->pluck('nik')->all();
    }

    private function workbook(string $base64): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'tkna');
        file_put_contents($path, base64_decode($base64, true));
        try {
            return IOFactory::load($path);
        } finally {
            unlink($path);
        }
    }

    private function dataRow(Spreadsheet $wb, int $row): array
    {
        $ws = $wb->getSheetByName('data_tk_na');

        return array_map(fn ($col) => $ws->getCell("$col$row")->getValue(), ['A', 'B', 'C', 'D', 'E', 'F']);
    }

    private function export(array $data): array
    {
        $controller = new class extends EmployeeController {
            public function jsonTrue($param = false) { throw new BpjsTkNaEndpointResponse(['success' => true] + (array) $param); }
            public function jsonFalse($param = false, $code = false) { throw new BpjsTkNaEndpointResponse(['success' => false] + (is_array($param) ? $param : ['message' => $param])); }
        };
        try {
            $controller->export_bpjs_tk_na(new Request(['data' => $data]));
        } catch (BpjsTkNaEndpointResponse $sent) {
            return $sent->payload;
        }
        $this->fail('export_bpjs_tk_na() sent no response');
    }
}

class BpjsTkNaEndpointResponse extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
