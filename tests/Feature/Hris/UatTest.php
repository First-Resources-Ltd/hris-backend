<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\SalaryStore;
use App\Services\Hris\UatStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** All data in these tests is fictional. */
class UatTest extends HrisTestCase
{
    private const AMOUNT = '7319555';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hris.uat_mode' => true, 'hris.local_only' => true]);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->account('staff1', $this->group('STF', 'Ordinary', ['/uat_data' => ['Edit', 'Export']]));
        $this->signIn('admin1')->assertOk();
    }

    private function rec(string $collection, string $data, string $part = ''): array
    {
        return compact('collection', 'part', 'data');
    }

    private function fill(): void
    {
        DB::connection('hris')->transaction(fn () => app(UatStore::class)->fill([
            $this->rec('/personal_data_center', '[{"nik":"1","upah":'.self::AMOUNT.'}]'), $this->rec('payruns', '{"p":"2026-10"}', '2026-10')]));
    }

    private function save(int $rev, array $set, ?string $request = null)
    {
        return $this->api('POST', 'uat/save', ['rev' => $rev, 'request' => $request ?? (string) Str::uuid(), 'set' => $set]);
    }

    /** @return array<string, string> */
    private function all(): array
    {
        $state = $this->api('GET', 'uat/state')->assertOk()->json('data');
        $name = array_column(array_map(fn ($r) => [$r['id'], $r['collection'].'|'.$r['part']], $state['records']), 1, 0);
        $r = $this->api('GET', 'uat/records?ids='.implode(',', array_keys($name)))->assertOk()->json('data');
        $this->assertSame($state['rev'], $r['rev']);

        return array_combine(array_map(fn ($x) => $name[$x['id']], $r['records']), array_column($r['records'], 'data'));
    }

    public function test_data_is_saved_exactly_and_only_encrypted(): void
    {
        $this->fill();
        $text = '{"a":"  spasi  ","b":"","c":null,"d":"é 中   \\"x\\"","n":1234567.89,"m":'.self::AMOUNT.'}';
        $big = json_encode(array_fill(0, 40000, ['nik' => '00012', 'upah' => (int) self::AMOUNT]));
        $this->save(1, [$this->rec('/new_employee', $text), $this->rec('payruns', $big, '2026-11'), $this->rec('/personal_data_center', '[]')])->assertOk()->assertJsonPath('data.rev', 2);
        $this->assertSame(['/personal_data_center|' => '[]', 'payruns|2026-10' => '{"p":"2026-10"}', '/new_employee|' => $text, 'payruns|2026-11' => $big], $this->all());
        $raw = json_encode(DB::connection('hris')->table('uat_records')->get()).json_encode(DB::connection('hris')->table('audit_logs')->get());
        foreach ([self::AMOUNT, '"nik"', '\\"nik', '  spasi', '"00012"'] as $plain) {
            $this->assertStringNotContainsString($plain, $raw);
        }
        $this->assertStringNotContainsString(base64_encode(substr($text, 0, 30)), $raw);
        $this->assertSame([2, 1], [(int) DB::connection('hris')->table('uat_records')->where('collection', '/personal_data_center')->value('version'), $this->audit('Save', 'Success')]);
        $this->assertGreaterThanOrEqual(5, app(SalaryStore::class)->check(DB::connection('hris')));
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }

    public function test_moved_data_or_another_key_does_not_open(): void
    {
        $this->fill();
        $db = DB::connection('hris')->table('uat_records');
        $one = (clone $db)->where('collection', 'payruns')->value('payload_encrypted');
        (clone $db)->where('collection', '/personal_data_center')->update(['payload_encrypted' => $one]);
        $id = (clone $db)->where('collection', '/personal_data_center')->value('id');
        $r = $this->api('GET', "uat/records?ids=$id")->assertStatus(500);
        $this->assertStringNotContainsString('2026-10', $r->getContent());
        $this->expectException(RuntimeException::class);
        app(SalaryStore::class)->check(DB::connection('hris'));
    }

    public function test_an_old_revision_changes_nothing_and_a_lost_answer_is_not_saved_twice(): void
    {
        $this->fill();
        $request = (string) Str::uuid();
        $set = [$this->rec('/award_entry', '[1]')];
        $this->save(1, $set, $request)->assertOk()->assertJsonPath('data.rev', 2);
        // the answer was lost: the same request again
        $this->save(1, $set, $request)->assertOk()->assertJsonPath('data.rev', 2);
        $this->assertSame(1, $this->audit('Save', 'Success'));
        // the same id with other data, another window, and a revision from the future
        $before = DB::connection('hris')->table('uat_records')->orderBy('id')->get()->toArray();
        $this->save(1, [$this->rec('/award_entry', '[2]')], $request)->assertStatus(409)->assertJson(['code' => 'CHANGED']);
        $this->save(1, [$this->rec('/employee_loan', '[]')])->assertStatus(409);
        $this->save(9, [$this->rec('/employee_loan', '[]')])->assertStatus(409);
        $this->assertEquals($before, DB::connection('hris')->table('uat_records')->orderBy('id')->get()->toArray());
    }

    public function test_windows_that_save_at_the_same_time_never_overwrite_each_other(): void
    {
        $this->fill();
        // the other processes get the mode from their environment
        putenv('HRIS_UAT_MODE=true');
        putenv('HRIS_LOCAL_ONLY=true');
        try {
            $codes = $this->together(array_map(fn ($i) => ['uat/save', ['rev' => 1, 'request' => (string) Str::uuid(), 'set' => [$this->rec('/award_entry', "[$i]"), $this->rec('/x'.$i, "[$i]")]]], range(1, 5)));
        } finally {
            putenv('HRIS_UAT_MODE');
            putenv('HRIS_LOCAL_ONLY');
        }
        $this->assertSame([200, 409, 409, 409, 409], $codes);
        $all = $this->all();
        $this->assertCount(4, $all);
        $this->assertSame($all['/award_entry|'], end($all));
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }

    public function test_wrong_data_is_refused_completely(): void
    {
        $this->fill();
        $good = $this->rec('/award_entry', '[]');
        foreach ([[], [$good, $good], [$good, $this->rec('/x', '{bad')], [$good, $this->rec('__head', '[]')], [$good, $this->rec("a'b", '[]')], [$good, $this->rec('/x', '[]', 'a b')],
            [$good, $this->rec('', '[]')], [$good, ['collection' => '/x', 'part' => '', 'data' => ['x']]], ['a' => $good]] as $set) {
            $this->save(1, $set)->assertStatus(422);
        }
        $this->save(1, [$good], 'x')->assertStatus(422);
        $this->assertSame([3, 0], [DB::connection('hris')->table('uat_records')->count(), $this->audit('Save', 'Success')]);
        $this->api('GET', 'uat/records?ids=1;2')->assertStatus(422);
    }

    public function test_nothing_is_saved_before_the_data_is_filled_and_the_first_data_is_never_replaced(): void
    {
        $this->save(0, [$this->rec('/award_entry', '[]')])->assertStatus(409)->assertJson(['code' => 'NO_DATA']);
        $this->assertSame(0, DB::connection('hris')->table('uat_records')->count());
        $this->fill();
        $this->expectException(\DomainException::class);
        $this->fill();
    }

    public function test_only_an_administrator_in_the_uat_mode_gets_the_data(): void
    {
        $this->fill();
        $calls = [['GET', 'uat/state'], ['GET', 'uat/records?ids=1'], ['POST', 'uat/save']];
        // the modules of the server are closed in this mode
        foreach (['masters/bundle', 'employees', 'salaries?date=2026-11-30', 'transactions/types'] as $uri) {
            $this->api('GET', $uri)->assertStatus(409)->assertJson(['code' => 'UAT_MODE']);
        }
        $this->signIn('staff1')->assertOk();
        foreach ($calls as [$method, $uri]) {
            $this->api($method, $uri, $method === 'POST' ? ['rev' => 1, 'request' => (string) Str::uuid(), 'set' => [$this->rec('/x', '[]')]] : [])->assertStatus(403);
        }
        $this->assertSame(3, $this->audit('Access', 'Denied'));
        // a request from another page has no token
        $this->signIn('admin1')->assertOk();
        $this->api('POST', 'uat/save', ['rev' => 1], ['X-CSRF-Token' => 'x'])->assertStatus(403);
        // only on this computer, and only when the mode is on
        foreach ([[false, true], [true, false]] as [$mode, $local]) {
            config(['hris.uat_mode' => $mode, 'hris.local_only' => $local]);
            foreach ($calls as [$method, $uri]) {
                $this->api($method, $uri)->assertStatus(409)->assertJson(['code' => 'UAT_MODE']);
            }
            $this->api('GET', 'transactions/types')->assertOk();
        }
        $this->token = null;
        config(['hris.uat_mode' => true, 'hris.local_only' => true]);
        $this->api('GET', 'uat/state')->assertStatus(401);
        $this->assertSame(3, DB::connection('hris')->table('uat_records')->count());
    }
}
