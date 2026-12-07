<?php

namespace Tests\Feature\Hris;

use App\Services\Hris\Bridge\LegacyDetailsSync;
use App\Services\Hris\EmployeeDetails;
use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;

/** The lists of an employee fill the old hr_transaksi tables the ESS of the other team reads (the user, 05-12-2026). People, numbers and codes are made up. */
class LegacyDetailsSyncTest extends HrisTestCase
{
    private const T = 'test_legacy_details_trx';

    private int $e1;

    protected function setUp(): void
    {
        parent::setUp();
        $db = DB::connection('hris');
        $db->statement('DROP DATABASE IF EXISTS '.self::T);
        $db->statement('CREATE DATABASE '.self::T);
        // as the old tables of hr_transaksi_2026
        $db->statement('CREATE TABLE '.self::T.".trn_keluarga (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, nik varchar(10) NOT NULL, relasi enum('Istri','Suami','Ibu','Ayah','Anak') NOT NULL,
            nama_keluarga varchar(50) NOT NULL, tanggal_lahir date NOT NULL, tanggal_nikah date, kode_status_pernikahan varchar(5) NOT NULL, hidup tinyint(1) NOT NULL DEFAULT 1,
            jenis_kelamin enum('P','L') NOT NULL, nik_karyawan varchar(10), created_at datetime DEFAULT current_timestamp(), updated_at datetime DEFAULT current_timestamp(),
            is_working tinyint(1) NOT NULL DEFAULT 0, is_student tinyint(1) NOT NULL DEFAULT 0, student_until date)");
        $db->statement('CREATE TABLE '.self::T.".trn_pendidikan (id bigint NOT NULL AUTO_INCREMENT PRIMARY KEY, nik varchar(10) NOT NULL, kode_institusi varchar(10) NOT NULL,
            kode_jurusan_pendidikan varchar(5) NOT NULL, tingkat_pendidikan enum('BACHELOR','SENIOR HIGH SCHOOL','PRIMARY SCHOOL','JUNIOR HIGH SCHOOL','DIPLOMA','MASTER','CERTIFICATION','DOCTORAL') NOT NULL,
            nama_fakultas varchar(100), nilai enum('LULUS','TIDAK LULUS','BELUM LULUS') NOT NULL, gpa_score decimal(5,2), tahun_mulai year(4), tahun_akhir year(4), is_last_education tinyint(1) DEFAULT 0)");
        $db->statement('CREATE TABLE '.self::T.".trn_kartu_tanda_pengenal (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, nik varchar(10) NOT NULL,
            tipe_kartu enum('KTP','Kartu Keluarga','KITAS','Paspor') NOT NULL, nomor_kartu varchar(50) NOT NULL, tanggal_kadaluarsa date, file_path varchar(200))");
        $db->statement('CREATE TABLE '.self::T.'.trn_pengalaman_kerja (id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, nik varchar(10) NOT NULL, nama_jabatan varchar(100) NOT NULL,
            nama_perusahaan varchar(100) NOT NULL, tanggal_awal date NOT NULL, tanggal_akhir date)');

        foreach ([['/family_relation', 'SP', 'Spouse', ['sys_rel' => 'Spouse']], ['/family_relation', 'C1', 'Child', ['sys_rel' => 'Child']],
            ['/family_relation', 'SB', 'Sibling', ['sys_rel' => 'Sibling']], ['/institusi_pendidikan', 'UI01', 'Universitas Contoh', []], ['/jurusan_pendidikan', 'J01', 'Akuntansi', []],
            ['/id_card_type', 'KTP', 'KTP', []], ['/id_card_type', 'SIMA', 'SIM A', []]] as [$c, $k, $n, $d]) {
            $db->table('master_records')->insert(['collection' => $c, 'record_key' => $k, 'name' => $n, 'status' => 'Active', 'data' => json_encode((object) $d), 'created_at' => HrisTime::now()]);
        }
        $this->e1 = $db->table('employees')->insertGetId(['employee_no' => 'E1', 'full_name' => 'Person E1', 'employment_status' => 'Active', 'company_code' => 'O01', 'department_code' => 'D1',
            'job_title_code' => 'J1', 'job_level_code' => 'C1', 'employee_type_code' => 'PMN', 'physical_location_code' => 'OF1', 'payroll_location_code' => 'OF1',
            'join_date' => '2020-01-15', 'gender' => 'Male', 'birth_date' => '1990-05-06', 'created_at' => HrisTime::now()]);
        config(['hris_legacy.enabled' => true, 'hris_legacy.connection' => 'hris', 'hris_legacy.hr_transaksi' => self::T]);
    }

    protected function tearDown(): void
    {
        DB::connection('hris')->statement('DROP DATABASE IF EXISTS '.self::T);
        parent::tearDown();
    }

    private function detail(string $section, int $seq, array $data, array $more = []): int
    {
        return DB::connection('hris')->table('employee_details')->insertGetId($more + ['employee_id' => $this->e1, 'section' => $section, 'sequence' => $seq,
            'data' => json_encode($data), 'created_at' => HrisTime::now()]);
    }

