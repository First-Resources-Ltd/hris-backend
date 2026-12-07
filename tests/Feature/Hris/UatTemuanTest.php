<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** UAT findings of the user (04-12-2026). All people and codes are made up. */
class UatTemuanTest extends HrisTestCase
{
    private function master(string $c, string $k, string $n): void
    {
        DB::connection('hris')->table('master_records')->insert(['collection' => $c, 'record_key' => $k, 'name' => $n, 'status' => 'Active', 'data' => '{}', 'created_at' => HrisTime::now()]);
    }

    public function test_reminders_show_the_job_data_by_name(): void
    {
        foreach ([['/tipe_karyawan', 'PKWT', 'Contract'], ['/tingkat_jabatan', 'L01', 'Staff'], ['/posisi', 'J01', 'Clerk'], ['/department', 'D01', 'Finance'],
            ['/lokasi', 'JKT', 'Jakarta'], ['/perusahaan', 'O01', 'Company One']] as [$c, $k, $n]) {
            $this->master($c, $k, $n);
        }
        DB::connection('hris')->table('employees')->insert(['employee_no' => 'A', 'full_name' => 'Person A', 'employment_status' => 'Active', 'company_code' => 'O01',
            'department_code' => 'D01', 'job_title_code' => 'J01', 'job_level_code' => 'L01', 'employee_type_code' => 'PKWT', 'physical_location_code' => 'JKT',
            'payroll_location_code' => 'JKT', 'join_date' => '2020-01-01', 'contract_end' => date('Y-m-d', strtotime(HrisTime::today().' +10 days')), 'created_at' => HrisTime::now()]);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();

        $r = $this->api('GET', 'reminders', ['days' => 60])->assertOk()->json('data.0');
        $this->assertSame(['2020-01-01', 'Contract', 'Staff', 'Clerk', 'Finance', 'Jakarta', 'Company One'],
            [$r['join_date'], $r['employee_type'], $r['job_level'], $r['job_title'], $r['organization'], $r['location'], $r['company']]);
    }

    public function test_thr_setup_religions_are_chosen_from_the_master(): void
    {
        $this->master('/agama', 'KR', 'Kristen');
        $this->master('/agama', 'KT', 'Katolik');
        $this->master('/komponen_gaji', 'T01', 'THR');
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $send = fn (string $agama) => $this->api('POST', 'modules/records', ['collection' => '/thr_setup', 'request_id' => (string) Str::uuid(), 'data' => [
            'kode' => 'THRN'.strlen($agama), 'nama' => 'THR Natal', 'agama' => $agama, 'min_mos' => '1', 'prorata' => 'Days worked / 365', 'basis' => 'Basic salary', 'kali' => '1',
            'kode_komponen_gaji' => 'T01']]);

        $send('KR, KT')->assertStatus(201);
        $this->assertSame('KR,KT', $this->api('GET', 'modules/records', ['collection' => '/thr_setup'])->assertOk()->json('data.rows.0.data.agama'));
        $send('KR,Islam')->assertStatus(422)->assertJsonFragment(['The code Islam is not found or not active.']);
    }
}
