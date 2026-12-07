<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\AuditService;
use App\Services\Hris\ModuleStore;
use Illuminate\Support\Facades\DB;

/** All values in these tests are fictional. */
class SettingValueTest extends HrisTestCase
{
    public function test_settings_are_encrypted_versioned_and_need_the_menu(): void
    {
        $this->account('admin1', $this->group('ADM', 'Administrator'));
        $this->signIn('admin1')->assertOk();
        $put = fn (string $key, int $version, mixed $value) => $this->api('PUT', "settings/values/$key", ['version' => $version, 'value' => $value]);
        $this->api('GET', 'settings/values?keys=ltaArea,sevTab')->assertOk()->assertJsonPath('data.ltaArea', ['version' => 0, 'value' => null]);
        $put('ltaArea', 0, [['area' => 'A1', 'rate' => '7319555']])->assertOk()->assertJsonPath('data.version', 1);
        $put('ltaArea', 0, [['area' => 'A2']])->assertStatus(409);
        $put('ltaArea', 1, ['area' => 'A2'])->assertStatus(422);
        $put('ltaArea', 1, ['x'])->assertStatus(422);
        $put('sevTab', 0, 'x')->assertStatus(422);
        $put('other', 0, [])->assertStatus(404);
        $put('sevTab', 0, ['base' => 'Basic salary', 'up' => [[1, 1]]])->assertOk();
        $this->assertSame([['area' => 'A1', 'rate' => '7319555']], app(ModuleStore::class)->setting('ltaArea'));
        $this->assertStringNotContainsString('7319555', json_encode(DB::connection('hris')->table('module_records')->get()));
        $this->assertStringNotContainsString('7319555', json_encode(DB::connection('hris')->table('audit_logs')->get()));

        $this->account('view1', $this->group('VW', 'Ordinary', ['/bpc_rate' => []]));
        $this->signIn('view1')->assertOk();
        $this->api('GET', 'settings/values?keys=ltaMx')->assertOk();
        $this->api('GET', 'settings/values?keys=sevTab')->assertStatus(403);
        $this->account('sev1', $this->group('SV', 'Ordinary', ['/severance' => ['Edit']]));
        $this->signIn('sev1')->assertOk();
        $this->api('GET', 'settings/values?keys=sevTab,sev')->assertOk();
        $put('sev', 0, [['id' => 1, 'gross' => '7319555']])->assertOk();
        $put('sevTab', 1, [])->assertStatus(403);
        $this->signIn('view1')->assertOk();
        $put('ltaArea', 1, [])->assertStatus(403);
        // a report template needs only the right to open the report
        $this->account('rpt1', $this->group('RP', 'Ordinary', ['/salary_analysis' => []]));
        $this->signIn('rpt1')->assertOk();
        $put('rptPay', 0, [['name' => 'Summary per company', 'cfg' => ['out' => ['co']]]])->assertOk()->assertJsonPath('data.version', 1);
        $this->api('GET', 'settings/values?keys=rptPay')->assertOk()->assertJsonPath('data.rptPay.value.0.name', 'Summary per company');
        $put('rptMed', 0, [])->assertStatus(403);
        $this->assertNull(app(AuditService::class)->verify()['problem']);
    }
}
