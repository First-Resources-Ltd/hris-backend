<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;

/** All people in these tests are fictional. */
class TransactionDeleteTest extends HrisTestCase
{
    public function test_only_a_record_that_was_never_approved_is_deleted_and_it_leaves_every_list(): void
    {
        $db = DB::connection('hris');
        $now = HrisTime::now();
        $e = $db->table('employees')->insertGetId(['employee_no' => '0012', 'full_name' => 'Person 0012', 'employment_status' => 'Active', 'company_code' => 'O01', 'department_code' => 'D1', 'job_title_code' => 'J1',
            'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'KP01', 'payroll_location_code' => 'KP01', 'join_date' => '2025-01-01', 'created_at' => $now]);
        $t = fn (string $status, ?string $approved, string $type = '/employee_loan', ?string $number = null) => $db->table('transactions')->insertGetId(['type' => $type, 'employee_id' => $e, 'status' => $status,
            'approved_at' => $approved, 'number' => $number, 'company_code' => 'O01', 'location_code' => 'KP01', 'department_code' => 'D1', 'job_level_code' => 'C1', 'data' => '{}', 'transaction_date' => '2026-11-01', 'created_at' => $now]);
        $open = $t('Open', null, '/employee_loan', 'LN/2026/0001');
        $back = $t('Open', $now);
        $posted = $t('Posted', $now);
        $hire = $t('Open', null, '/new_employee', 'N900');
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $del = fn (int $id) => $this->api('POST', "transactions/$id/delete", ['version' => 1]);
        $del($back)->assertStatus(409);
        $del($posted)->assertStatus(409);
        $del($open)->assertOk()->assertJsonPath('data.status', 'Deleted');
        $del($open)->assertStatus(404);
        $del($hire)->assertOk();
        $this->assertSame([null, 'Deleted'], [$db->table('transactions')->where('id', $open)->value('number'), $db->table('transactions')->where('id', $open)->value('status')]);
        $this->assertSame([$posted, $back], array_column($this->api('GET', 'transactions?type=%2Femployee_loan')->assertOk()->json('data.rows'), 'id'));
        $this->assertSame([], $this->api('GET', 'new-employees')->assertOk()->json('data.rows'));
        $this->assertSame(2, $this->audit('Delete', 'Success'));

        $this->account('view1', $this->group('VW', 'Ordinary', ['/employee_loan' => ['Add', 'Edit']]));
        $this->signIn('view1')->assertOk();
        $other = $t('Open', null);
        $del($other)->assertStatus(403);
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }
}
