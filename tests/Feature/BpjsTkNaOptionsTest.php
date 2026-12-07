<?php

namespace Tests\Feature;

use App\Http\Controllers\HrMasterController;
use Illuminate\Http\Request;
use RuntimeException;
use Tests\TestCase;

/**
 * GET bpjs_tk_na_options against the dev database. Read only: it needs the rows seeded by
 * docs/sql/2026-11-19-mst-terminasi-bpjs-map.sql and writes nothing.
 */
class BpjsTkNaOptionsTest extends TestCase
{
    public function test_returns_the_ten_bpjs_codes_in_numeric_order(): void
    {
        $out = $this->fetchOptions();

        $this->assertTrue($out['success']);
        $this->assertSame(['A1', 'A2', 'A3', 'A4', 'A5', 'A6', 'A7', 'A8', 'A9', 'A10'], array_column($out['data'], 'kode_na'));
    }

    public function test_each_option_carries_the_bpjs_text_and_its_local_kodes(): void
    {
        $byCode = array_column($this->fetchOptions()['data'], null, 'kode_na');

        $this->assertSame('Meninggal Dunia', $byCode['A6']['sebab_na']);
        $this->assertSame(['DEATH'], $byCode['A6']['kode_terminasi']);
        $this->assertEqualsCanonicalizing(['DEM', 'PASS'], $byCode['A7']['kode_terminasi']);
        $this->assertEqualsCanonicalizing(['PHK', 'INDIS', 'PROB', 'CRIMI', 'FAIL'], $byCode['A2']['kode_terminasi']);
    }

    public function test_codes_without_a_local_kode_have_an_empty_list(): void
    {
        $byCode = array_column($this->fetchOptions()['data'], null, 'kode_na');

        foreach (['A8', 'A9', 'A10'] as $kodeNa) {
            $this->assertSame([], $byCode[$kodeNa]['kode_terminasi'], $kodeNa);
        }
    }

    private function fetchOptions(): array
    {
        $controller = new class extends HrMasterController {
            public function jsonTrue(mixed $param = false): never { throw new BpjsTkNaSentResponse(['success' => true] + (array) $param); }
            public function jsonFalse(mixed $param = false, mixed $code = false): never { throw new BpjsTkNaSentResponse(['success' => false, 'message' => is_array($param) ? ($param['message'] ?? '') : $param]); }
        };
        try {
            $controller->get_bpjs_tk_na_options(new Request());
        } catch (BpjsTkNaSentResponse $sent) {
            $out = $sent->payload;
            if (isset($out['data'])) {
                $out['data'] = json_decode(json_encode($out['data']), true);
            }

            return $out;
        }
        $this->fail('get_bpjs_tk_na_options() sent no response');
    }
}

class BpjsTkNaSentResponse extends RuntimeException
{
    public function __construct(public array $payload)
    {
        parent::__construct('response sent');
    }
}