    public function test_the_lists_of_an_employee_fill_the_old_tables_and_each_run_replaces_them(): void
    {
        $wife = $this->detail('family', 1, ['rel' => 'SP', 'nama' => 'Spouse E1', 'tgl' => '1992-02-03', 'kawin' => 'Married', 'hidup' => 'Yes', 'kerja' => 'Yes']);
        $child = $this->detail('family', 2, ['rel' => 'C1', 'nama' => 'Child E1', 'jk' => 'Female', 'tgl' => '2020-04-05', 'siswa' => true]);
        $this->detail('family', 3, ['rel' => 'C1', 'nama' => 'Child without gender']);   // the old table needs the gender: left out
        $this->detail('family', 4, ['rel' => 'SB', 'nama' => 'Sibling E1', 'jk' => 'Male']); // no sibling in the old table: left out
        $this->detail('family', 5, ['rel' => 'C1', 'nama' => 'Removed', 'jk' => 'Male'], ['is_active' => false]);
        $school = $this->detail('education', 1, ['tipe' => 'Formal', 'jenjang' => 'S1', 'inst' => 'Universitas Contoh', 'jurusan' => 'Akuntansi', 'mulai_th' => '2008', 'lulus' => '2012', 'ipk' => '3,45', 'terakhir' => 'Yes']);
        $this->detail('education', 2, ['tipe' => 'Non Formal', 'inst' => 'Course Unknown']);
        $card = DB::connection('hris')->table('employee_details')->insertGetId(app(EmployeeDetails::class)->sealed('number', 'employee:id_card', '3171000000001234')
            + ['employee_id' => $this->e1, 'section' => 'id_card', 'sequence' => 1, 'type_code' => 'KTP', 'data' => json_encode(['tipe' => 'KTP', 'seumur' => 'Yes']), 'created_at' => HrisTime::now()]);
        DB::connection('hris')->table('employee_details')->insert(app(EmployeeDetails::class)->sealed('number', 'employee:id_card', '99887766')
            + ['employee_id' => $this->e1, 'section' => 'id_card', 'sequence' => 2, 'type_code' => 'SIMA', 'data' => json_encode(['tipe' => 'SIMA']), 'created_at' => HrisTime::now()]);
        $this->detail('job_experience', 1, ['pers' => 'PT Contoh', 'mulai' => '2013-01-01', 'akhir' => '2019-12-31'], ['name' => 'PT Contoh', 'date_from' => '2013-01-01', 'date_to' => '2019-12-31']);

        $count = app(LegacyDetailsSync::class)->run();
        $this->assertSame([2, 2, 1, 1, null], [$count[self::T.'.trn_keluarga'], $count[self::T.'.trn_pendidikan'], $count[self::T.'.trn_kartu_tanda_pengenal'],
            $count[self::T.'.trn_pengalaman_kerja'], $count[self::T.'.trn_emergency_contact']]);

        $db = DB::connection('hris');
        $f = $db->table(self::T.'.trn_keluarga')->get()->keyBy('id');
        // the ids are the HRIS ids; the spouse of a male employee is the wife
        $this->assertSame(['E1', 'Istri', 'P', 'MS004', 1, 1, 0], [$f[$wife]->nik, $f[$wife]->relasi, $f[$wife]->jenis_kelamin, $f[$wife]->kode_status_pernikahan,
            (int) $f[$wife]->hidup, (int) $f[$wife]->is_working, (int) $f[$wife]->is_student]);
        $this->assertSame(['Anak', 'P', '2020-04-05', '', 1], [$f[$child]->relasi, $f[$child]->jenis_kelamin, $f[$child]->tanggal_lahir, $f[$child]->kode_status_pernikahan, (int) $f[$child]->is_student]);

        $p = $db->table(self::T.'.trn_pendidikan')->get()->keyBy('id');
        $this->assertSame(['UI01', 'J01', 'BACHELOR', 'LULUS', '3.45', 2008, 2012, 1], [$p[$school]->kode_institusi, $p[$school]->kode_jurusan_pendidikan, $p[$school]->tingkat_pendidikan,
            $p[$school]->nilai, (string) $p[$school]->gpa_score, (int) $p[$school]->tahun_mulai, (int) $p[$school]->tahun_akhir, (int) $p[$school]->is_last_education]);
        // a course: a certification, the institution not in the master stays empty
        $course = $db->table(self::T.'.trn_pendidikan')->where('id', '!=', $school)->first();
        $this->assertSame(['CERTIFICATION', '', 'BELUM LULUS'], [$course->tingkat_pendidikan, $course->kode_institusi, $course->nilai]);

        // only the last 4 digits of a card number leave HRIS
        $k = $db->table(self::T.'.trn_kartu_tanda_pengenal')->first();
        $this->assertSame([$card, 'KTP', '************1234', null], [(int) $k->id, $k->tipe_kartu, $k->nomor_kartu, $k->tanggal_kadaluarsa]);
        $j = $db->table(self::T.'.trn_pengalaman_kerja')->first();
        $this->assertSame(['PT Contoh', '', '2013-01-01', '2019-12-31'], [$j->nama_perusahaan, $j->nama_jabatan, $j->tanggal_awal, $j->tanggal_akhir]);

        // HRIS changes, the next run shows it, without rows twice
        $db->table('employee_details')->where('id', $child)->update(['is_active' => false]);
        $this->assertSame(1, app(LegacyDetailsSync::class)->run()[self::T.'.trn_keluarga']);
        $this->assertSame([$wife], $db->table(self::T.'.trn_keluarga')->pluck('id')->map(fn ($v) => (int) $v)->all());
    }

    public function test_the_command_does_nothing_while_the_old_databases_are_off(): void
    {
        config(['hris_legacy.enabled' => false]);
        $this->artisan('hris:legacy-details')->expectsOutputToContain('off (HRIS_LEGACY)')->assertSuccessful();
    }
}
