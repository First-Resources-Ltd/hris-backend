<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;

class AuthTest extends HrisTestCase
{
    public function test_without_a_session_everything_is_refused(): void
    {
        foreach (['auth/me', 'users', 'access-groups', 'settings/security', 'audit-logs'] as $uri) {
            $this->getJson('/hris-api/'.$uri)->assertStatus(401)->assertJson(['code' => 'SIGN_IN']);
        }
        $this->postJson('/hris-api/users', [])->assertStatus(401);
    }

    public function test_sign_in_gives_a_safe_cookie_and_keeps_only_hashes(): void
    {
        $this->account('u1', $this->group('ADM', 'Administrator'));
        $r = $this->signIn('U1')->assertOk()->assertJsonPath('data.user_id', 'u1')->assertJsonPath('data.menus', null);
        $cookie = $r->getCookie('hris_session', false);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('strict', $cookie->getSameSite());
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $row = (array) DB::connection('hris')->table('user_sessions')->first();
        $this->assertSame(hash('sha256', $this->token), $row['id']);
        $this->assertStringNotContainsString($this->token, json_encode($row));
        $this->assertStringNotContainsString($this->csrf, json_encode($row));
        $this->assertStringStartsWith('$argon2id$', DB::connection('hris')->table('users')->value('password_hash'));
        $this->api('GET', 'auth/me')->assertOk()->assertJsonPath('data.csrf_token', $this->csrf);
    }

    public function test_wrong_password_and_unknown_user_get_the_same_answer(): void
    {
        $this->account('u1', $this->group('G'));
        $a = $this->signIn('u1', 'wrong')->assertStatus(401)->json();
        $b = $this->signIn('nobody', 'wrong')->assertStatus(401)->json();
        $this->assertSame($a, $b);
        $this->signIn("u1' or '1'='1", 'wrong')->assertStatus(401);
        $this->assertSame(3, $this->audit('Login', 'Failed'));
        $this->assertStringNotContainsString('wrong', strtolower(json_encode(DB::connection('hris')->table('audit_logs')->get(['before_value', 'after_value']))));
    }

    public function test_the_account_is_locked_and_opens_again_after_the_time(): void
    {
        $id = $this->account('u1', $this->group('G'));
        for ($i = 0; $i < 3; $i++) {
            $this->signIn('u1', 'wrong')->assertStatus(401);
        }
        $this->signIn('u1')->assertStatus(423)->assertJson(['code' => 'LOCKED']);
        $this->assertSame(0, DB::connection('hris')->table('user_sessions')->count());
        DB::connection('hris')->table('users')->where('id', $id)->update(['locked_until' => HrisTime::addMinutes(-1)]);
        $this->signIn('u1')->assertOk();
        $this->assertNull(DB::connection('hris')->table('users')->value('locked_until'));
    }

    public function test_an_inactive_account_or_group_cannot_sign_in(): void
    {
        $this->account('off', $this->group('G1'), ['status' => 'Inactive']);
        $this->account('offgroup', $this->group('G2', 'Ordinary', [], ['status' => 'Inactive']));
        $this->account('nopass', $this->group('G3'), ['password_hash' => null]);
        $this->signIn('off')->assertStatus(403)->assertJson(['code' => 'INACTIVE']);
        $this->signIn('offgroup')->assertStatus(403);
        $this->signIn('nopass')->assertStatus(401);
        $this->signIn('nopass', '')->assertStatus(422);
        $this->assertSame(0, DB::connection('hris')->table('user_sessions')->count());
    }

    public function test_a_session_ends_after_no_activity_after_12_hours_and_when_the_account_is_inactive(): void
    {
        $id = $this->account('u1', $this->group('G'));
        $s = fn () => DB::connection('hris')->table('user_sessions')->where('id', hash('sha256', $this->token));

        $this->signIn('u1');
        $s()->update(['last_activity_at' => HrisTime::addMinutes(-29)]);
        $this->api('GET', 'auth/me')->assertOk();
        $this->assertGreaterThan(HrisTime::addMinutes(-1), $s()->value('last_activity_at'));
        $s()->update(['last_activity_at' => HrisTime::addMinutes(-31)]);
        $this->api('GET', 'auth/me')->assertStatus(401)->assertJson(['code' => 'SESSION_EXPIRED']);
        $this->api('GET', 'auth/me')->assertStatus(401)->assertJson(['code' => 'SIGN_IN']);

        $this->signIn('u1');
        $this->assertEqualsWithDelta(12 * 3600, strtotime($s()->value('expires_at')) - strtotime(HrisTime::now()), 5);
        $s()->update(['expires_at' => HrisTime::addMinutes(-1)]);
        $this->api('GET', 'auth/me')->assertStatus(401);

        $this->signIn('u1');
        DB::connection('hris')->table('users')->where('id', $id)->update(['status' => 'Inactive']);
        $this->api('GET', 'auth/me')->assertStatus(401);
        $this->assertNotNull($s()->value('revoked_at'));
        $this->assertSame(3, $this->audit('Logout', 'Success'));
    }

