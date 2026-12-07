<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;

/** User Manager and Security Policy as in Blue (the user, 05-12-2026). */
class UserSecurityBlueTest extends HrisTestCase
{
    private function policy(array $more): void
    {
        DB::connection('hris')->table('settings')->where('setting_key', 'security')
            ->update(['value' => json_encode(array_merge(config('hris.security_default'), $more))]);
    }

    public function test_a_new_password_differs_from_the_last_ones_and_is_not_weak_or_the_nik(): void
    {
        $this->policy(['hist' => 3, 'weak' => ['merauke']]);
        $this->account('u1', $this->group('ADM', 'Administrator'), ['employee_no' => '9900000004', 'name' => 'Rina Sari']);
        $this->signIn('u1')->assertOk();
        $change = function (string $new, string $now) {
            $r = $this->api('POST', 'auth/password', ['current_password' => $now, 'password' => $new]);
            if ($r->status() === 200) {
                $this->useSession($r);
            }

            return $r;
        };

        $change('Password#2026', self::PASSWORD)->assertStatus(422)->assertJsonPath('code', 'PASSWORD_RULE');
        $change('Merauke#2026', self::PASSWORD)->assertStatus(422)->assertJsonPath('code', 'PASSWORD_RULE');
        $change('Ab#9900000004x', self::PASSWORD)->assertStatus(422)->assertJsonPath('message', 'Do not use your employee number (NIK).');

        $change('First#Value81', self::PASSWORD)->assertOk();
        $change('Second#Value82', 'First#Value81')->assertOk();
        // the one before the current one and the first one are still among the last 3
        $change('First#Value81', 'Second#Value82')->assertStatus(422)->assertJsonPath('message', 'Use a password that differs from your last 3 passwords.');
        $change(self::PASSWORD, 'Second#Value82')->assertStatus(422);
        $change('Third#Value83', 'Second#Value82')->assertOk();
        // now the first of the user (self::PASSWORD) is older than the last 3
        $change(self::PASSWORD, 'Third#Value83')->assertOk();
        $this->assertLessThanOrEqual(12, DB::connection('hris')->table('password_history')->count());
    }

    public function test_the_lock_lasts_the_minutes_of_the_policy_and_unblock_ends_it(): void
    {
        $this->policy(['lock' => 2, 'lockmin' => 60]);
        $adm = $this->group('ADM', 'Administrator');
        $this->account('admin', $adm);
        $id = $this->account('u2', $this->group('ORD', 'Ordinary', ['/agama' => []]));
        $this->signIn('u2', 'Wrong#Value1')->assertStatus(401);
        $this->signIn('u2', 'Wrong#Value2');
        $until = DB::connection('hris')->table('users')->where('id', $id)->value('locked_until');
        $this->assertNotNull($until);
        $this->assertGreaterThan(strtotime(HrisTime::now().' UTC') + 50 * 60, strtotime($until.' UTC'));

        $this->signIn('admin')->assertOk();
        $v = DB::connection('hris')->table('users')->where('id', $id)->value('version');
        $this->api('POST', "users/$id/unblock", ['version' => $v])->assertOk()->assertJsonPath('data.locked_until', null);
        $this->signIn('u2')->assertOk();
    }

    public function test_a_user_made_inactive_needs_a_reason(): void
    {
        $adm = $this->group('ADM', 'Administrator');
        $ord = $this->group('ORD', 'Ordinary', ['/agama' => []]);
        $this->account('admin', $adm);
        $id = $this->account('u3', $ord);
        $this->signIn('admin')->assertOk();
        $body = fn (string $status, ?string $reason) => ['version' => DB::connection('hris')->table('users')->where('id', $id)->value('version'), 'name' => 'U3', 'employee_no' => $this->person('U3'),
            'group_id' => $ord, 'is_admin_view' => false, 'status' => $status, 'reason' => $reason];
        $this->api('PUT', "users/$id", $body('Inactive', null))->assertStatus(422)->assertJsonPath('code', 'REASON');
        $this->api('PUT', "users/$id", $body('Inactive', 'Resigned in November'))->assertOk()->assertJsonPath('data.inactive_reason', 'Resigned in November');
        $this->api('PUT', "users/$id", $body('Active', null))->assertOk()->assertJsonPath('data.inactive_reason', null);
    }

