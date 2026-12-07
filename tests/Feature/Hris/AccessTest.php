<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\EmployeeScope;
use App\Services\Hris\HrisTime;
use App\Services\Hris\PasswordService;
use App\Services\Hris\SessionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class AccessTest extends HrisTestCase
{
    private function userBody(int $group, array $more = []): array
    {
        return $more + ['name' => 'New Person', 'employee_no' => $this->person(), 'group_id' => $group, 'is_admin_view' => false, 'status' => 'Active'];
    }

    private function groupBody(array $more = []): array
    {
        return $more + ['name' => 'Group', 'member_rule' => ['member' => 'User', 'trustee' => 'Selected'],
            'criteria' => ['org' => false, 'jl' => false, 'loc' => true, 'dep' => false], 'data_scope' => ['loc' => ['KP01'], 'jl' => [], 'org' => []],
            'companies' => ['O01'], 'menus' => [['route' => '/new_employee', 'buttons' => ['Add', 'Export']], ['route' => '/audit_trail', 'buttons' => ['Export']]], 'status' => 'Active'];
    }

    public function test_only_the_given_menu_and_button_are_allowed(): void
    {
        Route::middleware(['hris.session', 'hris.access:/new_employee,Post'])->get('hris-api/test-post', fn () => 'ok');
        Route::middleware(['hris.session', 'hris.access:/new_employee,Add'])->get('hris-api/test-add', fn () => 'ok');
        Route::middleware(['hris.session', 'hris.access:/payroll_process'])->get('hris-api/test-menu', fn () => 'ok');
        $g = $this->group('G', 'Ordinary', ['/new_employee' => ['Add'], '/loan' => ['Add']]);
        $this->account('u1', $g, ['extra_menus' => '["/payroll_process"]', 'extra_menu_release' => '["/loan"]']);
        $this->signIn('u1')->assertJsonPath('data.menus', ['/new_employee' => ['Add'], '/payroll_process' => []]);
        $this->api('GET', 'test-add')->assertOk();
        $this->api('GET', 'test-menu')->assertOk();
        $this->api('GET', 'test-post')->assertStatus(403)->assertJson(['code' => 'NO_ACCESS']);
        foreach (['users', 'access-groups', 'settings/security', 'audit-logs'] as $uri) {
            $this->api('GET', $uri)->assertStatus(403);
        }
        $this->api('POST', 'users', ['user_id' => 'x'] + $this->userBody($g))->assertStatus(403);
        $this->assertSame(6, $this->audit('Access', 'Denied'));
        $this->assertSame(1, DB::connection('hris')->table('users')->count());
    }

    public function test_data_scope_follows_the_group_and_the_exceptions(): void
    {
        $g = $this->group('G', 'Ordinary', [], ['member_rule' => '{"trustee":"Selected"}', 'criteria' => '{"loc":true,"jl":false,"dep":false}', 'data_scope' => '{"loc":["KP01","KP02"]}']);
        DB::connection('hris')->table('access_group_companies')->insert(['group_id' => $g, 'company_code' => 'O01']);
        $id = $this->account('u1', $g, ['extra_data_scope' => '{"add":{"loc":["PR01"]},"rem":{"loc":["KP02"]}}']);
        $access = app(AccessService::class);
        $user = app(SessionService::class)->userQuery()->where('u.id', $id)->first();
        $scope = $access->dataScope($user);
        $this->assertSame(['KP01', 'PR01'], $scope['loc']);
        $e = fn (string $co, string $loc) => ['company' => $co, 'location' => $loc, 'level' => 'C1', 'department' => 'D1'];
        $this->assertTrue($access->seesEmployee($scope, $e('O01', 'PR01')));
        $this->assertFalse($access->seesEmployee($scope, $e('O01', 'KP02')));
        $this->assertFalse($access->seesEmployee($scope, $e('J26', 'KP01')));
        // "selected companies" without a company shows nothing; own department without its list shows nothing
        $this->assertFalse($access->seesEmployee(['companies' => []] + $scope, $e('O01', 'KP01')));
        $this->assertFalse($access->seesEmployee(['dep' => true] + $scope, $e('O01', 'KP01')));
        $this->assertTrue($access->seesEmployee(['dep' => true] + $scope, $e('O01', 'KP01'), ['D1']));
    }

    public function test_an_administrator_manages_users_and_the_password_is_shown_once(): void
    {
        $adm = $this->group('ADM', 'Administrator');
        $this->account('admin1', $adm);
        $g = $this->group('G');
        $this->signIn('admin1');
        [$t, $c] = [$this->token, $this->csrf];
        $r = $this->api('POST', 'users', ['user_id' => 'new.user'] + $this->userBody($g))->assertStatus(201);
        $id = $r->json('data.user.id');
        $password = $r->json('data.one_time_password');
        $this->assertGreaterThanOrEqual(16, strlen($password));
        $this->api('POST', 'users', ['user_id' => 'NEW.USER'] + $this->userBody($g))->assertStatus(409)->assertJson(['code' => 'DUPLICATE']);
        $list = $this->api('GET', 'users')->assertOk()->getContent();
        $logs = json_encode(DB::connection('hris')->table('audit_logs')->get());
        foreach ([$list, $logs] as $text) {
            $this->assertStringNotContainsString('argon2', $text);
            $this->assertStringNotContainsString(json_encode($password), $text);
        }
        // a new user is Open until it is activated
        $this->signIn('new.user', $password)->assertStatus(403);
        DB::connection('hris')->table('users')->where('id', $id)->update(['status' => 'Active']);
        $this->signIn('new.user', $password)->assertOk()->assertJsonPath('data.must_change_password', true);
        $userToken = $this->token;

        [$this->token, $this->csrf] = [$t, $c];
        $this->api('PUT', "users/$id", $this->userBody($g, ['version' => 1, 'status' => 'Inactive', 'reason' => 'Left the company']))->assertOk()->assertJsonPath('data.version', 2);
        $this->api('PUT', "users/$id", $this->userBody($g, ['version' => 1]))->assertStatus(409)->assertJson(['code' => 'CHANGED']);
        $this->token = $userToken;
        $this->api('GET', 'auth/me')->assertStatus(401);

        [$this->token, $this->csrf] = [$t, $c];
        $this->api('PUT', "users/$id", $this->userBody($g, ['version' => 2]))->assertOk();
        $new = $this->api('POST', "users/$id/reset-password", ['version' => 3])->assertOk()->json('data.one_time_password');
        $this->signIn('new.user', $password)->assertStatus(401);
        $this->signIn('new.user', $new)->assertOk();
    }

    /** Every user ID belongs to an employee; from the day after the effective date of the termination it cannot sign in (the user, 05-12-2026) */
    public function test_a_user_id_stops_the_day_after_the_employee_leaves(): void
    {
        $adm = $this->group('ADM', 'Administrator');
        $this->account('admin1', $adm, ['employee_no' => $this->person('A1')]);
        $this->account('leaver', $adm, ['employee_no' => $this->person('L1', HrisTime::today())]);
        $this->signIn('leaver')->assertOk();   // the last day still works
        $this->api('GET', 'auth/me')->assertOk();
        DB::connection('hris')->table('employees')->where('employee_no', 'L1')->update(['resign_date' => date('Y-m-d', strtotime(HrisTime::today().' -1 day'))]);
        $this->api('GET', 'auth/me')->assertStatus(401);   // the open session ends too
        $this->signIn('leaver')->assertStatus(403)->assertJsonPath('code', 'LEFT');

        // the last working day counts when it comes before the effective date; a rehired (Active) employee is not stopped
        $yesterday = date('Y-m-d', strtotime(HrisTime::today().' -1 day'));
        $this->account('early', $adm, ['employee_no' => $this->person('L2', date('Y-m-d', strtotime(HrisTime::today().' +30 day')))]);
        DB::connection('hris')->table('employees')->where('employee_no', 'L2')->update(['last_working_date' => $yesterday]);
        $this->signIn('early')->assertStatus(403)->assertJsonPath('code', 'LEFT');
        $this->account('back', $adm, ['employee_no' => $this->person('R1')]);
        DB::connection('hris')->table('employees')->where('employee_no', 'R1')->update(['join_date' => '2021-01-04', 'resign_date' => '2020-06-30', 'last_working_date' => '2020-06-29']);
        $this->signIn('back')->assertOk();

        $this->signIn('admin1')->assertOk();
        $g = $this->group('G');
        $this->api('POST', 'users', ['user_id' => 'x1'] + $this->userBody($g, ['employee_no' => 'NOPE']))->assertStatus(422)->assertJsonValidationErrors('employee_no');
        $this->api('POST', 'users', ['user_id' => 'x2'] + $this->userBody($g, ['employee_no' => 'L1']))->assertStatus(422)->assertJsonValidationErrors('employee_no');
        $body = $this->userBody($g);
        unset($body['employee_no']);
        $this->api('POST', 'users', ['user_id' => 'x3'] + $body)->assertStatus(422)->assertJsonValidationErrors('employee_no');

        // the user ID of a leaver, or an old one without an employee, can always be closed (Inactive), never opened again
        $leaver = DB::connection('hris')->table('users')->where('user_id', 'leaver')->first();
        $close = ['version' => $leaver->version, 'name' => 'Leaver', 'employee_no' => 'L1', 'group_id' => $adm, 'is_admin_view' => false, 'status' => 'Inactive', 'reason' => 'Resigned'];
        $this->api('PUT', "users/$leaver->id", $close)->assertOk()->assertJsonPath('data.status', 'Inactive');
        $this->api('PUT', "users/$leaver->id", ['version' => $leaver->version + 1, 'status' => 'Active', 'reason' => null] + $close)->assertStatus(422)->assertJsonValidationErrors('employee_no');
        $old = $this->account('old', $adm);
        DB::connection('hris')->table('users')->where('id', $old)->update(['employee_no' => null]);
        $this->api('PUT', "users/$old", ['version' => DB::connection('hris')->table('users')->where('id', $old)->value('version'), 'name' => 'Old', 'group_id' => $adm, 'is_admin_view' => false,
            'status' => 'Inactive', 'reason' => 'No employee'])->assertOk();
    }

    public function test_hris_always_keeps_an_administrator(): void
    {
        $adm = $this->group('ADM', 'Administrator', [], ['is_core' => true]);
        $g = $this->group('G');
        $id = $this->account('admin1', $adm);
        $this->signIn('admin1');
        $this->api('PUT', "users/$id", $this->userBody($adm, ['version' => 1, 'status' => 'Inactive']))->assertStatus(422);
        $this->api('PUT', "users/$id", $this->userBody($g, ['version' => 1]))->assertStatus(422);
        $this->api('PUT', "access-groups/$adm", $this->groupBody(['version' => 1, 'status' => 'Inactive']))->assertStatus(422);
        $this->assertSame(1, (int) DB::connection('hris')->table('users')->where('id', $id)->value('version'));
        $this->api('GET', 'users')->assertOk();
    }

    public function test_groups_are_saved_completely_or_not_at_all(): void
    {
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1');
        $r = $this->api('POST', 'access-groups', $this->groupBody(['code' => 'HRX', 'type' => 'Ordinary']))->assertStatus(201);
        $id = $r->json('data.id');
        $r->assertJsonPath('data.companies', ['O01'])->assertJsonPath('data.menus.1', ['route' => '/new_employee', 'buttons' => ['Add', 'Export']]);
        $this->api('PUT', "access-groups/$id", $this->groupBody(['version' => 9, 'menus' => [], 'companies' => []]))->assertStatus(409);
        $this->assertSame(2, DB::connection('hris')->table('access_group_menus')->where('group_id', $id)->count());
        $this->api('PUT', "access-groups/$id", $this->groupBody(['version' => 1, 'menus' => [['route' => '/loan', 'buttons' => ['Fly']]]]))->assertStatus(422)->assertJson(['code' => 'INVALID']);
        $this->account('member', $id);
        [$t, $c] = [$this->token, $this->csrf];
        $this->signIn('member')->assertOk();
        $this->api('GET', 'audit-logs')->assertOk();
        $member = $this->token;
        [$this->token, $this->csrf] = [$t, $c];
        $this->api('PUT', "access-groups/$id", $this->groupBody(['version' => 1, 'menus' => [], 'companies' => [], 'status' => 'Inactive']))->assertOk()->assertJsonPath('data.menus', []);
        $this->token = $member;
        $this->api('GET', 'audit-logs')->assertStatus(401);

        // a group with users is not deleted; an empty one is, with its rights (the user, 05-12-2026)
        [$this->token, $this->csrf] = [$t, $c];
        $this->api('POST', "access-groups/$id/delete", ['version' => 2])->assertStatus(409)->assertJson(['code' => 'USED']);
        $e = $this->api('POST', 'access-groups', $this->groupBody(['code' => 'EMPTY', 'type' => 'Ordinary']))->assertStatus(201)->json('data');
        $this->api('POST', "access-groups/{$e['id']}/delete", ['version' => $e['version']])->assertOk();
        $this->assertFalse(DB::connection('hris')->table('access_groups')->where('code', 'EMPTY')->exists());
        $this->assertSame(0, DB::connection('hris')->table('access_group_menus')->where('group_id', $e['id'])->count());
        $own = DB::connection('hris')->table('users')->where('user_id', 'admin1')->value('group_id');
        $this->api('POST', "access-groups/$own/delete", ['version' => 1])->assertStatus(422);
    }

    public function test_security_settings_are_checked_versioned_and_used(): void
    {
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1');
        $v = ['min' => 10, 'complex' => 'Yes', 'lock' => 5, 'exp' => 0, 'sess' => 45];
        $this->api('PUT', 'settings/security', $v + ['version' => 1])->assertOk()->assertJsonPath('data.version', 2);
        $this->api('PUT', 'settings/security', $v + ['version' => 1])->assertStatus(409);
        $this->api('PUT', 'settings/security', ['min' => 4, 'version' => 2] + $v)->assertStatus(422);
        $this->api('GET', 'auth/me')->assertJsonPath('data.idle_minutes', 45);
    }

    public function test_changed_or_removed_audit_rows_are_found(): void
    {
        $this->account('u1', $this->group('G'));
        for ($i = 0; $i < 2; $i++) {
            $this->signIn('u1', 'wrong');
        }
        $this->signIn('u1');
        $audit = app(AuditService::class);
        $this->assertSame(['rows' => 3, 'problem' => null], $audit->verify());
        $db = DB::connection('hris')->table('audit_logs');
        $ids = (clone $db)->orderBy('id')->pluck('id');
        (clone $db)->where('id', $ids[1])->update(['detail' => 'changed']);
        $this->assertStringContainsString((string) $ids[1], $audit->verify()['problem']);
        (clone $db)->where('id', $ids[1])->update(['detail' => 'Wrong password']);
        $this->assertNull($audit->verify()['problem']);
        (clone $db)->where('id', $ids[2])->delete();
        $this->assertNotNull($audit->verify()['problem']);
    }

    public function test_user_access_as_in_crystal(): void
    {
        $db = DB::connection('hris');
        foreach ([['O01', 'KP01', 'J1'], ['O02', 'KP02', 'J2']] as $i => [$co, $loc, $title]) {
            $db->table('employees')->insert(['employee_no' => 'E'.$i, 'full_name' => 'Person '.$i, 'employment_status' => 'Active', 'company_code' => $co, 'department_code' => 'D1',
                'job_title_code' => $title, 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => $loc, 'payroll_location_code' => $loc, 'join_date' => '2026-01-01', 'created_at' => HrisTime::now()]);
        }
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();

        // Company Administrator: every menu, the data of its companies only
        $this->api('POST', 'access-groups', $this->groupBody(['code' => 'CA', 'type' => 'Company Administrator', 'companies' => []]))->assertStatus(422);
        $ca = $this->api('POST', 'access-groups', $this->groupBody(['code' => 'CA', 'type' => 'Company Administrator', 'companies' => ['O02']]))->assertStatus(201)->json('data.id');
        // Non User: the members are the employees who meet the criteria; no user joins it
        $nu = $this->api('POST', 'access-groups', $this->groupBody(['code' => 'NU', 'type' => 'Ordinary', 'member_rule' => ['member' => 'Non User', 'trustee' => 'All',
            'criteria' => [['kind' => 'job_title', 'code' => 'J2']]]]))->assertStatus(201)->json('data.id');
        $this->assertSame(['E1'], array_column($this->api('GET', "access-groups/$nu/members")->assertOk()->json('data'), 'employee_no'));
        $this->api('POST', 'users', ['user_id' => 'nu.user'] + $this->userBody($nu))->assertStatus(422);

        // a new user is Open until Activate; the user ID may expire; Payroll = No keeps the payroll menus away
        $r = $this->api('POST', 'users', ['user_id' => 'ca.user'] + $this->userBody($ca, ['payroll' => false]))->assertStatus(201);
        $this->assertSame('Open', $r->json('data.user.status'));
        $id = $r->json('data.user.id');
        $db->table('users')->where('id', $id)->update(['password_hash' => app(PasswordService::class)->hash(self::PASSWORD), 'must_change_password' => false, 'password_changed_at' => HrisTime::now()]);
        $this->signIn('ca.user')->assertStatus(403);
        $this->signIn('admin1')->assertOk();
        $body = fn (array $more) => $this->userBody($ca, $more + ['payroll' => false, 'version' => (int) $db->table('users')->where('id', $id)->value('version')]);
        $this->api('PUT', "users/$id", $body(['status' => 'Active', 'expires_on' => '2020-01-01']))->assertOk();
        $this->signIn('ca.user')->assertStatus(403)->assertJson(['code' => 'EXPIRED']);
        $this->signIn('admin1')->assertOk();
        $this->api('PUT', "users/$id", $body(['status' => 'Open']))->assertStatus(422);
        $this->api('PUT', "users/$id", $body(['status' => 'Active', 'expires_on' => null]))->assertOk();
        $me = $this->signIn('ca.user')->assertOk()->json('data.menus');
        $this->assertArrayHasKey('/new_employee', $me);
        $this->assertArrayNotHasKey('/payroll_process', $me);
        $user = app(SessionService::class)->userQuery()->where('u.user_id', 'ca.user')->first();
        $this->assertSame(['E1'], app(EmployeeScope::class)->employees($user)->pluck('employee_no')->all());
    }
}