    public function test_sign_out_ends_the_session_on_the_server(): void
    {
        $this->account('u1', $this->group('G'));
        $this->signIn('u1');
        $this->api('POST', 'auth/logout')->assertOk();
        $this->api('GET', 'auth/me')->assertStatus(401);
    }

    public function test_changes_need_the_token_and_the_address_of_hris(): void
    {
        $this->account('u1', $this->group('G'));
        $this->postJson('/hris-api/auth/login', ['user_id' => 'u1', 'password' => self::PASSWORD], ['Origin' => 'https://example.test'])->assertStatus(403)->assertJson(['code' => 'ORIGIN']);
        $this->post('/hris-api/auth/login', ['user_id' => 'u1', 'password' => self::PASSWORD])->assertStatus(415);
        $this->signIn('u1');
        $this->api('POST', 'auth/logout', [], ['X-CSRF-Token' => 'x'])->assertStatus(403)->assertJson(['code' => 'CSRF']);
        $this->api('POST', 'auth/logout', [], ['Origin' => 'null'])->assertStatus(403);
        $this->api('GET', 'auth/me')->assertOk();
        $this->api('POST', 'auth/logout', [], ['Origin' => config('hris.origin')])->assertOk();
    }

    public function test_the_first_password_must_be_changed_and_old_sessions_end(): void
    {
        $this->account('u1', $this->group('ADM', 'Administrator'), ['must_change_password' => true]);
        $this->signIn('u1')->assertJsonPath('data.must_change_password', true)->assertJsonPath('data.menus', []);
        [$oldToken, $oldCsrf] = [$this->token, $this->csrf];
        $this->api('GET', 'users')->assertStatus(403)->assertJson(['code' => 'PASSWORD_CHANGE']);
        $change = fn (string $new, string $now = self::PASSWORD) => $this->api('POST', 'auth/password', ['current_password' => $now, 'password' => $new]);
        $change('Other#Value8', 'wrong')->assertStatus(422)->assertJson(['code' => 'WRONG']);
        foreach (['Ab#1', 'alllowercase1#', self::PASSWORD, 'xxU1#yyyyy9', 'myTEST#5555'] as $bad) {
            $change($bad)->assertStatus(422)->assertJson(['code' => 'PASSWORD_RULE']);
        }
        $r = $change('Other#Value8')->assertOk()->assertJsonPath('data.must_change_password', false)->assertJsonPath('data.menus', null);
        $this->useSession($r);
        $this->assertNotSame($oldToken, $this->token);
        $this->api('GET', 'users')->assertOk();
        [$this->token, $this->csrf] = [$oldToken, $oldCsrf];
        $this->api('GET', 'auth/me')->assertStatus(401);
        $this->signIn('u1')->assertStatus(401);
        $this->signIn('u1', 'Other#Value8')->assertOk();
        // the password again before a salary slip shows
        $this->api('POST', 'auth/confirm', ['password' => 'wrong-one', 'purpose' => 'Salary slip'])->assertStatus(422)->assertJson(['code' => 'WRONG']);
        $this->api('POST', 'auth/confirm', ['password' => 'Other#Value8', 'purpose' => 'Salary slip'])->assertOk()->assertJsonPath('data.confirmed', true);
    }

    public function test_an_expired_password_must_be_changed(): void
    {
        $this->account('u1', $this->group('ADM', 'Administrator'), ['password_changed_at' => HrisTime::addMinutes(-91 * 1440)]);
        $this->signIn('u1')->assertOk()->assertJsonPath('data.must_change_password', true);
        $this->api('GET', 'users')->assertStatus(403)->assertJson(['code' => 'PASSWORD_CHANGE']);
    }

    public function test_too_many_attempts_from_one_computer_are_refused(): void
    {
        config(['hris.login_per_minute' => 4]);
        for ($i = 0; $i < 4; $i++) {
            $this->signIn('nobody'.$i, 'wrong')->assertStatus(401);
        }
        $this->signIn('nobody', 'wrong')->assertStatus(429);
    }

    public function test_good_logins_from_one_office_address_are_not_limited(): void
    {
        config(['hris.login_per_minute' => 3]);
        $this->account('u1', $this->group('ADM', 'Administrator'));
        for ($i = 0; $i < 6; $i++) {
            $this->signIn('u1')->assertOk();
        }
        $this->signIn('nobody', 'wrong')->assertStatus(401);
        config(['hris.login_all_per_minute' => 7]);
        $this->signIn('u1')->assertStatus(429);
    }

    public function test_a_database_error_shows_no_sql_or_data(): void
    {
        config(['hris.audit_key' => null]);
        $this->account('u1', $this->group('G'));
        $body = $this->signIn('u1')->assertStatus(500)->getContent();
        $this->assertStringNotContainsStringIgnoringCase('select', $body);
        $this->assertStringNotContainsString('HRIS_AUDIT_KEY', $body);
        $this->assertSame(0, DB::connection('hris')->table('user_sessions')->count(), 'nothing is saved without its audit row');
    }
}