    public function test_a_user_administers_only_the_users_of_its_groups_and_gives_no_more_rights(): void
    {
        $adm = $this->group('ADM', 'Administrator');
        $hr = $this->group('HR', 'Ordinary', ['/agama' => []]);
        $site = $this->group('SITE', 'Ordinary', ['/agama' => []]);
        $pay = $this->group('PAY', 'Ordinary', ['/agama' => []]);
        $this->account('admin', $adm);
        $lead = $this->account('lead', $hr, ['payroll' => false]);
        $s1 = $this->account('s1', $site);
        $p1 = $this->account('p1', $pay);

        // only an Administrator sets it, and only ordinary groups
        $this->signIn('admin')->assertOk();
        $ver = fn (int $id) => DB::connection('hris')->table('users')->where('id', $id)->value('version');
        $lb = fn (array $groups) => ['version' => $ver($lead), 'name' => 'Lead', 'employee_no' => $this->person('L1'), 'group_id' => $hr, 'is_admin_view' => false, 'status' => 'Active', 'payroll' => false, 'admin_groups' => $groups];
        $this->api('PUT', "users/$lead", $lb([$adm]))->assertStatus(422)->assertJsonPath('code', 'ADMIN_GROUPS');
        $this->api('PUT', "users/$lead", $lb([$site]))->assertOk()->assertJsonPath('data.admin_groups', [$site]);

        $this->signIn('lead')->assertOk()->assertJsonPath('data.user_admin', 'groups');
        $this->api('GET', 'users')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.user_id', 's1');
        $this->api('GET', 'users/groups')->assertOk()->assertJsonPath('data', [['id' => $site, 'code' => 'SITE', 'name' => 'SITE', 'type' => 'Ordinary', 'status' => 'Active']]);
        $this->api('GET', 'access-groups')->assertStatus(403);
        $this->api('POST', "users/$p1/reset-password", ['version' => $ver($p1)])->assertStatus(404);
        $this->api('POST', "users/$lead/unblock", ['version' => $ver($lead)])->assertStatus(404);
        $this->api('POST', "users/$s1/reset-password", ['version' => $ver($s1)])->assertOk();

        // a move to a group it does not administer, or more rights than the group, are refused or ignored
        $sb = fn (int $g) => ['version' => $ver($s1), 'name' => 'S1', 'employee_no' => $this->person(), 'group_id' => $g, 'is_admin_view' => true, 'status' => 'Active', 'payroll' => true,
            'extra_menus' => ['/user_manager'], 'admin_groups' => [$site]];
        $this->api('PUT', "users/$s1", $sb($pay))->assertStatus(422)->assertJsonPath('code', 'GROUP');
        $this->api('PUT', "users/$s1", $sb($site))->assertOk()->assertJsonPath('data.extra_menus', null)->assertJsonPath('data.admin_groups', null)
            ->assertJsonPath('data.is_admin_view', false);
        $r = $this->api('POST', 'users', ['user_id' => 's2', 'name' => 'S2', 'employee_no' => $this->person('U2'), 'group_id' => $site, 'is_admin_view' => false, 'status' => 'Open', 'payroll' => true])->assertStatus(201);
        $this->assertFalse($r->json('data.user.payroll'));
        $this->api('POST', 'users', ['user_id' => 's3', 'name' => 'S3', 'employee_no' => $this->person('U3'), 'group_id' => $hr, 'is_admin_view' => false, 'status' => 'Open'])->assertStatus(422);
    }

    public function test_the_policy_keeps_the_blue_settings_and_warns_before_the_expiry(): void
    {
        $this->account('admin', $this->group('ADM', 'Administrator'), ['password_changed_at' => gmdate('Y-m-d H:i:s', time() - 85 * 86400)]);
        $this->signIn('admin')->assertOk()->assertJsonPath('data.password_days_left', 5)->assertJsonPath('data.user_admin', 'all');
        $s = $this->api('GET', 'settings/security')->assertOk()->json('data');
        $this->api('PUT', 'settings/security', ['version' => $s['version'], 'min' => 10, 'complex' => 'Yes', 'lock' => 3, 'exp' => 90, 'sess' => 30,
            'hist' => 4, 'warn' => 3, 'lockmin' => 30, 'weak' => [' Merauke ', 'merauke', 'Sugar']])->assertOk()
            ->assertJsonPath('data.value.weak', ['merauke', 'sugar'])->assertJsonPath('data.value.hist', 4);
        // a screen that sends only the old fields keeps the new ones
        $this->api('PUT', 'settings/security', ['version' => $s['version'] + 1, 'min' => 10, 'complex' => 'Yes', 'lock' => 3, 'exp' => 90, 'sess' => 30])->assertOk()
            ->assertJsonPath('data.value.lockmin', 30)->assertJsonPath('data.value.weak', ['merauke', 'sugar']);
        $this->signIn('admin')->assertOk()->assertJsonPath('data.password_days_left', null);
    }
}
