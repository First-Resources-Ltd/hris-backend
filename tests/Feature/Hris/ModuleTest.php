<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\HrisTime;
use App\Services\Hris\SalaryStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Leave, attendance and the other modules. All data in these tests is fictional. */
class ModuleTest extends HrisTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['E1' => '2020-01-15', 'E2' => '2026-06-30'] as $no => $join) {
            DB::connection('hris')->table('employees')->insert(['employee_no' => $no, 'full_name' => 'Person '.$no, 'employment_status' => 'Active', 'company_code' => $no === 'E1' ? 'O01' : 'J26',
                'department_code' => 'D1', 'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'KP01', 'payroll_location_code' => 'KP01',
                'join_date' => $join, 'created_at' => HrisTime::now()]);
        }
        $this->master('/trn_hari_libur', 'H', ['tanggal' => '2026-11-18']);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
    }

    private function master(string $collection, string $key, array $data): void
    {
        DB::connection('hris')->table('master_records')->updateOrInsert(['collection' => $collection, 'record_key' => $key],
            ['name' => $key, 'status' => 'Active', 'data' => json_encode((object) $data), 'created_at' => HrisTime::now()]);
    }

    private function add(string $type, array $data, string $no = 'E1')
    {
        return $this->api('POST', 'transactions', ['type' => $type, 'employee_no' => $no, 'request_id' => (string) Str::uuid(), 'data' => $data]);
    }

    private function leave(array $data = [])
    {
        return $this->add('/leave_schedule', $data + ['jenis' => 'Annual Leave', 'mulai' => '2026-11-16', 'akhir' => '2026-11-20', 'ket' => 'Cuti']);
    }

    private function act(int $id, string $action)
    {
        $version = (int) DB::connection('hris')->table('transactions')->where('id', $id)->value('version');

        return $this->api('POST', "transactions/$id/$action", ['version' => $version, 'reason' => 'x']);
    }

    private function balance(): array
    {
        $r = $this->api('GET', 'leave/balances?year=2026')->assertOk()->json('data.0');

        return [(float) $r['entitled'], (float) $r['taken'], (float) $r['balance']];
    }

    public function test_leave_uses_the_balance_and_gives_it_back(): void
    {
        $this->assertSame('Annual leave for 2026 has not been posted for this employee.', $this->leave()->assertStatus(422)->json('errors.jenis.0'));
        $this->assertSame([200, 200, 200], $this->together(array_fill(0, 3, ['leave/generate', ['year' => 2026]])));
        // E2 has 6 months of service
        $this->assertSame([1, '12.00'], [DB::connection('hris')->table('leave_entries')->count(), DB::connection('hris')->table('leave_entries')->value('days')]);
        $this->api('POST', 'leave/generate', ['year' => 2026])->assertOk()->assertJsonPath('data', ['added' => 0, 'existing' => 1, 'not_eligible' => 1]);

        // five working days without the holiday
        $r = $this->leave(['jumlah' => '1'])->assertStatus(201);
        $this->assertSame(['4', 'Full Day', 'LV/2026/0001'], [$r->json('data.data.jumlah'), $r->json('data.data.hari'), $r->json('data.number')]);
        $this->assertSame('1.5', $this->leave(['mulai' => '2026-11-23', 'akhir' => '2026-11-25', 'hari' => '1st Half'])->json('data.data.jumlah'));
        $this->assertSame('0', $this->leave(['jenis' => 'Late Present', 'mulai' => '2026-10-13', 'akhir' => '2026-10-16'])->json('data.data.jumlah'));
        $id = $r->json('data.id');
        $this->act($id, 'approve')->assertOk();
        $this->assertSame([12.0, 0.0, 12.0], $this->balance());
        $this->act($id, 'post')->assertOk();
        $this->assertSame([12.0, 4.0, 8.0], $this->balance());
        $this->assertSame('Exceeds the leave balance (8 day(s) left).', $this->leave(['mulai' => '2026-12-01', 'akhir' => '2026-12-14'])->assertStatus(422)->json('errors.akhir.0'));
        $this->leave(['mulai' => '2026-11-20', 'akhir' => '2026-11-16'])->assertStatus(422);
        $this->leave(['jenis' => 'Paid Permit', 'mulai' => '2026-01-01', 'akhir' => '9999-12-31'])->assertStatus(422);

        // an adjustment can also take days away; undo is an extra row
        $adjust = $this->add('/leave_adjust', ['tgl' => '2026-11-20', 'tahun' => '2026', 'adj' => '-2.5', 'ket' => 'Koreksi'])->assertStatus(201)->json('data.id');
        $this->add('/leave_adjust', ['tgl' => '2026-11-20', 'tahun' => '2026', 'adj' => '0', 'ket' => 'x'])->assertStatus(422);
        $this->act($adjust, 'approve')->assertOk();
        $this->act($adjust, 'post')->assertOk();
        $this->assertSame([9.5, 4.0, 5.5], $this->balance());
        $this->act($id, 'unpost')->assertOk();
        $this->assertSame([9.5, 0.0, 9.5], $this->balance());
        $this->act($id, 'post')->assertOk();
        $this->assertSame([9.5, 4.0, 5.5], $this->balance());
        $this->assertSame(1, DB::connection('hris')->table('leave_entries')->where('kind', 'Reversal')->count());

        // two requests for the last days: only one is posted
        $ids = [];
        foreach ([['2026-12-01', '2026-12-07'], ['2026-12-08', '2026-12-14']] as [$a, $b]) {
            $ids[] = $x = $this->leave(['mulai' => $a, 'akhir' => $b])->assertStatus(201)->json('data.id');
            $this->act($x, 'approve')->assertOk();
        }
        $this->assertSame([200, 422], $this->together(array_map(fn ($x) => ["transactions/$x/post", ['version' => 2]], $ids)));
        $this->assertSame([9.5, 9.0, 0.5], $this->balance());
        $this->master('/policy', 'lv', ['half' => 'No', 'notice' => '30']);
        $this->leave(['mulai' => '2026-12-09', 'akhir' => '2026-12-09', 'hari' => '1st Half'])->assertStatus(422)->assertJsonValidationErrorFor('hari');
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }

    public function test_attendance_taps_are_added_once_and_make_the_day(): void
    {
        $row = fn (string $time, string $date = '2026-11-20', string $no = 'E1') => ['employee_no' => $no, 'date' => $date, 'time' => $time];
        $this->api('POST', 'attendance/taps', ['rows' => [$row('17:05'), $row('08:00'), $row('08:00'), $row('09:00', '2026-11-21')]])->assertOk()->assertJsonPath('data', ['added' => 3, 'existing' => 1]);
        $day = $this->api('GET', 'attendance/days?from=2026-11-20&to=2026-11-20')->assertOk()->json('data.rows.0');
        $this->assertSame(['2026-11-20 08:00:00', '2026-11-20 17:05:00', 545], [$day['time_in'], $day['time_out'], $day['work_minutes']]);
        $this->assertNull($this->api('GET', 'attendance/days?from=2026-11-21&to=2026-11-21')->json('data.rows.0.time_out'));
        // one wrong row: nothing is saved
        $r = $this->api('POST', 'attendance/taps', ['rows' => [$row('10:00'), $row('10:00', '2026-11-20', 'NONE'), $row('10:00', '2099-01-01')]])->assertStatus(422);
        $this->assertSame(['rows.1.employee_no', 'rows.2.date'], array_keys($r->json('errors')));
        $this->api('POST', 'attendance/taps', ['rows' => [$row('25:00')]])->assertStatus(422);
        $this->assertSame(3, $this->api('GET', 'attendance/taps?from=2026-11-01&to=2026-11-30')->assertOk()->json('data.total'));
        $this->assertSame([200, 200, 200], $this->together(array_fill(0, 3, ['attendance/taps', ['rows' => [$row('18:00'), $row('07:30')]]])));
        $this->assertSame([5, 2], [DB::connection('hris')->table('attendance_logs')->count(), DB::connection('hris')->table('attendance_days')->count()]);
        DB::connection('hris')->table('attendance_days')->update(['is_locked' => true]);
        $this->api('POST', 'attendance/taps', ['rows' => [$row('19:00')]])->assertStatus(409)->assertJson(['code' => 'LOCKED']);
        $this->assertSame(5, DB::connection('hris')->table('attendance_logs')->count());

        $g = $this->group('HR', 'Ordinary', ['/upload_attendance' => ['Upload']], ['member_rule' => '{"trustee":"Selected"}']);
        DB::connection('hris')->table('access_group_companies')->insert(['group_id' => $g, 'company_code' => 'J26']);
        $this->account('hr1', $g);
        $this->signIn('hr1')->assertOk();
        $this->assertSame(0, $this->api('GET', 'attendance/taps?from=2026-11-01&to=2026-11-30')->assertOk()->json('data.total'));
        $this->api('POST', 'attendance/taps', ['rows' => [$row('10:00', '2026-11-22')]])->assertStatus(422);
        $this->api('POST', 'leave/generate', ['year' => 2026])->assertStatus(403);
        $this->api('GET', 'leave/balances?year=2026')->assertStatus(403);
    }

    public function test_module_records_are_encrypted_and_follow_their_steps(): void
    {
        $this->assertGreaterThan(15, count($this->api('GET', 'modules')->assertOk()->json('data')));
        $post = fn (string $collection, array $data, ?string $no = null, ?string $request = null) => $this->api('POST', 'modules/records',
            ['collection' => $collection, 'request_id' => $request ?? (string) Str::uuid(), 'data' => $data] + ($no ? ['employee_no' => $no] : []));
        $this->master('/komponen_gaji', 'I12', []);
        $data = ['code' => 'I12', 'type' => 'Fixed amount', 'amount' => '7319555', 'from' => '2026-11-01', 'reason' => 'Rahasia pribadi'];
        $post('/cnb_exception', $data)->assertStatus(422);
        $post('/cnb_exception', ['type' => 'Other'] + $data, 'E1')->assertStatus(422);
        $request = (string) Str::uuid();
        $r = $post('/cnb_exception', $data, 'E1', $request)->assertStatus(201)->json('data');
        $this->assertSame($r['id'], $post('/cnb_exception', $data, 'E1', $request)->assertStatus(200)->json('data.id'));
        // C&B Diary has an approval (the user, 04-12-2026): it starts Open
        $this->assertSame(['Open', '7319555', 'post'], [$r['status'], $r['data']['amount'], collect($this->api('GET', 'modules')->json('data'))->firstWhere('collection', '/cnb_exception')['approval']]);
        $edit = fn (array $x, array $data) => $this->api('PUT', 'modules/records/'.$x['id'], ['version' => $x['version'], 'data' => $data]);
        $r2 = $edit($r, ['amount' => '7319556'])->assertOk()->assertJsonPath('data.data.reason', 'Rahasia pribadi')->json('data');
        $edit($r, ['amount' => '1'])->assertStatus(409);
        $raw = json_encode(DB::connection('hris')->table('module_records')->get()).json_encode(DB::connection('hris')->table('audit_logs')->get());
        foreach (['7319555', '7319556', 'Rahasia'] as $plain) {
            $this->assertStringNotContainsString($plain, $raw);
        }
        $step = fn (array $x, string $status, ?string $reason = null) => $this->api('POST', "modules/records/{$x['id']}/status", ['version' => $x['version'], 'status' => $status, 'reason' => $reason]);
        $step($r2, 'Inactive')->assertStatus(409);
        $a2 = $step($r2, 'Approved')->assertOk()->assertJsonPath('data.status', 'Approved')->json('data');
        $edit($a2, ['amount' => '2'])->assertStatus(409)->assertJson(['code' => 'STATUS']);
        $p2 = $step($a2, 'Active')->assertOk()->json('data');
        $u2 = $step($p2, 'Approved')->assertOk()->json('data');
        $p2 = $step($u2, 'Active')->assertOk()->json('data');
        $r2 = $step($p2, 'Inactive')->assertOk()->assertJsonPath('data.status', 'Inactive')->json('data');
        // "Post on approval": Approve makes it Active at once
        DB::connection('hris')->table('master_records')->insert(['collection' => '/policy', 'record_key' => 'pay', 'name' => 'pay', 'status' => 'Active', 'data' => json_encode(['post_cnb' => 'Post on approval']), 'created_at' => HrisTime::now()]);
        $q = $post('/cnb_exception', $data, 'E1')->assertStatus(201)->json('data');
        $step($q, 'Approved')->assertStatus(409);
        $step($q, 'Active')->assertOk()->assertJsonPath('data.status', 'Active');

        // a process: only an open record can be changed
        $process = array_filter($this->api('GET', 'modules')->json('data'), fn ($m) => $m['process'] && ! $m['employee']);
        $m = reset($process);
        $fill = [];
        foreach ($m['fields'] as $k => $f) {
            $fill[$k] = match ($f['type']) {
                'date' => '2026-11-20', 'money', 'num', 'pct' => '5', 'bool' => 'Yes', 'sel' => $f['options'][0], 'email' => 'a@b.co', 'ref', 'emp' => '', default => 'Teks'
            };
            if ($f['type'] === 'ref' && $f['required']) {
                $this->master($f['ref'], 'R', []);
                $fill[$k] = 'R';
            }
            if ($f['type'] === 'emp') {
                $fill[$k] = 'E1';
            }
        }
        $x = $post($m['collection'], $fill)->assertStatus(201)->assertJsonPath('data.status', 'Open')->json('data');
        $step($x, 'Rejected')->assertStatus(422);
        $step($x, 'Closed')->assertStatus(409);
        $x = $step($x, 'Approved')->assertOk()->json('data');
        $edit($x, $fill)->assertStatus(409)->assertJson(['code' => 'STATUS']);
        $x = $step($x, 'Closed')->assertOk()->json('data');
        $back = $step($step($x, 'Approved')->assertOk()->json('data'), 'Open')->assertOk()->json('data');
        // Delete: an Open record that was never approved goes; one that was approved before or a list record does not (the user, 04-12-2026)
        $del = fn (array $x) => $this->api('POST', "modules/records/{$x['id']}/delete", ['version' => $x['version']]);
        $del($back)->assertStatus(409)->assertJson(['code' => 'STATUS']);
        $del($r2)->assertStatus(409);
        $y = $post($m['collection'], $fill)->assertStatus(201)->json('data');
        $del(['version' => 99] + $y)->assertStatus(409)->assertJson(['code' => 'CHANGED']);
        $del($y)->assertOk()->assertJsonPath('data.status', 'Deleted');
        // the application account may not delete rows: the record is marked Deleted and is not read again (the user, 05-12-2026)
        $this->assertSame('Deleted', DB::connection('hris')->table('module_records')->where('id', $y['id'])->value('status'));
        $this->api('GET', 'modules/records?collection='.urlencode($m['collection']))->assertOk()->assertJsonMissing(['id' => $y['id']]);
        $this->assertSame(1, DB::connection('hris')->table('audit_logs')->where('action', 'Delete')->where('route', $m['collection'])->count());
        $post('/unknown', [])->assertStatus(422);
        $this->api('GET', 'modules/records?collection=/unknown')->assertStatus(404);
        // data of the import and settings cannot be opened here
        DB::connection('hris')->table('module_records')->insert(['collection' => 'legacy:x', 'record_key' => '1', 'status' => 'Active', 'data' => '{}', 'created_at' => HrisTime::now()]);
        $hidden = (int) DB::connection('hris')->table('module_records')->where('collection', 'legacy:x')->value('id');
        $this->api('PUT', "modules/records/$hidden", ['version' => 1, 'data' => ['a' => 'b']])->assertStatus(404);
        app(SalaryStore::class)->check(DB::connection('hris'));

        $g = $this->group('PX', 'Ordinary', ['/cnb_exception' => ['Add']], ['member_rule' => '{"trustee":"Selected"}']);
        DB::connection('hris')->table('access_group_companies')->insert(['group_id' => $g, 'company_code' => 'J26']);
        $this->account('px1', $g);
        $this->signIn('px1')->assertOk();
        $this->assertSame(['/cnb_exception'], array_column($this->api('GET', 'modules')->json('data'), 'collection'));
        $this->assertSame(0, $this->api('GET', 'modules/records?collection=/cnb_exception')->assertOk()->json('data.total'));
        $post('/cnb_exception', $data, 'E1')->assertStatus(422);
        $mine = $post('/cnb_exception', $data, 'E2')->assertStatus(201)->json('data');
        $edit($mine, $data)->assertStatus(403);
        $step($mine, 'Active')->assertStatus(403);
        $this->api('GET', 'modules/records?collection='.$m['collection'])->assertStatus(403);
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }
}
