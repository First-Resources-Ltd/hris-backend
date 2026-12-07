<?php

namespace Tests\Feature;

use App\Http\Controllers\HrMasterController;
use App\Models\TrnBankPerusahaanModel;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

/**
 * GET bank_perusahaan against the dev database. Read only: it uses accounts that already exist and writes nothing.
 */
class BankPerusahaanLookupTest extends TestCase
{
    public function test_without_text_returns_every_account(): void
    {
        $out = $this->lookup(['text' => '  ']);

        $this->assertTrue($out['success']);
        $this->assertSame(TrnBankPerusahaanModel::orderBy('id')->pluck('id')->all(), array_column($out['data'], 'id'));
    }

    public function test_non_string_text_is_ignored(): void
    {
        $out = $this->lookup(['text' => ['A', 'B']]);

        $this->assertTrue($out['success']);
        $this->assertCount(TrnBankPerusahaanModel::count(), $out['data']);
    }

    public function test_text_finds_accounts_by_part_of_the_company_name(): void
    {
        $akun = $this->accountWithCompany();
        /** @var string $nama */
        $nama = $akun->perusahaan->nama;
        $part = strtolower(trim(str_ireplace('PT.', '', $nama)));

        $out = $this->lookup(['text' => $part]);

        $this->assertTrue($out['success']);
        $this->assertContains($akun->id, array_column($out['data'], 'id'));
        foreach ($out['data'] as $row) {
            $this->assertTrue(
                stripos((string) $row['nama_perusahaan'], $part) !== false || stripos((string) $row['kode_perusahaan'], $part) !== false
                || stripos((string) $row['nomor_akun'], $part) !== false || stripos((string) $row['nama_akun'], $part) !== false,
                "Row {$row['id']} does not match '$part'"
            );
        }
    }

    public function test_text_finds_accounts_by_company_code(): void
    {
        $akun = $this->accountWithCompany();

        $out = $this->lookup(['text' => $akun->kode_perusahaan]);

        $this->assertContains($akun->id, array_column($out['data'], 'id'));
    }

    public function test_rows_carry_the_account_company_and_bank_name(): void
    {
        /** @var ?TrnBankPerusahaanModel $akun */
        $akun = TrnBankPerusahaanModel::with(['bank', 'perusahaan'])->whereHas('perusahaan')->whereNotNull('kode_bank')->orderBy('id')->first();
        if ($akun === null) {
            $this->markTestSkipped('No company bank account with a company and bank in the dev database');
        }

        $out = $this->lookup(['text' => $akun->nomor_akun]);
        $row = collect($out['data'])->firstWhere('id', $akun->id);

        $this->assertSame([
            'id' => $akun->id,
            'kode_perusahaan' => $akun->kode_perusahaan,
            'nama_perusahaan' => $akun->perusahaan?->nama,
            'kode_bank' => $akun->kode_bank,
            'nama_bank' => $akun->bank?->nama,
            'kode_tipe_bank' => $akun->kode_tipe_bank,
            'nomor_akun' => $akun->nomor_akun,
            'nama_akun' => $akun->nama_akun,
            'deskripsi' => $akun->deskripsi,
        ], $row);
    }

    public function test_kode_perusahaan_returns_only_that_company(): void
    {
        $akun = $this->accountWithCompany();

        $out = $this->lookup(['kode_perusahaan' => $akun->kode_perusahaan]);

        $this->assertContains($akun->id, array_column($out['data'], 'id'));
        $this->assertSame([$akun->kode_perusahaan], array_values(array_unique(array_column($out['data'], 'kode_perusahaan'))));
    }

    public function test_unknown_or_blank_kode_perusahaan(): void
    {
        $this->assertSame([], $this->lookup(['kode_perusahaan' => 'ZZ_NONE'])['data']);
        $this->assertCount(TrnBankPerusahaanModel::count(), $this->lookup(['kode_perusahaan' => ' '])['data']);
    }

    public function test_text_matching_nothing_gives_an_empty_list(): void
    {
        $out = $this->lookup(['text' => 'ZZ_NO_SUCH_COMPANY']);

        $this->assertTrue($out['success']);
        $this->assertSame([], $out['data']);
    }

    private function accountWithCompany(): TrnBankPerusahaanModel
    {
        /** @var ?TrnBankPerusahaanModel $akun */
        $akun = TrnBankPerusahaanModel::with('perusahaan')->whereHas('perusahaan')->orderBy('id')->first();
        if ($akun === null) {
            $this->markTestSkipped('No company bank account with a company in the dev database');
        }

        return $akun;
    }

    private function lookup(array $query): array
    {
        $controller = new class extends HrMasterController {
            public function jsonTrue(mixed $param = false): never { throw new BankPerusahaanSentResponse(['success' => true] + (array) $param); }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new BankPerusahaanSentResponse(['success' => false, 'message' => is_array($param) ? ($param['message'] ?? '') : $param]); }
        };
        try {
            $controller->get_bank_perusahaan(new Request($query));
        } catch (BankPerusahaanSentResponse $sent) {
            $out = $sent->payload;
            if (isset($out['data'])) {
                $out['data'] = json_decode(json_encode($out['data']), true);
            }

            return $out;
        }
        $this->fail('get_bank_perusahaan() sent no response');
    }
}

class BankPerusahaanSentResponse extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
