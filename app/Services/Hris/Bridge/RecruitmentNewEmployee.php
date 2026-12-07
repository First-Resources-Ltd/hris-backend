<?php

namespace App\Services\Hris\Bridge;

use Illuminate\Support\Facades\DB;

/**
 * Turns the new employee the recruitment portal sends (the body of the old api-hris new_employee_form, built by the portal's
 * HrisTransfer::build) into the data of HRIS New Employee. Nothing is decided here: New Employee checks everything as when HR
 * types it. (the user, 04-12-2026)
 */
class RecruitmentNewEmployee
{
    /** the old relation words => the codes of the Family Relation master, found by name */
    private const RELATIONS = ['ayah' => 'father', 'ibu' => 'mother', 'suami' => 'spouse', 'istri' => 'spouse', 'anak' => 'child'];

    /** the old marital status codes => the choice of a family member */
    private const MARRIED = ['MS001' => 'Single', 'MS004' => 'Married', 'MS002' => 'Widowed', 'MS003' => 'Widowed'];

    private const NO_END = '2999-12-31';

    public function map(array $in): array
    {
        $p = $this->one($in['employee_profile'] ?? []);
        $rows = fn (string $k) => array_values(array_filter(is_array($in[$k] ?? null) ? (array_is_list($in[$k]) ? $in[$k] : [$in[$k]]) : [], 'is_array'));
        $contacts = $rows('contact_information');
        $contact = fn (string $kind) => collect($contacts)->first(fn ($c) => strtolower((string) ($c['tipe_kontak'] ?? '')) === $kind)['kontak'] ?? '';
        $address = $rows('address')[0] ?? [];
        $jobs = $rows('job_experience');
        $country = (string) ($p['kode_negara'] ?? '');
        $end = (string) ($p['tanggal_akhir'] ?? '');

        $out = ['profile' => [
            'recruitment_type' => ($p['tipe_rekrut'] ?? '') === 'rehire' ? 'Rehire' : 'New Hire',
            'employee_no' => (string) ($p['nik_manual'] ?? ''),
            'previous_employee_no' => (string) ($p['nik_rehire'] ?? ''),
            'full_name' => (string) ($p['nama'] ?? ''),
            'gender' => match ($p['jekel'] ?? null) { 'L' => 'Male', 'P' => 'Female', default => '' },
            'birth_date' => (string) ($p['tanggal_lahir'] ?? ''),
            'birth_city_code' => (string) ($p['kode_kota'] ?? ''),
            'marital_status_code' => (string) ($p['kode_status_pernikahan'] ?? ''),
            'religion_code' => (string) ($p['kode_agama'] ?? ''),
            'nationality_code' => $country,
            'is_foreign_worker' => $country !== '' && $country !== $this->homeCountry() ? 'Yes' : 'No',
            'personal_email' => (string) $contact('email'),
            'phone_1' => (string) $contact('telepon'),
            'id_card_address' => (string) ($address['alamat_ktp'] ?? ''),
            'domicile_address' => (string) ($address['alamat_domisili'] ?? ''),
            'company_code' => (string) ($p['kode_perusahaan'] ?? ''),
            'physical_location_code' => (string) ($p['kode_lokasi_fisik'] ?? ''),
            'payroll_location_code' => (string) ($p['kode_lokasi_payroll'] ?? ''),
            'department_code' => (string) ($p['kode_department'] ?? ''),
            'job_title_code' => (string) ($p['kode_posisi'] ?? ''),
            'job_level_code' => (string) ($p['kode_tingkat_jabatan'] ?? ''),
            'employee_type_code' => (string) ($p['kode_tipe_karyawan'] ?? ''),
            'join_date' => (string) ($p['tanggal_bergabung'] ?? ''),
            'start_date' => (string) ($p['tanggal_awal'] ?? ''),
            'contract_start' => $end !== '' && $end !== self::NO_END ? (string) ($p['tanggal_awal'] ?? '') : '',
            'contract_end' => $end !== self::NO_END ? $end : '',
            'point_of_hire_code' => (string) ($rows('poh')[0]['kode_provinsi'] ?? ''),
            'is_fresh_graduate' => $jobs ? 'No' : 'Yes',
        ]];

        $out['lists'] = [
            'family' => array_map(fn ($f) => [
                'rel' => $this->relation((string) ($f['relasi'] ?? '')),
                'nama' => (string) ($f['nama'] ?? ''),
                'jk' => match ($f['jekel'] ?? null) { 'L' => 'Male', 'P' => 'Female', default => '' },
                'tgl' => (string) ($f['tanggal_lahir'] ?? ''),
                'hidup' => ($f['masih_hidup'] ?? 'yes') === 'no' ? 'No' : 'Yes',
                'kawin' => self::MARRIED[$f['kode_status_pernikahan'] ?? ''] ?? '',
            ], $rows('family')),
            'education' => array_map(fn ($e) => [
                'tipe' => 'Formal',
                'jenjang' => $this->byName('/jenjang_pendidikan', (string) ($e['tingkat_edukasi'] ?? '')),
                'inst' => $this->nameOf('/institusi_pendidikan', (string) ($e['kode_institusi'] ?? '')),
                'jurusan' => $this->nameOf('/jurusan_pendidikan', (string) ($e['kode_jurusan_pendidikan'] ?? '')),
                'mulai_th' => (string) ($e['tahun_mulai'] ?? ''),
                'lulus' => (string) ($e['tahun_akhir'] ?? ''),
                'ipk' => (string) ($e['gpa_score'] ?? ''),
                'terakhir' => ($e['edukasi_terakhir'] ?? '') === 'yes' ? 'Yes' : 'No',
            ], $rows('formal_education')),
            'id_card' => array_map(fn ($c) => [
                'tipe' => $this->cardType((string) ($c['tipe_kartu'] ?? '')),
                'no' => (string) ($c['nomor_kartu'] ?? ''),
                'seumur' => ($c['tanggal_kadaluarsa'] ?? self::NO_END) === self::NO_END ? 'Yes' : 'No',
                'exp' => ($c['tanggal_kadaluarsa'] ?? self::NO_END) === self::NO_END ? '' : (string) $c['tanggal_kadaluarsa'],
            ], $rows('identity_card')),
            'emergency' => array_map(fn ($c) => [
                'nama' => (string) ($c['nama_kontak'] ?? ''),
                'rel' => $this->relation((string) ($c['relasi_kontak'] ?? '')),
                'telp' => (string) ($c['nomor_kontak'] ?? ''),
            ], $rows('emergency_contact')),
            'job_experience' => array_map(fn ($j) => [
                'pers' => (string) ($j['nama_perusahaan'] ?? ''),
                'jab' => (string) ($j['nama_jabatan'] ?? ''),
                'mulai' => (string) ($j['tanggal_awal'] ?? ''),
                'akhir' => (string) ($j['tanggal_akhir'] ?? ''),
            ], $jobs),
        ];

        $salary = $rows('salary');
        $out['salary'] = [
            'template' => (string) ($salary[0]['kode_template_gaji'] ?? ''),
            'salary_items' => json_encode((object) collect($salary)->mapWithKeys(fn ($s) => [(string) ($s['kode_komponen_gaji'] ?? '') => (string) ($s['upah'] ?? '')])->all()),
        ];
        $bank = $rows('bank_account')[0] ?? [];
        if ($bank) {
            $out['bank'] = array_filter([
                'bank_code' => (string) ($bank['kode_bank'] ?? ''), 'account' => (string) ($bank['nomor_akun'] ?? ''),
                'account_holder' => (string) ($bank['atas_nama'] ?? ''), 'account_type' => (string) ($bank['tipe_akun'] ?? ''),
            ], fn ($v) => $v !== '');
        }
        $tax = $rows('pph_status')[0] ?? [];
        if ($tax) {
            $out['tax'] = array_filter(['ptkp' => (string) ($tax['kode_ptkp'] ?? ''), 'tax_number' => (string) ($tax['nomor_npwp'] ?? ''),
                'effective_from' => (string) ($tax['tanggal_awal'] ?? '')], fn ($v) => $v !== '');
        }
        foreach (['bpjs_kes' => 'bpjs_health', 'bpjs_tk' => 'bpjs_employment'] as $old => $new) {
            $b = $rows($old)[0] ?? [];
            $b = array_filter(['member_no' => (string) ($b['nomor_member'] ?? ''), 'effective_from' => (string) ($b['tanggal_membership'] ?? '')], fn ($v) => $v !== '');
            if ($b) {
                $out[$new] = $b;
            }
        }

        return $out;
    }

