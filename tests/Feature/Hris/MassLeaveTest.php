<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use App\Services\Hris\LeaveService;
use Illuminate\Support\Facades\DB;

/** All people in these tests are fictional. */
class MassLeaveTest extends HrisTestCase
{
    private function employee(string $no, array $more = []): int
    {
        return DB::connection('hris')->table('employees')->insertGetId($more + ['employee_no' => $no, 'full_name' => 'Person '.$no, 'employment_status' => 'Active',
            'company_code' => 'O01', 'department_code' => 'D01', 'job_title_code' => 'J01', 'job_level_code' => 'L01', 'employee_type_code' => 'PERM',
            'physical_location_code' => 'JKT', 'payroll_location_code' => 'JKT', 'join_date' => '2020-01-01', 'created_at' => HrisTime::now()]);
    }

    private function balance(int $id): string
    {
        return app(LeaveService::class)->balance($id, 2026)['balance'];
    }

    public function test_a_mass_leave_takes_one_day_from_everyone_after_a_check_and_cancel_gives_it_back(): void
    {
        $db = DB::connection('hris');
        $leave = app(LeaveService::class);
        $a = $this->employee('A');
        $b = $this->employee('B');
        $c = $this->employee('C');
        $this->employee('LATE', ['join_date' => '2026-12-28']);
        $this->employee('OTHER', ['company_code' => 'O02']);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $user = (object) ['id' => $db->table('users')->where('user_id', 'admin1')->value('id')];
        foreach ([$a, $b] as $id) {
            $leave->add($user, $id, 2026, 'Entitlement', '12');
        }
        // B is already on annual leave that day; C has no annual leave posted
        $leave->add($user, $b, 2026, 'Taken', '-1', ['date_from' => '2026-12-24', 'date_to' => '2026-12-24']);
        $db->table('master_records')->insert(['collection' => '/trn_hari_libur', 'record_key' => '2026-12-25', 'name' => 'Christmas', 'status' => 'Active',
            'data' => '{"tanggal":"2026-12-25","deskripsi":"Christmas"}', 'created_at' => HrisTime::now()]);
        $this->api('POST', 'mass-leaves/check', ['leave_date' => '2026-12-25', 'description' => 'X', 'company_code' => 'O01'])->assertStatus(422)
            ->assertJsonPath('errors.leave_date.0', 'This date is not a work day (weekend or holiday).');
        $rows = $this->api('POST', 'mass-leaves/check', ['leave_date' => '2026-12-24', 'description' => 'Cuti bersama Natal', 'company_code' => 'O01'])->assertOk()->json('data');
        $this->assertSame([['A', true, false, ''], ['B', false, false, 'Already on annual leave that day'], ['C', true, true, 'No annual leave posted for 2026']],
            array_map(fn ($r) => [$r['employee_no'], $r['take'], $r['short'], $r['note']], $rows));
        $this->assertSame('11.00', $this->balance($b));
        // without enough balance: left out
        $r = $this->api('POST', 'mass-leaves', ['leave_date' => '2026-12-24', 'description' => 'Cuti bersama Natal', 'company_code' => 'O01', 'short' => 'Skip'])->assertStatus(201);
        $this->assertSame(['CB/2026/0001', 'Posted', 1, 2], [$r->json('data.number'), $r->json('data.status'), $r->json('data.employees'), $r->json('data.skipped')]);
        $this->assertSame(['11.00', '11.00', '0'], [$this->balance($a), $this->balance($b), $this->balance($c)]);
        $this->api('POST', 'mass-leaves', ['leave_date' => '2026-12-24', 'description' => 'Again', 'short' => 'Deduct'])->assertStatus(422)
            ->assertJsonPath('errors.leave_date.0', 'A mass leave is already posted on this date.');
        $this->api('POST', 'mass-leaves/'.$r->json('data.id').'/cancel', ['version' => $r->json('data.version'), 'reason' => 'Wrong day'])->assertOk()->assertJsonPath('data.status', 'Canceled');
        $this->assertSame('12.00', $this->balance($a));
        // without enough balance: a negative balance
        $this->api('POST', 'mass-leaves', ['leave_date' => '2026-12-24', 'description' => 'Cuti bersama Natal', 'company_code' => 'O01', 'short' => 'Deduct'])->assertStatus(201)
            ->assertJsonPath('data.number', 'CB/2026/0002')->assertJsonPath('data.employees', 2);
        $this->assertSame(['11.00', '-1.00'], [$this->balance($a), $this->balance($c)]);
        $this->assertCount(2, $this->api('GET', 'mass-leaves')->assertOk()->json('data'));
    }

    public function test_a_user_without_the_menu_cannot_post_a_mass_leave(): void
    {
        $this->employee('A');
        $this->account('u1', $this->group('ORD', 'Ordinary', ['/ess_mass_leave' => []]));
        $this->signIn('u1')->assertOk();
        $this->api('GET', 'mass-leaves')->assertOk();
        $this->api('POST', 'mass-leaves', ['leave_date' => '2026-12-24', 'description' => 'X', 'short' => 'Deduct'])->assertStatus(403);
    }
}
