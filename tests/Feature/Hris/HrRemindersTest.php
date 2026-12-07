<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** All people in these tests are fictional. */
class HrRemindersTest extends HrisTestCase
{
    private function employee(string $no, array $more = []): int
    {
        return DB::connection('hris')->table('employees')->insertGetId($more + ['employee_no' => $no, 'full_name' => 'Person '.$no, 'employment_status' => 'Active',
            'company_code' => 'O01', 'department_code' => 'D01', 'job_title_code' => 'J01', 'job_level_code' => 'L01', 'employee_type_code' => 'PERM',
            'physical_location_code' => 'JKT', 'payroll_location_code' => 'JKT', 'join_date' => '2020-01-01', 'created_at' => HrisTime::now()]);
    }

    private function detail(int $id, string $section, int $seq, ?string $type, ?string $to, array $data): void
    {
        DB::connection('hris')->table('employee_details')->insert(['employee_id' => $id, 'section' => $section, 'sequence' => $seq, 'type_code' => $type, 'date_to' => $to,
            'data' => json_encode($data), 'created_at' => HrisTime::now()]);
    }

    private function day(int $days): string
    {
        return date('Y-m-d', strtotime(HrisTime::today().' '.($days < 0 ? '' : '+').$days.' days'));
    }

    public function test_reminders_list_contracts_probation_documents_and_certificates_that_end_soon(): void
    {
        $db = DB::connection('hris');
        $db->table('master_records')->insert([
            ['collection' => '/tipe_karyawan', 'record_key' => 'PKWT', 'name' => 'Contract', 'status' => 'Active', 'data' => '{}', 'created_at' => HrisTime::now()],
            ['collection' => '/tipe_karyawan', 'record_key' => 'PRB', 'name' => 'Probation', 'status' => 'Active', 'data' => '{}', 'created_at' => HrisTime::now()],
        ]);
        $a = $this->employee('A', ['employee_type_code' => 'PKWT', 'contract_end' => $this->day(20)]);
        $this->employee('B', ['employee_type_code' => 'PRB', 'contract_end' => $this->day(-3)]);
        $this->employee('C', ['employee_type_code' => 'PKWT', 'contract_end' => $this->day(200)]);
        $this->employee('D', ['employee_type_code' => 'PKWT', 'contract_end' => $this->day(5), 'employment_status' => 'Inactive']);
        $this->detail($a, 'id_card', 1, 'KITAS', $this->day(30), ['tipe' => 'KITAS']);
        $this->detail($a, 'id_card', 2, 'KTP', $this->day(10), ['tipe' => 'KTP', 'seumur' => 'Yes']);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $this->api('POST', 'modules/records', ['collection' => '/training_record', 'request_id' => (string) Str::uuid(), 'employee_no' => 'A',
            'data' => ['training_name' => 'Ahli K3 Umum', 'training_date' => '2024-01-10', 'result' => 'Passed', 'certificate_expiry' => $this->day(45)]])->assertStatus(201);

        $rows = $this->api('GET', 'reminders', ['days' => 60])->assertOk()->json('data');
        $this->assertSame([['B', 'Probation', 'Probation', -3], ['A', 'Contract', 'Contract', 20], ['A', 'Document', 'KITAS', 30], ['A', 'Certificate', 'Ahli K3 Umum', 45]],
            array_map(fn ($r) => [$r['employee_no'], $r['kind'], $r['what'], $r['days_left']], $rows));
        $this->assertCount(2, $this->api('GET', 'reminders', ['days' => 25])->assertOk()->json('data'));
    }

    public function test_the_reminder_setup_gives_the_days_per_kind_and_adds_birthdays_and_work_anniversaries(): void
    {
        $this->employee('A', ['employee_type_code' => 'PKWT', 'contract_end' => $this->day(20), 'birth_date' => '1990-'.substr($this->day(3), 5), 'join_date' => '2020-'.substr($this->day(100), 5)]);
        $this->employee('B', ['employee_type_code' => 'PKWT', 'contract_end' => $this->day(8), 'join_date' => '2020-'.substr($this->day(10), 5)]);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $add = fn (string $kind, int $days, string $status = 'Active') => $this->api('POST', 'modules/records', ['collection' => '/reminder_setup', 'request_id' => (string) Str::uuid(),
            'data' => ['jenis' => $kind, 'hari' => $days]])->assertStatus(201)->json('data');
        $kinds = fn () => array_map(fn ($r) => [$r['employee_no'], $r['kind']], $this->api('GET', 'reminders')->assertOk()->json('data'));
        // without a setup: 60 days for contracts and documents, no birthdays
        $this->assertSame([['B', 'Contract'], ['A', 'Contract']], $kinds());
        $add('Contract', 10);
        $add('Birthday', 7);
        $w = $add('Work Anniversary', 30);
        $this->assertSame([['A', 'Birthday'], ['B', 'Contract'], ['B', 'Work Anniversary']], $kinds());
        $rows = $this->api('GET', 'reminders')->json('data');
        $this->assertSame([3, (int) substr($this->day(3), 0, 4) - 1990], [$rows[0]['days_left'], (int) substr($rows[0]['what'], 4)]);
        $this->api('POST', "modules/records/{$w['id']}/status", ['version' => $w['version'], 'status' => 'Inactive'])->assertOk();
        $this->assertSame([['A', 'Birthday'], ['B', 'Contract']], $kinds());
        // the days of the screen are for every kind that is set up or shown without a setup
        $this->assertCount(3, $this->api('GET', 'reminders', ['days' => 25])->json('data'));
    }

