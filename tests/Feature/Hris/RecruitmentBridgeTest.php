<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\HrisTime;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The recruitment portal sends a hired candidate to HRIS New Employee. All people and numbers here are fictional. */
class RecruitmentBridgeTest extends HrisTestCase
{
    private string $key;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['/perusahaan' => ['O01'], '/department' => ['D1'], '/tingkat_jabatan' => ['C1'], '/lokasi' => ['KP01'], '/kota' => ['JKT'], '/provinsi' => ['DKI'],
            '/agama' => ['R1'], '/status_pernikahan' => ['MS004'], '/bank' => ['BK1'], '/id_card_type' => ['KTP']] as $c => $keys) {
            foreach ($keys as $k) {
                $this->master($c, $k, $c === '/id_card_type' ? $k : 'Name '.$k);
            }
        }
        $this->master('/negara', 'INA', 'Indonesia');
        $this->master('/family_relation', '200', 'Child');
        $this->master('/family_relation', '101', 'Spouse');
        $this->master('/jenjang_pendidikan', 'EDU05', 'BACHELOR');
        $this->master('/institusi_pendidikan', 'UI', 'Universitas Contoh');
        $this->master('/posisi', 'J1', 'Title', ['level_start' => 'C1', 'level_end' => 'C1']);
        $this->master('/tipe_karyawan', 'PMN', 'Permanent', ['bulan' => 0]);
        foreach (['I01' => ['System', 'Income'], 'I13' => ['Individual', 'Income']] as $k => [$m, $iod]) {
            $this->master('/komponen_gaji', $k, 'Item '.$k, ['metode' => $m, 'iod' => $iod]);
        }
        $this->master('/template_gaji', 'SIL', 'Silver', ['tpl_items' => 'I01,I13', 'kode_perusahaan' => '']);

        // the api-users-new token table, here in the test database
        Schema::connection('hris')->dropIfExists('personal_access_token');
        Schema::connection('hris')->create('personal_access_token', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('nik')->nullable();
            $t->string('token', 64);
            $t->timestamp('expires_at')->nullable();
        });
        $this->key = random_bytes(32);
        config(['hris_bridge.enabled' => true, 'hris_bridge.users_connection' => 'hris', 'hris_bridge.users_key' => 'base64:'.base64_encode($this->key)]);
    }

    protected function tearDown(): void
    {
        Schema::connection('hris')->dropIfExists('personal_access_token');
        parent::tearDown();
    }

    private function master(string $collection, string $key, string $name, array $data = []): void
    {
        DB::connection('hris')->table('master_records')->updateOrInsert(['collection' => $collection, 'record_key' => $key],
            ['name' => $name, 'status' => 'Active', 'data' => json_encode((object) $data), 'created_at' => HrisTime::now()]);
    }

    /** a login of api-users-new: "id|encrypted token" */
    private function token(string $nik, string $app = 'hris_web', ?string $expires = '+1 day'): string
    {
        $plain = bin2hex(random_bytes(20));
        $id = DB::connection('hris')->table('personal_access_token')->insertGetId(['name' => $app, 'nik' => $nik, 'token' => $plain,
            'expires_at' => $expires ? date('Y-m-d H:i:s', strtotime($expires)) : null]);

        return $id.'|'.(new Encrypter($this->key, 'AES-256-CBC'))->encryptString($plain);
    }

    private function bridge(string $method, string $path, string $token, array $body = [])
    {
        return $this->withHeaders(['Authorization' => 'Bearer '.$token])->json($method, '/hris-bridge/'.$path, $body);
    }

    /** what HrisTransfer::build of the portal sends */
    private function payload(array $change = []): array
    {
        return array_replace_recursive([
            'employee_profile' => ['tipe_rekrut' => 'new_hire', 'nik_manual' => null, 'nama' => 'calon contoh', 'tanggal_bergabung' => '2026-12-14', 'jekel' => 'P',
                'kode_status_pernikahan' => 'MS004', 'tanggal_lahir' => '1995-02-03', 'kode_kota' => 'JKT', 'kode_agama' => 'R1', 'kode_negara' => 'INA', 'kode_perusahaan' => 'O01',
                'kode_lokasi_payroll' => 'KP01', 'kode_lokasi_fisik' => 'KP01', 'kode_department' => 'D1', 'kode_posisi' => 'J1', 'kode_tingkat_jabatan' => 'C1',
                'kode_tipe_karyawan' => 'PMN', 'tanggal_awal' => '2026-12-14', 'tanggal_akhir' => '2999-12-31'],
            'contact_information' => [['tipe_kontak' => 'telepon', 'tipe' => 'pribadi', 'kontak' => '0812333444', 'primary' => 'yes'],
                ['tipe_kontak' => 'email', 'tipe' => 'pribadi', 'kontak' => 'calon@example.com', 'primary' => 'yes']],
            'formal_education' => [['edukasi_terakhir' => 'yes', 'kode_institusi' => 'UI', 'kode_jurusan_pendidikan' => 'X1', 'tingkat_edukasi' => 'BACHELOR', 'tahun_mulai' => '2013', 'tahun_akhir' => '2017', 'gpa_score' => '3.5']],
            'emergency_contact' => [['nama_kontak' => 'Suami Contoh', 'relasi_kontak' => 'suami', 'nomor_kontak' => '0812555666']],
            'address' => [['alamat_domisili' => 'Jalan Contoh 2', 'domisili' => 'no', 'alamat_ktp' => 'Jalan Contoh 1']],
            'identity_card' => [['tipe_kartu' => 'KTP', 'nomor_kartu' => '3171999900002222', 'tanggal_kadaluarsa' => '2999-12-31']],
            'family' => [['relasi' => 'anak', 'nama' => 'Anak Contoh', 'jekel' => 'L', 'kode_status_pernikahan' => 'MS001', 'tanggal_lahir' => '2021-01-01', 'masih_hidup' => 'yes']],
            'job_experience' => [['nama_jabatan' => 'Staff', 'nama_perusahaan' => 'PT Lama', 'tanggal_awal' => '2018-01-01', 'tanggal_akhir' => '2026-11-30']],
            'poh' => [['kode_provinsi' => 'DKI', 'tanggal_efektif' => '2026-12-14']],
            'bank_account' => [['kode_bank' => 'BK1', 'nomor_akun' => '7009998887', 'atas_nama' => 'CALON CONTOH', 'tipe_akun' => 'TAB']],
            'salary' => [['kode_template_gaji' => 'SIL', 'kode_komponen_gaji' => 'I01', 'prorate' => 'yes', 'upah' => '8000000'],
                ['kode_template_gaji' => 'SIL', 'kode_komponen_gaji' => 'I13', 'prorate' => 'yes', 'upah' => '500000']],
        ], $change);
    }

    public function test_the_portal_saves_a_hired_candidate_as_a_new_employee_with_the_rights_of_its_hris_user(): void
    {
        $this->account('hr1', $this->group('ADM', 'Administrator'), ['employee_no' => '9900000001']);
        $t = $this->token('9900000001');

        $this->bridge('POST', 'new_employee_form_validation_stage_1', $t, $this->payload())->assertOk()->assertJson(['success' => true, 'message' => 'Stage 1 data is valid']);
        $this->bridge('POST', 'new_employee_form_validation_stage_2', $t, $this->payload(['employee_profile' => ['kode_posisi' => 'NOPE']]))->assertStatus(400)
            ->assertJsonPath('success', false)->assertJsonStructure(['errors' => ['profile.job_title_code']]);

        $r = $this->bridge('POST', 'new_employee_form', $t, $this->payload())->assertOk()->assertJsonPath('success', true);
        $id = $r->json('data.id');
        $this->assertIsInt($id);
        // sent again after a time-out: the same draft
        $this->assertSame($id, $this->bridge('POST', 'new_employee_form', $t, $this->payload())->assertOk()->json('data.id'));
        $this->assertSame(1, DB::connection('hris')->table('transactions')->where('type', config('hris_new_employee.type'))->count());

        $this->bridge('GET', "new_employee/$id", $t)->assertOk()->assertJsonPath('data.status', 'open')->assertJsonPath('data.hris_status', 'Open');
        $this->bridge('GET', 'new_employee/999999', $t)->assertStatus(400)->assertJsonPath('success', false);

        // HR sees it in HRIS New Employee with the candidate's data
        $this->signIn('hr1')->assertOk();
        $d = $this->api('GET', "new-employees/$id")->assertOk()->json('data');
        $this->assertSame(['CALON CONTOH', 'Female', 'No', 'Open'], [$d['data']['profile']['full_name'], $d['data']['profile']['gender'], $d['data']['profile']['is_foreign_worker'], $d['status']]);
        $this->assertSame(['Child', 'Spouse', 'Universitas Contoh', 'BACHELOR'], [$d['data']['lists']['family'][0]['rel'], $d['data']['lists']['emergency'][0]['rel'],
            $d['data']['lists']['education'][0]['inst'], $d['data']['lists']['education'][0]['jenjang']]);
    }

    public function test_only_a_valid_hr_login_of_an_active_hris_user_with_the_right_gets_in(): void
    {
        $this->account('hr1', $this->group('ADM', 'Administrator'), ['employee_no' => '9900000001']);
        $this->account('u1', $this->group('ORD'), ['employee_no' => '9900000003']);
        $body = $this->payload();
        $this->bridge('POST', 'new_employee_form', 'nonsense', $body)->assertStatus(401);
        $this->bridge('POST', 'new_employee_form', $this->token('9900000001', 'ess_mobile'), $body)->assertStatus(401);
        $this->bridge('POST', 'new_employee_form', $this->token('9900000001', 'hris_web', '-1 hour'), $body)->assertStatus(401);
        [$id, $enc] = explode('|', $this->token('9900000001'));
        $this->bridge('POST', 'new_employee_form', $id.'|'.(new Encrypter(random_bytes(32), 'AES-256-CBC'))->encryptString('x'), $body)->assertStatus(401);
        $this->bridge('POST', 'new_employee_form', $this->token('9999999999'), $body)->assertStatus(403);
        $this->bridge('POST', 'new_employee_form', $this->token('9900000003'), $body)->assertStatus(403);
        $this->bridge('POST', 'new_employee_form_validation_stage_1', $this->token('9900000003'), $body)->assertStatus(403);
        $this->assertSame(0, DB::connection('hris')->table('transactions')->count());

        config(['hris_bridge.enabled' => false]);
        $this->bridge('POST', 'new_employee_form', $this->token('9900000001'), $body)->assertStatus(404);
    }
}