    private function one(mixed $v): array
    {
        return is_array($v) ? (array_is_list($v) ? (is_array($v[0] ?? null) ? $v[0] : []) : $v) : [];
    }

    private function relation(string $word): string
    {
        $name = self::RELATIONS[strtolower(trim($word))] ?? null;

        return $name === null ? $word : $this->byName('/family_relation', $name);
    }

    private function cardType(string $type): string
    {
        $t = trim($type);
        $key = DB::connection('hris')->table('master_records')->where('collection', '/id_card_type')->where(fn ($q) => $q->where('record_key', $t)->orWhere('name', $t))->value('record_key');

        return (string) ($key ?? $t);
    }

    /** a master code by its name, case ignored; the text itself when no record has that name (New Employee then says what is wrong) */
    private function byName(string $collection, string $name): string
    {
        $key = DB::connection('hris')->table('master_records')->where('collection', $collection)->where('status', '!=', 'Deleted')->whereRaw('LOWER(name) = ?', [mb_strtolower(trim($name))])->value('record_key');

        return (string) ($key ?? $name);
    }

    /** the name of a master record by its code; the code itself when there is none */
    private function nameOf(string $collection, string $code): string
    {
        return $code === '' ? '' : (string) (DB::connection('hris')->table('master_records')->where('collection', $collection)->where('record_key', $code)->value('name') ?? $code);
    }

    /** the country of the companies: Indonesia in the Country master */
    private function homeCountry(): string
    {
        return (string) (DB::connection('hris')->table('master_records')->where('collection', '/negara')->whereRaw('LOWER(name) = ?', ['indonesia'])->value('record_key') ?? 'INA');
    }
}
