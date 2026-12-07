<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One employee cannot have the same transaction twice (the user, 04-12-2026). All data are fictional. */
class DuplicateTest extends HrisTestCase
{
    public function test_the_same_transaction_of_one_employee_is_refused_until_the_first_is_cancelled(): void
    {
        DB::connection('hris')->table('employees')->insert(['employee_no' => 'E1', 'full_name' => 'Person', 'employment_status' => 'Active', 'company_code' => 'O01',
            'department_code' => 'D1', 'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'KP01',
            'payroll_location_code' => 'KP01', 'join_date' => '2026-01-01', 'created_at' => HrisTime::now()]);
        DB::connection('hris')->table('master_records')->insert(['collection' => '/komponen_gaji', 'record_key' => 'I12', 'name' => 'I12', 'data' => '{"metode":"Editable"}', 'created_at' => HrisTime::now()]);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $add = fn (array $data) => $this->api('POST', 'transactions', ['type' => '/ScreenSalaryAdjustment', 'employee_no' => 'E1', 'request_id' => (string) Str::uuid(), 'data' => $data]);
        $first = $add(['periode' => '2026-11', 'kode_komponen_gaji' => 'I12', 'upah' => '100000'])->assertStatus(201)->json('data.id');
        $again = $add(['periode' => '2026-11', 'kode_komponen_gaji' => 'I12', 'upah' => '100000'])->assertStatus(422);
        $this->assertStringContainsString('already has this record', $again->json('errors.kode_komponen_gaji.0'));
        // another month is another record
        $add(['periode' => '2026-12', 'kode_komponen_gaji' => 'I12', 'upah' => '100000'])->assertStatus(201);
        // changing the second into the month of the first is refused too
        $second = DB::connection('hris')->table('transactions')->where('period', '2026-12')->value('id');
        $this->api('PUT', "transactions/$second", ['version' => 1, 'data' => ['periode' => '2026-11']])->assertStatus(422);
        // another amount of the same item in the same month is allowed (only the performance allowance is once a month)
        $add(['periode' => '2026-11', 'kode_komponen_gaji' => 'I12', 'upah' => '250000'])->assertStatus(201);
        // once the first is cancelled, the same record can be added again
        $this->api('POST', "transactions/$first/cancel", ['version' => 1, 'reason' => 'Wrong amount'])->assertOk();
        $add(['periode' => '2026-11', 'kode_komponen_gaji' => 'I12', 'upah' => '200000'])->assertStatus(201);
    }
}
