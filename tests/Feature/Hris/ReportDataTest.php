<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use App\Services\Hris\SensitiveData;
use Illuminate\Support\Facades\DB;

/** All people and numbers in these tests are fictional. */
class ReportDataTest extends HrisTestCase
{
    public function test_a_report_gets_only_its_lists_in_the_scope_and_full_numbers_need_export(): void
    {
        $db = DB::connection('hris');
        $now = HrisTime::now();
        $ids = [];
        foreach (['0012' => 'O01', '0013' => 'J26'] as $no => $company) {
            $ids[$no] = $db->table('employees')->insertGetId(['employee_no' => $no, 'full_name' => "Person $no", 'employment_status' => 'Active', 'company_code' => $company, 'department_code' => 'D1',
                'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'KP01', 'payroll_location_code' => 'KP01', 'join_date' => '2025-01-01',
                'birth_date' => '1990-01-02', 'created_at' => $now]);
            $db->table('employee_assignments')->insert(['employee_id' => $ids[$no], 'type' => 'KPP', 'code' => 'K'.$no, 'effective_from' => '2025-01-01', 'is_active' => true, 'created_at' => $now]);
            $db->table('employee_assignments')->insert(['employee_id' => $ids[$no], 'type' => 'BPJS_EMPLOYMENT', 'code' => 'TK1', 'registration_code' => 'N1', 'is_member' => true, 'effective_from' => '2025-01-01',
                'member_no_encrypted' => app(SensitiveData::class)->seal('employee:BPJS_EMPLOYMENT', '9900'.$no)['encrypted'], 'is_active' => true, 'created_at' => $now]);
        }
        $db->table('master_records')->insert(['collection' => '/npwp_perusahaan', 'record_key' => 'N1', 'name' => 'N1', 'status' => 'Active', 'created_at' => $now,
            'data' => json_encode(['kode_kpp' => 'K1', 'npwp' => app(SensitiveData::class)->seal('master:/npwp_perusahaan:npwp', '0123456789012345')])]);
        $get = fn (string $menu) => $this->api('GET', 'reports/data?menu='.urlencode($menu));

        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $d = $get('/rpt_pph_rekap')->assertOk()->json('data');
        $this->assertSame([['0012', 'K0012'], ['0013', 'K0013']], array_map(fn ($r) => [$r['nik'], $r['mapped_kpp']], $d['lists']['/employee_kpp']));
        $this->assertArrayNotHasKey('/employee_bpjs_tk', $d['lists']);
        $this->assertSame('0123456789012345', array_values($d['tax_numbers'])[0]['npwp']);
        $this->assertSame('99000012', $get('/rpt_jamsostek')->json('data.lists./employee_bpjs_tk.0.member_no'));
        $this->assertSame('1990-01-02', $get('/bpjs_tk_report')->assertOk()->json('data.employees.0012.tanggal_lahir'));
        $get('/personal_data_center')->assertStatus(404);
        $this->assertSame(3, $this->audit('Report Data', 'Success'));

        $g = $this->group('REP', 'Ordinary', ['/rpt_jamsostek' => [], '/bupot_bulanan' => []], ['member_rule' => '{"trustee":"Selected"}']);
        $db->table('access_group_companies')->insert(['group_id' => $g, 'company_code' => 'J26']);
        $this->account('rep1', $g);
        $this->signIn('rep1')->assertOk();
        $this->assertSame(['0013'], array_column($get('/rpt_jamsostek')->assertOk()->json('data.lists./employee_bpjs_tk'), 'nik'));
        $get('/bupot_bulanan')->assertStatus(403);
        $get('/rpt_pph_rekap')->assertStatus(403);
        $this->assertStringNotContainsString('0123456789012345', json_encode($db->table('audit_logs')->get()));
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }
}
