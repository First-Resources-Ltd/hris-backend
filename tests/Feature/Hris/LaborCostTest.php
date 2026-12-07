<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use App\Services\Hris\LaborCost;
use App\Services\Hris\SalaryVault;
use Illuminate\Support\Facades\DB;

/** Labor Costing. All people, numbers and amounts in these tests are fictional. */
class LaborCostTest extends HrisTestCase
{
    private array $emp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection('hris');
        foreach (['cost_allocations', 'gl_mappings', 'cost_centers', 'gl_accounts'] as $t) {
            $db->table($t)->delete();
        }
        foreach (['I01' => 'Gaji Pokok', 'I13' => 'Tunjangan'] as $k => $g) {
            $db->table('master_records')->updateOrInsert(['collection' => '/komponen_gaji', 'record_key' => $k],
                ['name' => 'Item '.$k, 'status' => 'Active', 'data' => json_encode(['nama' => 'Item '.$k, 'iod' => 'Income', 'nama_grup_komponen_gaji' => $g]), 'created_at' => HrisTime::now()]);
        }
        foreach (['E1' => ['STF', 'D1'], 'E2' => ['NS', 'D2'], 'E3' => ['STF', 'D1']] as $no => [$type, $dept]) {
            $this->emp[$no] = $db->table('employees')->insertGetId(['employee_no' => $no, 'full_name' => 'Person '.$no, 'employment_status' => 'Active', 'company_code' => 'O01',
                'department_code' => $dept, 'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => $type, 'physical_location_code' => 'KP01', 'payroll_location_code' => 'KP01',
                'join_date' => '2025-01-01', 'created_at' => HrisTime::now()]);
        }
        $salary = $this->payrollRun('Salary');
        // the slip: I01 basic, comp, I59/D07 company BPJS Kesehatan, D03 JHT employee, D04 tax, I62 JHT company, I60 JP company
        $this->payrollResult($salary, 'E1', 'Posted', ['basic' => '10000000', 'comp' => [['I13', '1000000.5']], 'kesC' => '400000', 'pph' => '300000',
            'tk' => ['jhtE' => '200000', 'jhtC' => '370000']]);
        $this->payrollResult($salary, 'E2', 'Posted', ['basic' => '5000000', 'tk' => ['jpC' => '100000']]);
        $this->payrollResult($salary, 'E3', 'Processed', ['basic' => '1000000']);
        $this->payrollResult($this->payrollRun('THR'), 'E1', 'Posted', ['parts' => [['T01', '2000000']], 'pph' => '0']);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
    }

    private function payrollRun(string $type): int
    {
        return DB::connection('hris')->table('payroll_runs')->insertGetId(['type' => $type, 'code' => $type === 'THR' ? 'THR26' : '', 'period' => '2026-11', 'status' => 'Posted',
            'engine_version' => 'test', 'created_at' => HrisTime::now()]);
    }

    private function payrollResult(int $run, string $no, string $status, array $totals): void
    {
        $db = DB::connection('hris');
        $e = $this->emp[$no];
        $vault = app(SalaryVault::class);
        $id = $db->table('payroll_results')->insertGetId(['run_id' => $run, 'employee_id' => $e, 'status' => $status, 'company_code' => 'O01',
            'department_code' => $no === 'E2' ? 'D2' : 'D1', 'physical_location_code' => 'KP01', 'employee_type_code' => $no === 'E2' ? 'NS' : 'STF',
            'totals_encrypted' => $vault->seal(SalaryVault::purpose('payroll_results.totals', $e), json_encode($totals)), 'created_at' => HrisTime::now()]);
        // like a result imported from port 3100: only some lines are kept; the report reads the slip from the totals
        $db->table('payroll_result_lines')->insert(['result_id' => $id, 'line_no' => 1, 'item_code' => 'I01', 'kind' => 'Income',
            'amount_encrypted' => $vault->seal(SalaryVault::purpose('payroll_result_lines.amount', $e), '1')]);
    }

    private function setupMasters(): void
    {
        foreach ([['6100', 'Expense'], ['6105', 'Expense'], ['6110', 'Expense'], ['6200', 'Expense'], ['6210', 'Expense'], ['2100', 'Liability'], ['2110', 'Liability'], ['2120', 'Liability'], ['2130', 'Liability']] as [$c, $t]) {
            $this->api('POST', 'labor/accounts', ['code' => $c, 'name' => 'Account '.$c, 'type' => $t])->assertStatus(201);
        }
        foreach (['CC1', 'CC2', 'CC3'] as $c) {
            $this->api('POST', 'labor/cost-centers', ['code' => $c, 'name' => 'Center '.$c])->assertStatus(201);
        }
        $row = fn ($item, $d, $c, $type = '') => ['item_code' => $item, 'employee_type_code' => $type, 'debit_account' => $d, 'credit_account' => $c, 'in_journal' => true];
        $this->api('PUT', 'labor/mappings', ['rows' => [$row('I01', '6100', null), $row('I01', '6105', null, 'NS'), $row('I13', '6110', null), $row('I59', '6200', null), $row('D07', null, '2110'),
            $row('D03', null, '2120'), $row('D04', null, '2130'), $row('I62', '6210', '2120'), $row('I60', '6210', '2120'), $row('NET', null, '2100')]])->assertOk()->assertJsonPath('data.changed', 10);
        $this->api('POST', 'labor/allocations', ['rows' => [['employee_no' => 'E1', 'effective_from' => '2026-11-01', 'cost_center' => 'CC1', 'percent' => 60],
            ['employee_no' => 'E1', 'effective_from' => '2026-11-01', 'cost_center' => 'CC2', 'percent' => 40], ['employee_no' => 'E1', 'effective_from' => '2026-12-01', 'cost_center' => 'CC3', 'percent' => 100]]])
            ->assertOk()->assertJsonPath('data.added', 2);
    }

    public function test_cents_and_shares(): void
    {
        $this->assertSame(100000050, LaborCost::cents('1000000.5'));
        $this->assertSame(1235, LaborCost::cents('12.345'));
        $this->assertSame(-1200, LaborCost::cents('-12'));
        $this->assertSame('1000000.5', LaborCost::money(100000050));
        $this->assertSame('-0.05', LaborCost::money(-5));
        $this->assertSame([33, 33, 34], LaborCost::share(100, [33.33, 33.33, 33.34]));
        $this->assertSame(100, array_sum(LaborCost::share(100, [33.33, 33.33, 33.34])));
    }

    public function test_the_labor_cost_by_cost_center_department_and_type(): void
    {
        $this->setupMasters();
        $r = $this->api('GET', 'labor/report?period=2026-11')->assertOk()->json('data');
        $this->assertSame(['Gaji Pokok', 'Other', 'Tunjangan', 'BPJS Company'], $r['columns']);
        $rows = collect($r['rows'])->keyBy(fn ($x) => $x['code'].'|'.$x['source']);
        $this->assertSame(['CC1|Allocation', 'CC2|Allocation', 'D2|Department'], $rows->keys()->all());
        $this->assertSame(['Gaji Pokok' => '6000000', 'Other' => '1200000', 'Tunjangan' => '600000.3', 'BPJS Company' => '462000'], $rows['CC1|Allocation']['values']);
        $this->assertSame('8262000.3', $rows['CC1|Allocation']['total']);
        $this->assertSame('5508000.2', $rows['CC2|Allocation']['total']);
        $this->assertSame('5100000', $rows['D2|Department']['total']);
        $this->assertSame('Center CC1', $rows['CC1|Allocation']['name']);
        $this->assertSame('18870000.5', $r['total']['total']);
        $this->assertSame(3, $r['results']);

        // only the salary run; with the draft (Processed) result of E3
        $s = $this->api('GET', 'labor/report?period=2026-11&type=Salary&draft=1')->assertOk()->json('data');
        $this->assertSame('17870000.5', $s['total']['total']);
        $this->assertContains('D1', array_column($s['rows'], 'code'));
        // by department, paged
        $d = $this->api('GET', 'labor/report?period=2026-11&group=department&limit=1&page=2')->assertOk()->json('data');
        $this->assertSame(2, $d['count']);
        $this->assertSame(['D2'], array_column($d['rows'], 'code'));
        // the employees of one cost center
        $e = $this->api('GET', 'labor/report/employees?period=2026-11&code=CC1')->assertOk()->json('data.rows');
        $this->assertSame([['E1', 60, '8262000.3', '462000']], array_map(fn ($x) => [$x['employee_no'], $x['percent'], $x['total'], $x['bpjs']], $e));
        $this->api('GET', 'labor/report?period=2026-13')->assertStatus(422);
    }

    public function test_the_journal_balances_and_lists_what_is_not_mapped(): void
    {
        $this->setupMasters();
        $j = $this->api('GET', 'labor/journal?period=2026-11')->assertOk()->json('data');
        $this->assertTrue($j['balanced']);
        $this->assertSame('18870000.5', $j['debit']);
        $this->assertSame($j['debit'], $j['credit']);
        $rows = collect($j['rows'])->keyBy(fn ($x) => $x['account'].'|'.$x['cost_center']);
        $this->assertSame('5000000', $rows['6105|D2']['debit']);
        $this->assertSame('6000000', $rows['6100|CC1']['debit']);
        $this->assertSame('4000000', $rows['6100|CC2']['debit']);
        $this->assertSame('17500000.5', $rows['2100|']['credit']);
        $this->assertSame('670000', $rows['2120|']['credit']);
        $this->assertSame('1200000', $rows['|CC1']['debit']);
        $this->assertSame([['T01', '2000000', '0']], array_map(fn ($x) => [$x['item'], $x['debit'], $x['credit']], $j['unmapped']));

        // a company BPJS income left out, but its deduction kept: the difference shows, the journal still balances
        $this->api('PUT', 'labor/mappings', ['rows' => [['item_code' => 'I59', 'debit_account' => null, 'credit_account' => null, 'in_journal' => false]]])->assertOk();
        $j = $this->api('GET', 'labor/journal?period=2026-11&type=Salary')->assertOk()->json('data');
        $this->assertTrue($j['balanced']);
        $this->assertSame(['DIFF'], array_column($j['unmapped'], 'item'));
    }

    public function test_allocations_are_checked_replaced_and_canceled(): void
    {
        $this->setupMasters();
        $bad = $this->api('POST', 'labor/allocations', ['rows' => [['employee_no' => 'E2', 'effective_from' => '2026-11-01', 'cost_center' => 'CC1', 'percent' => 50],
            ['employee_no' => 'E2', 'effective_from' => '2026-11-01', 'cost_center' => 'XX', 'percent' => 40], ['employee_no' => 'NOPE', 'effective_from' => '2026-11-01', 'cost_center' => 'CC1', 'percent' => 100]]])
            ->assertStatus(422)->json('message');
        $this->assertStringContainsString('XX is not an active cost center', $bad);
        $this->assertStringContainsString('NOPE is not found', $bad);
        $this->assertStringContainsString('not 100', $bad);
        $this->assertSame(1, DB::connection('hris')->table('cost_allocations')->where('employee_id', $this->emp['E1'])->where('effective_from', '2026-11-01')->count());

        $this->api('POST', 'labor/allocations', ['rows' => [['employee_no' => 'E1', 'effective_from' => '2026-11-01', 'cost_center' => 'CC2', 'percent' => 100]]])->assertOk()->assertJsonPath('data.replaced', 1);
        $list = $this->api('GET', 'labor/allocations?date=2026-11-15&filter=with')->assertOk()->json('data');
        $this->assertSame(1, $list['total']);
        $this->assertSame([['cost_center' => 'CC2', 'percent' => 100]], $list['rows'][0]['lines']);
        $this->assertSame('2026-12-01', $list['rows'][0]['next_from']);
        $this->assertSame(2, $this->api('GET', 'labor/allocations?date=2026-11-15&filter=without')->assertOk()->json('data.total'));

        $a = $list['rows'][0];
        $this->api('POST', 'labor/allocations/'.$a['allocation_id'].'/cancel', ['version' => $a['version']])->assertOk();
        $this->api('POST', 'labor/allocations/'.$a['allocation_id'].'/cancel', ['version' => $a['version']])->assertStatus(404);
        $this->assertCount(2, $this->api('GET', 'labor/allocations/employee/'.$this->emp['E1'])->assertOk()->json('data'));
        $r = $this->api('GET', 'labor/report?period=2026-11&type=Salary')->assertOk()->json('data.rows');
        $this->assertSame(['D1', 'D2'], array_column($r, 'code'));
        $this->assertSame(1, $this->audit('Cancel', 'Success'));
    }

    public function test_masters_and_access(): void
    {
        $a = $this->api('POST', 'labor/accounts', ['code' => '6100', 'name' => 'Salary', 'type' => 'Expense'])->assertStatus(201)->json('data');
        $this->api('POST', 'labor/accounts', ['code' => '6100', 'name' => 'Again', 'type' => 'Expense'])->assertStatus(409);
        $this->api('PUT', 'labor/accounts/'.$a['id'], ['name' => 'Salary Expense', 'type' => 'Expense', 'version' => $a['version']])->assertOk();
        $this->api('PUT', 'labor/accounts/'.$a['id'], ['name' => 'Old', 'type' => 'Expense', 'version' => $a['version']])->assertStatus(409);
        $this->api('PUT', 'labor/mappings', ['rows' => [['item_code' => 'I01', 'debit_account' => '9999', 'in_journal' => true]]])->assertStatus(422);
        $s = $this->api('GET', 'labor/setup')->assertOk()->json('data');
        $this->assertSame('Salary Expense', $s['accounts'][0]['name']);
        $this->assertContains('NET', array_column($s['items'], 'code'));

        // what was never used is deleted; a used account or cost center is made Inactive (the user, 05-12-2026)
        $b = $this->api('POST', 'labor/accounts', ['code' => '6200', 'name' => 'Bonus', 'type' => 'Expense'])->assertStatus(201)->json('data');
        $this->api('PUT', 'labor/mappings', ['rows' => [['item_code' => 'I01', 'debit_account' => '6200', 'in_journal' => true]]])->assertOk();
        $this->api('POST', "labor/accounts/{$b['id']}/delete", ['version' => $b['version']])->assertStatus(409)->assertJson(['code' => 'USED']);
        $a = $this->api('GET', 'labor/setup')->json('data.accounts.0');
        $this->api('POST', "labor/accounts/{$a['id']}/delete", ['version' => 9])->assertStatus(409)->assertJson(['code' => 'CHANGED']);
        $this->api('POST', "labor/accounts/{$a['id']}/delete", ['version' => $a['version']])->assertOk();
        $c = $this->api('POST', 'labor/cost-centers', ['code' => 'CCD', 'name' => 'Free'])->assertStatus(201)->json('data');
        $u = $this->api('POST', 'labor/cost-centers', ['code' => 'CCU', 'name' => 'Used'])->assertStatus(201)->json('data');
        DB::connection('hris')->table('employees')->where('employee_no', 'E1')->update(['cost_center_code' => 'CCU']);
        $this->api('POST', "labor/cost-centers/{$u['id']}/delete", ['version' => $u['version']])->assertStatus(409)->assertJson(['code' => 'USED']);
        $this->api('POST', "labor/cost-centers/{$c['id']}/delete", ['version' => $c['version']])->assertOk();
        $this->assertSame(['6200'], DB::connection('hris')->table('gl_accounts')->pluck('code')->all());
        $this->assertSame(['CCU'], DB::connection('hris')->table('cost_centers')->where('code', 'like', 'CC%')->pluck('code')->all());

        $this->account('viewer', $this->group('VIEW', 'Ordinary', ['/labor_cost_report' => []]));
        $this->signIn('viewer')->assertOk();
        $this->api('GET', 'labor/report?period=2026-11')->assertOk();
        $this->api('GET', 'labor/setup')->assertStatus(403);
        $this->api('POST', 'labor/cost-centers', ['code' => 'CCX', 'name' => 'X'])->assertStatus(403);
    }
}
