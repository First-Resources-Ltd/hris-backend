<?php

namespace Tests\Feature\Hris;

class SystemTest extends HrisTestCase
{
    public function test_only_the_administrator_sees_the_environment_and_the_backups(): void
    {
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->account('user1', $this->group('USR'));
        $this->signIn('user1')->assertOk();
        $this->api('GET', 'system/info')->assertStatus(403);
        $this->api('POST', 'system/backup')->assertStatus(403);
        $this->signIn('admin1')->assertOk();
        $info = $this->api('GET', 'system/info')->assertOk()->json('data');
        $this->assertSame('hris_test', $info['database']);
        $this->assertArrayHasKey('employees', $info['counts']);
        $this->api('GET', 'system/backups/hris_backup_20260101_000000.sql')->assertStatus(404);
        $this->api('GET', 'system/backups/..%2F.env')->assertStatus(404);
    }

    public function test_on_a_server_it_makes_the_backups_and_the_page_shows_only_the_last_one(): void
    {
        config(['hris.local_only' => false]);
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $this->api('POST', 'system/backup')->assertStatus(403)->assertJsonPath('code', 'IT_BACKUP');
        $this->api('GET', 'system/backups/hris_backup_20260101_000000.sql')->assertStatus(403);
        $dir = storage_path('hris-backups');
        is_dir($dir) || mkdir($dir, 0700, true);
        $f = $dir.DIRECTORY_SEPARATOR.'it_nightly_test.sql.gz';
        file_put_contents($f, 'x');
        touch($f, strtotime('2026-12-03 23:00:00'));
        try {
            $info = $this->api('GET', 'system/info')->assertOk()->json('data');
            $this->assertSame([false, [], '2026-12-03 23:00:00'], [$info['can_backup'], $info['backups'], $info['last_backup']]);
        } finally {
            @unlink($f);
        }
    }

    public function test_the_old_api_of_the_team_is_not_served(): void
    {
        $uris = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutes())->map(fn ($r) => $r->uri());
        $this->assertSame([], $uris->filter(fn ($u) => str_starts_with($u, 'api/') || $u === '/')->values()->all());
        $this->assertTrue($uris->contains('hris-api/auth/login'));
        $this->get('/')->assertStatus(404);
        $this->postJson('/api/cron/generate_cuti')->assertStatus(404);
    }

    public function test_the_audit_trail_can_be_read_for_several_menus(): void
    {
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $this->api('GET', 'audit-logs?routes=/employee_movement,/ScreenSalaryAdjustment')->assertOk()->assertJsonCount(0, 'data');
    }
}
