<?php

namespace Tests\Feature\Hris;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

class FirstAdminTest extends HrisTestCase
{
    public function test_the_first_password_is_only_in_the_file_and_the_command_works_once(): void
    {
        $file = sys_get_temp_dir().'/hris-first-'.bin2hex(random_bytes(6)).'.txt';
        try {
            $this->assertSame(0, Artisan::call('hris:first-admin', ['user_id' => 'first1', 'name' => 'Test Person', '--file' => $file]));
            $this->assertSame(1, preg_match('/One-time password: (\S+)/', file_get_contents($file), $m));
            $this->assertStringNotContainsString($m[1], Artisan::output());
            $this->assertStringNotContainsString($m[1], json_encode(DB::connection('hris')->table('audit_logs')->get()));
            $this->signIn('first1', $m[1])->assertOk()->assertJsonPath('data.must_change_password', true);
            $this->assertSame(1, Artisan::call('hris:first-admin', ['user_id' => 'second', 'name' => 'Test Person', '--file' => $file.'2']));
            $this->assertFileDoesNotExist($file.'2');
            $this->assertSame(1, DB::connection('hris')->table('users')->count());
        } finally {
            @unlink($file);
        }
    }
}
