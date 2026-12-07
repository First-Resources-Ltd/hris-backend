<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** All people in these tests are fictional. */
class TripTest extends HrisTestCase
{
    public function test_ticket_and_hotel_are_set_after_the_approval_and_the_trip_is_closed(): void
    {
        $db = DB::connection('hris');
        $now = HrisTime::now();
        $db->table('employees')->insert(['employee_no' => '0012', 'full_name' => 'Person 0012', 'employment_status' => 'Active', 'company_code' => 'O01', 'department_code' => 'D1', 'job_title_code' => 'J1',
            'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'KP01', 'payroll_location_code' => 'KP01', 'join_date' => '2025-01-01', 'created_at' => $now]);
        foreach (['/ess_dinas_request_type' => 'RQ', '/ess_dinas_trip_type' => 'TT', '/ess_dinas_route_type' => 'RT', '/kota' => 'K1'] as $c => $k) {
            $db->table('master_records')->insert(['collection' => $c, 'record_key' => $k, 'name' => $k, 'status' => 'Active', 'data' => '{}', 'created_at' => $now]);
        }
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $t = $this->api('POST', 'modules/records', ['collection' => '/ess_dinas_reservation', 'request_id' => (string) Str::uuid(), 'employee_no' => '0012', 'data' => ['request_type' => 'RQ', 'trip_type' => 'TT',
            'route_type' => 'RT', 'origin' => 'K1', 'destination' => 'K1', 'start_date' => '2026-12-10', 'end_date' => '2026-12-12', 'deskripsi' => 'Kunjungan']])->assertStatus(201)->json('data');
        $t = $this->api('POST', "modules/records/{$t['id']}/status", ['version' => $t['version'], 'status' => 'Approved'])->assertOk()->json('data');

        $this->account('ga1', $this->group('GA', 'Ordinary', ['/ess_transport_accommodation' => ['Edit', 'Post']]));
        $this->signIn('ga1')->assertOk();
        $put = fn (array $x, array $data) => $this->api('PUT', "modules/records/{$x['id']}", ['version' => $x['version'], 'data' => $data]);
        $put($t, ['deskripsi' => 'Lain'])->assertStatus(409);
        $put($t, ['hotel' => 'Lost'])->assertStatus(422);
        $t = $put($t, ['transport' => 'Booked'])->assertOk()->assertJsonPath('data.data.transport', 'Booked')->json('data');
        $t = $put($t, ['transport' => 'Issued', 'hotel' => 'Issued'])->assertOk()->assertJsonPath('data.data.deskripsi', 'Kunjungan')->json('data');
        $t = $this->api('POST', "modules/records/{$t['id']}/status", ['version' => $t['version'], 'status' => 'Closed'])->assertOk()->assertJsonPath('data.status', 'Closed')->json('data');
        $put($t, ['hotel' => 'Booked'])->assertStatus(409);
        $this->assertCount(1, $this->api('GET', 'modules/records?collection=%2Fess_dinas_reservation')->assertOk()->json('data.rows'));
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }
}