    public function test_wlkp_counts_men_and_women_by_status_citizenship_education_and_age(): void
    {
        $a = $this->employee('A', ['gender' => 'Male', 'birth_date' => '1990-06-01', 'physical_location_code' => 'JKT']);
        $b = $this->employee('B', ['gender' => 'Female', 'birth_date' => '2003-01-01', 'physical_location_code' => 'JKT', 'contract_end' => '2027-06-30']);
        $this->employee('C', ['gender' => 'Male', 'birth_date' => '1960-01-01', 'physical_location_code' => 'JKT', 'is_foreign_worker' => true]);
        $this->employee('LEFT', ['gender' => 'Male', 'physical_location_code' => 'JKT', 'resign_date' => '2026-06-30']);
        $this->employee('LATE', ['gender' => 'Male', 'physical_location_code' => 'JKT', 'join_date' => '2027-01-01']);
        $this->detail($a, 'education', 1, 'S1', null, ['terakhir' => 'Yes']);
        $this->detail($a, 'education', 2, 'SMA', null, ['terakhir' => 'No']);
        $this->detail($b, 'education', 1, 'SMA', null, ['terakhir' => 'Yes']);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();

        $r = $this->api('GET', 'reports/wlkp', ['date' => '2026-12-31'])->assertOk();
        $this->assertSame(3, $r->json('data.employees'));
        $got = array_map(fn ($x) => [$x['table'], $x['item'], $x['male'], $x['female'], $x['total']], $r->json('data.rows'));
        foreach ([['Employment status', 'PKWT (contract)', 0, 1, 1], ['Employment status', 'PKWTT (permanent)', 2, 0, 2], ['Citizenship', 'WNA (foreign)', 1, 0, 1],
            ['Citizenship', 'WNI', 1, 1, 2], ['Highest education', 'S1', 1, 0, 1], ['Highest education', 'SMA', 0, 1, 1], ['Highest education', 'Not filled', 1, 0, 1],
            ['Age', '18 - 24', 0, 1, 1], ['Age', '35 - 44', 1, 0, 1], ['Age', '55 +', 1, 0, 1]] as $want) {
            $this->assertContains($want, $got);
        }
        $this->assertCount(10, $got);
    }

    public function test_training_and_offboarding_are_modules(): void
    {
        $this->employee('A');
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $types = collect($this->api('GET', 'modules')->assertOk()->json('data'))->pluck('collection')->all();
        foreach (['/training_plan', '/training_record', '/offboarding', '/exit_interview'] as $c) {
            $this->assertContains($c, $types);
        }
        // made by the posting of a termination, not by hand (the user, 04-12-2026)
        $this->api('POST', 'modules/records', ['collection' => '/offboarding', 'request_id' => (string) Str::uuid(), 'employee_no' => 'A',
            'data' => ['last_working_date' => '2026-12-31']])->assertStatus(409)->assertJsonPath('code', 'AUTO');
        $this->api('POST', 'modules/records', ['collection' => '/training_plan', 'request_id' => (string) Str::uuid(),
            'data' => ['title' => 'K3', 'category' => 'Safety (K3)', 'provider' => 'X', 'method' => 'External', 'start_date' => '2027-01-10', 'end_date' => '2027-01-12',
                'participants' => 10, 'budget' => 15000000]])->assertStatus(201);
    }

    public function test_the_reviewer_of_the_setup_gets_the_reminder_by_email_once(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $db = DB::connection('hris');
        foreach (['J00' => [], 'J01' => ['kode_parent' => 'J00'], 'J09' => []] as $k => $d) {
            $db->table('master_records')->insert(['collection' => '/posisi', 'record_key' => $k, 'name' => 'Title '.$k, 'status' => 'Active', 'data' => json_encode((object) $d), 'created_at' => HrisTime::now()]);
        }
        $this->employee('A', ['employee_type_code' => 'PKWT', 'contract_end' => $this->day(20)]);
        $this->employee('P', ['employee_type_code' => 'PRB', 'contract_end' => $this->day(5), 'job_title_code' => 'J01']);
        $this->employee('MGR', ['job_title_code' => 'J00', 'work_email' => 'mgr@example.test']);
        $this->employee('HR1', ['job_title_code' => 'J09', 'company_code' => 'X99', 'work_email' => 'hr1@example.test']);
        $this->employee('HR2', ['job_title_code' => 'J09']);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $add = fn (array $d) => $this->api('POST', 'modules/records', ['collection' => '/reminder_setup', 'request_id' => (string) Str::uuid(), 'data' => $d])->assertStatus(201);
        $add(['jenis' => 'Contract', 'hari' => 30, 'review_by' => 'Parent Job Title', 'keterangan' => 'Decide on the extension.']);
        $add(['jenis' => 'Probation', 'hari' => 10, 'review_by' => 'Job Title', 'review_titles' => 'J09']);
        $rows = $this->api('GET', 'reminders')->assertOk()->json('data');
        // the parent job title of A (J01) is J00; J09 in the same company comes first; the email addresses are not shown
        $this->assertSame([['P', 'Probation', 'Person HR2'], ['A', 'Contract', 'Person MGR']], array_map(fn ($r) => [$r['employee_no'], $r['kind'], $r['reviewed_by']], $rows));
        $this->assertArrayNotHasKey('reviewers', $rows[0]);
        $this->artisan('hris:reminders-send')->expectsOutput('1 reminder(s) sent, 1 reviewer(s) without a work email, 0 failed.')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSent(\App\Mail\HRISEmail::class, fn ($m) => $m->hasTo('mgr@example.test') && str_contains($m->body, 'Decide on the extension.'));
        // once per reminder and reviewer
        $this->artisan('hris:reminders-send')->expectsOutput('0 reminder(s) sent, 1 reviewer(s) without a work email, 0 failed.')->assertSuccessful();
        \Illuminate\Support\Facades\Mail::assertSentCount(1);
    }
}
