<?php

namespace Tests\Feature\Hris;

use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** The recruitment screens of HRIS reach the HR endpoints of the candidate portal only through HRIS (the user, 05-12-2026). */
class RecruitmentPortalTest extends HrisTestCase
{
    private const SALT = '0123456789abcdef0123456789abcdef';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hris_portal.url' => 'http://portal.test', 'hris_portal.key' => 'internal-key', 'hris_portal.salt' => self::SALT]);
    }

    /** an answer encrypted as the portal does */
    private function sealed(array $data): string
    {
        $iv = random_bytes(16);

        return openssl_encrypt(json_encode($data), 'aes-256-cbc', self::SALT, 0, $iv).base64_encode($iv);
    }

    public function test_the_portal_is_called_for_the_nik_of_the_user_with_the_rights_of_the_menu(): void
    {
        Http::fake(['portal.test/*' => Http::response($this->sealed(['success' => true, 'data' => [['id' => 7]]]))]);
        $this->account('rec1', $this->group('REC', 'Ordinary', ['/recruitment_process' => []]), ['employee_no' => 'E001']);
        $this->account('nonik', $this->group('REC2', 'Ordinary', ['/recruitment_process' => []]));
        $this->account('other', $this->group('OTH', 'Ordinary', ['/agama' => []]), ['employee_no' => 'E002']);

        $this->signIn('rec1')->assertOk();
        $this->api('GET', 'recruitment-portal/candidates?page=2&nik=HACK')->assertOk()->assertJsonPath('data.0.id', 7);
        Http::assertSent(fn (Sent $r) => $r->url() === 'http://portal.test/api/candidates?page=2&nik=HACK' && $r->header('X-Nik') === ['E001']
            && $r->header('X-Internal-Key') === ['internal-key']);

        // reading only: no button, so no change
        $this->api('POST', 'recruitment-portal/candidates', ['x' => 1])->assertStatus(403);
        // not a known address, a second path, a strange part
        $this->api('GET', 'recruitment-portal/alasan')->assertStatus(404);
        $this->api('GET', 'recruitment-portal/candidates/..%2Fx')->assertStatus(404);
        $this->api('GET', 'recruitment-portal/candidates/../x')->assertStatus(404);
        $this->api('GET', 'recruitment-portal/candidates/.x')->assertStatus(404);
        Http::assertSentCount(1);


        // a candidate is found by e-mail address
        $this->account('db', $this->group('CDB', 'Ordinary', ['/recruitment_candidate_database' => []]), ['employee_no' => 'E003']);
        $this->signIn('db')->assertOk();
        $this->api('GET', 'recruitment-portal/candidate-database/rina.sari+cv@mail.co.id')->assertOk();
        Http::assertSent(fn (Sent $r) => $r->url() === 'http://portal.test/api/candidate-database/rina.sari%2Bcv%40mail.co.id' || $r->url() === 'http://portal.test/api/candidate-database/rina.sari+cv@mail.co.id');

        $this->signIn('other')->assertOk();
        $this->api('GET', 'recruitment-portal/candidates')->assertStatus(403);
        $this->signIn('nonik')->assertOk();
        $this->api('GET', 'recruitment-portal/candidates')->assertStatus(422);
    }

    public function test_a_change_is_in_the_audit_and_a_fault_of_the_portal_shows_no_details(): void
    {
        Http::fake(['portal.test/api/interviews' => Http::response($this->sealed(['success' => true])),
            'portal.test/api/mcus' => Http::response('SQLSTATE secret details', 500)]);
        $this->account('rec1', $this->group('REC', 'Ordinary', ['/recruitment_process' => ['Add']]), ['employee_no' => 'E001']);
        $this->signIn('rec1')->assertOk();

        $this->api('POST', 'recruitment-portal/interviews', ['candidate' => 3])->assertOk()->assertJsonPath('success', true);
        Http::assertSent(fn (Sent $r) => $r->method() === 'POST' && $r['candidate'] === 3);
        $this->assertTrue(DB::connection('hris')->table('audit_logs')->where('action', 'Add')->where('route', '/recruitment_process')->exists());

        $r = $this->api('POST', 'recruitment-portal/mcus', [])->assertStatus(502);
        $this->assertStringNotContainsString('SQLSTATE', $r->getContent());
    }

    public function test_an_action_with_its_own_button_needs_that_button(): void
    {
        Http::fake(['portal.test/*' => Http::response($this->sealed(['success' => true]))]);
        $this->account('add', $this->group('A', 'Ordinary', ['/recruitment_employee_request' => ['Add', 'Edit']]), ['employee_no' => 'E001']);
        $this->account('od', $this->group('B', 'Ordinary', ['/recruitment_employee_request' => ['Approve']]), ['employee_no' => 'E002']);
        $this->signIn('add')->assertOk();
        $this->api('POST', 'recruitment-portal/talent-requests/PTK2026120001/od-verify')->assertStatus(403);
        $this->api('PUT', 'recruitment-portal/talent-requests/PTK2026120001/recruiter', ['nik_recruiter' => 'E9'])->assertOk();
        // the vacancy of a PTK belongs to the menu Job Vacancy
        $this->api('POST', 'recruitment-portal/talent-requests/PTK2026120001/vacancy')->assertStatus(403);
        $this->signIn('od')->assertOk();
        $this->api('POST', 'recruitment-portal/talent-requests/PTK2026120001/od-verify', ['catatan' => 'ok'])->assertOk();
        Http::assertSent(fn (Sent $r) => str_ends_with($r->url(), '/api/talent-requests/PTK2026120001/od-verify'));
    }

    public function test_the_recruiters_are_the_users_whose_group_opens_recruitment_process(): void
    {
        $ptk = $this->group('PTK', 'Ordinary', ['/recruitment_employee_request' => ['Edit']]);
        $this->account('hr', $ptk, ['employee_no' => 'E001', 'name' => 'Head HR']);
        $this->account('rec', $this->group('REC', 'Ordinary', ['/recruitment_process' => []]), ['employee_no' => 'E002', 'name' => 'Rina Recruiter']);
        $this->account('rec2', $this->group('REC2', 'Ordinary', ['/recruitment_process' => []]), ['name' => 'No Number']);
        $this->account('pay', $this->group('PAY', 'Ordinary', ['/agama' => []]), ['employee_no' => 'E003', 'name' => 'Payroll']);
        $this->signIn('hr')->assertOk();
        $this->api('GET', 'recruitment-recruiters')->assertOk()->assertJsonPath('data', [['nik' => 'E002', 'nama' => 'Rina Recruiter']]);
        $this->api('GET', 'recruitment-recruiters?search=zzz')->assertOk()->assertJsonPath('data', []);
        $this->signIn('pay')->assertOk();
        $this->api('GET', 'recruitment-recruiters')->assertStatus(403);
    }

    public function test_without_the_settings_the_portal_is_off(): void
    {
        config(['hris_portal.key' => '']);
        $this->account('rec1', $this->group('REC', 'Ordinary', ['/recruitment_process' => []]), ['employee_no' => 'E001']);
        $this->signIn('rec1')->assertOk();
        $this->api('GET', 'recruitment-portal/candidates')->assertStatus(503);
    }
}
