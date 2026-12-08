<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use App\Services\Hris\PolicyService;
use Illuminate\Support\Facades\DB;

/** All people and amounts in these tests are fictional. */
class PolicyTest extends HrisTestCase
{
    public function test_policies_are_checked_versioned_and_only_for_the_right_menu(): void
    {
        $db = DB::connection('hris');
        foreach (['/komponen_gaji' => 'I31', '/pph_template' => 'PPh Gross'] as $c => $k) {
            $db->table('master_records')->insert(['collection' => $c, 'record_key' => $k, 'name' => $k, 'status' => 'Active', 'data' => '{}', 'created_at' => HrisTime::now()]);
        }
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $put = fn (string $key, int $version, array $data) => $this->api('PUT', "policies/$key", ['version' => $version, 'data' => $data]);
        $this->assertSame([], $this->api('GET', 'policies')->assertOk()->json('data'));
        $put('pay', 0, ['cutoff' => '21', 'prorate' => 'Working days', 'tp_code' => 'I31'])->assertOk()->assertJsonPath('data.version', 1)->assertJsonPath('data.data.cutoff', 21);
        $this->assertSame('Working days', app(PolicyService::class)->value('pay', 'prorate'));
        $put('pay', 0, ['cutoff' => 5])->assertStatus(409);
        $put('pay', 1, ['cutoff' => 5])->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.data.prorate', 'Working days');
        $number = ['fmt' => 'SK/{YYYY}/', 'dig' => 5, 'reset' => 'Never'];
        foreach ([['cutoff' => 32], ['cutoff' => 'x'], ['cutoff' => [1]], ['prorate' => 'Other'], ['tp_code' => 'ZZZ'], ['other' => 1], ['num' => 'x'], ['num' => ['xx' => $number]],
            ['num' => ['sk' => ['fmt' => '<b>'] + $number]], ['num' => ['sk' => ['dig' => 99] + $number]], ['num' => ['sk' => ['more' => 1] + $number]]] as $bad) {
            $put('pay', 2, $bad)->assertStatus(422);
        }
        $put('pay', 2, ['num' => ['sk' => $number]])->assertOk();
        $this->assertSame(5, app(PolicyService::class)->numbering('pay', 'sk')['dig']);
        $put('pph', 0, ['def' => 'Not there'])->assertStatus(422);
        $put('pph', 0, ['def' => 'PPh Gross'])->assertOk();
        $put('sec', 0, ['min' => 1])->assertStatus(404);
        $this->assertSame(4, $this->audit('Edit', 'Success'));

        $this->account('view1', $this->group('VW', 'Ordinary', ['/policy_payroll' => []]));
        $this->signIn('view1')->assertOk();
        $this->assertCount(2, $this->api('GET', 'policies')->assertOk()->json('data'));
        $put('pay', 3, ['cutoff' => 5])->assertStatus(403);
        $put('loan', 0, ['multi' => 'No'])->assertStatus(403);
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }

    public function test_the_next_number_preview_reads_the_counters_without_taking_a_number(): void
    {
        $this->account('view2', $this->group('VW2', 'Ordinary', ['/policy_personnel' => []]));
        $this->signIn('view2')->assertOk();
        $this->assertSame([], $this->api('GET', 'policies/numbers')->assertOk()->json('data'));
        $policy = app(PolicyService::class);
        $db = DB::connection('hris');
        $take = fn (string $setting, string $type) => $db->transaction(fn () => $policy->nextNumber('emp', $setting, $type, '2026-12-08'));
        $this->assertSame('PCN/2026/0001', $take('pcn', '/employee_movement'));
        $this->assertSame('PCN/2026/0002', $take('pcn', '/employee_movement'));
        $db->transaction(fn () => $policy->next('emp', 'empid', '2026-12-08', fn () => false));
        $read = fn () => $this->api('GET', 'policies/numbers')->assertOk()->json('data');
        $this->assertSame(['emp' => ['empid' => ['all' => 1], 'pcn' => ['2026' => 2]]], $read());
        // reading is not taking: the counters stay
        $this->assertSame(['emp' => ['empid' => ['all' => 1], 'pcn' => ['2026' => 2]]], $read());
    }
}
