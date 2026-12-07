<?php

namespace App\Services\Hris\Bridge;

use App\Services\Hris\HrisTime;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The lists of an employee in HRIS (employee_details: family, education, identity cards, job experience, emergency contacts,
 * the rules of EmployeeDetails) fill the old tables of hr_transaksi that the ESS of the other team reads (the user, 05-12-2026).
 * As LegacySync: HRIS is the only place where they change, each run replaces the rows, the ids are the HRIS ids
 * (a medical claim of ESS points to a family member by trn_keluarga.id). Only active rows.
 * - A row whose value the old table cannot hold (a relation other than spouse, child or parent; a level or card type the old
 *   list does not have; a family member without a gender) is left out.
 * - A card number is encrypted in HRIS: the old table gets only its last 4 digits, the rest masked.
 * Run on its own, so a problem here does not stop the sync of the employees.
 */
class LegacyDetailsSync extends LegacySync
{
    /** the old marital status codes (as in RecruitmentNewEmployee) */
    private const MARRIED = ['Single' => 'MS001', 'Married' => 'MS004', 'Widowed' => 'MS002'];

    /** the level of education of HRIS (code or name) => the old level */
    private const LEVELS = ['SD' => 'PRIMARY SCHOOL', 'SMP' => 'JUNIOR HIGH SCHOOL', 'SMA' => 'SENIOR HIGH SCHOOL', 'SMA/SMK' => 'SENIOR HIGH SCHOOL', 'SMK' => 'SENIOR HIGH SCHOOL',
        'D1' => 'DIPLOMA', 'D2' => 'DIPLOMA', 'D3' => 'DIPLOMA', 'D4' => 'DIPLOMA', 'S1' => 'BACHELOR', 'S2' => 'MASTER', 'S3' => 'DOCTORAL'];

    /** the card type of HRIS (code or name) => the old card type */
    private const CARDS = ['KTP' => 'KTP', 'KK' => 'Kartu Keluarga', 'FAMILY CARD (KK)' => 'Kartu Keluarga', 'KARTU KELUARGA' => 'Kartu Keluarga', 'KITAS' => 'KITAS',
        'PAS' => 'Paspor', 'PASSPORT' => 'Paspor', 'PASPOR' => 'Paspor'];

    /** the system relation of /family_relation, or its name => the old relation */
    private const RELATIONS = ['father' => 'Ayah', 'ayah' => 'Ayah', 'mother' => 'Ibu', 'ibu' => 'Ibu', 'child' => 'Anak', 'anak' => 'Anak', 'spouse' => 'Spouse',
        'suami' => 'Suami', 'husband' => 'Suami', 'istri' => 'Istri', 'wife' => 'Istri'];

    /** @return array<string, ?int> the rows written per old table; null = the table is not in the old database */
    public function run(): array
    {
        if (! config('hris_legacy.enabled')) {
            throw new RuntimeException('The old databases are off (HRIS_LEGACY).');
        }
        $this->now = HrisTime::now();
        $t = config('hris_legacy.hr_transaksi');
        /** @var array<string, array<string, object>> $masters collection => code => record */
        $masters = [];
        foreach (DB::connection('hris')->table('master_records')->whereIn('collection', ['/family_relation', '/institusi_pendidikan', '/jurusan_pendidikan', '/id_card_type'])
            ->where('status', '!=', 'Deleted')->orderBy('id')->get(['collection', 'record_key', 'name', 'data']) as $r) {
            $r->data = json_decode($r->data ?: '{}', true) ?: [];
            $masters[$r->collection][$r->record_key] = $r;
        }
        $rows = ["$t.trn_keluarga" => [], "$t.trn_pendidikan" => [], "$t.trn_kartu_tanda_pengenal" => [], "$t.trn_pengalaman_kerja" => [], "$t.trn_emergency_contact" => []];
        $details = DB::connection('hris')->table('employee_details as d')->join('employees as e', 'e.id', '=', 'd.employee_id')->where('d.is_active', true)
            ->whereIn('d.section', ['family', 'education', 'id_card', 'job_experience', 'emergency'])->orderBy('d.id')
            ->get(['d.id', 'd.section', 'd.name', 'd.type_code', 'd.date_from', 'd.date_to', 'd.number_last4', 'd.data', 'e.employee_no', 'e.gender']);
        foreach ($details as $d) {
            $v = json_decode($d->data ?: '{}', true) ?: [];
            $row = match ($d->section) {
                'family' => $this->family($d, $v, $masters),
                'education' => $this->education($d, $v, $masters),
                'id_card' => $this->card($d, $v, $masters),
                'job_experience' => ['nama_perusahaan' => $v['pers'] ?? $d->name, 'nama_jabatan' => $v['jab'] ?? null, 'tanggal_awal' => $d->date_from, 'tanggal_akhir' => $d->date_to],
                default => ['nama' => $v['nama'] ?? $d->name, 'nomor' => $v['telp'] ?? null, 'relasi' => $this->name($masters, '/family_relation', (string) ($v['rel'] ?? ''))],
            };
            if ($row !== null) {
                $table = ['family' => 'trn_keluarga', 'education' => 'trn_pendidikan', 'id_card' => 'trn_kartu_tanda_pengenal', 'job_experience' => 'trn_pengalaman_kerja',
                    'emergency' => 'trn_emergency_contact'][$d->section];
                $rows["$t.$table"][] = ['id' => (int) $d->id, 'nik' => $d->employee_no] + $row;
            }
        }

        return $this->write($rows);
    }

    private function family(object $d, array $v, array $masters): ?array
    {
        $rel = $masters['/family_relation'][(string) ($v['rel'] ?? '')] ?? null;
        $word = mb_strtolower((string) ($rel->data['sys_rel'] ?? '')) ?: mb_strtolower(trim((string) ($rel->name ?? $v['rel'] ?? '')));
        $old = self::RELATIONS[$word] ?? self::RELATIONS[mb_strtolower(trim((string) ($rel->name ?? '')))] ?? null;
        $gender = match ($v['jk'] ?? '') {
            'Male' => 'L', 'Female' => 'P', default => null
        };
        if ($old === 'Spouse') {
            // a spouse by the gender of the member, else the other gender of the employee
            $gender ??= match ($d->gender) {
                'Male' => 'P', 'Female' => 'L', default => null
            };
            $old = match ($gender) {
                'L' => 'Suami', 'P' => 'Istri', default => null
            };
        }
        $gender ??= match ($old) {
            'Ayah', 'Suami' => 'L', 'Ibu', 'Istri' => 'P', default => null
        };
        if ($old === null || $gender === null) {
            return null;
        }

        return ['relasi' => $old, 'nama_keluarga' => $v['nama'] ?? $d->name, 'tanggal_lahir' => $v['tgl'] ?? null, 'jenis_kelamin' => $gender,
            'kode_status_pernikahan' => self::MARRIED[$v['kawin'] ?? ''] ?? null, 'hidup' => $this->no($v['hidup'] ?? null) ? 0 : 1,
            'is_working' => trim((string) ($v['kerja'] ?? $v['pek'] ?? '')) !== '' ? 1 : 0, 'is_student' => $this->yes($v['siswa'] ?? null) ? 1 : 0];
    }

    private function education(object $d, array $v, array $masters): ?array
    {
        $level = ($v['tipe'] ?? 'Formal') === 'Non Formal' ? 'CERTIFICATION' : (self::LEVELS[mb_strtoupper(trim((string) ($v['jenjang'] ?? $d->type_code ?? '')))] ?? null);
        if ($level === null) {
            return null;
        }
        $result = mb_strtoupper(trim((string) ($v['hasil'] ?? '')));

        return ['kode_institusi' => $this->code($masters, '/institusi_pendidikan', (string) ($v['inst'] ?? $d->name)),
            'kode_jurusan_pendidikan' => $this->code($masters, '/jurusan_pendidikan', (string) ($v['jurusan'] ?? '')), 'tingkat_pendidikan' => $level,
            'nilai' => in_array($result, ['LULUS', 'TIDAK LULUS', 'BELUM LULUS'], true) ? $result : (trim((string) ($v['lulus'] ?? '')) !== '' ? 'LULUS' : 'BELUM LULUS'),
            'gpa_score' => is_numeric(str_replace(',', '.', (string) ($v['ipk'] ?? ''))) ? (float) str_replace(',', '.', (string) $v['ipk']) : null,
            'tahun_mulai' => preg_match('/^\d{4}$/', (string) ($v['mulai_th'] ?? '')) ? $v['mulai_th'] : null,
            'tahun_akhir' => preg_match('/^\d{4}$/', (string) ($v['lulus'] ?? '')) ? $v['lulus'] : null, 'is_last_education' => $this->yes($v['terakhir'] ?? null) ? 1 : 0];
    }

    private function card(object $d, array $v, array $masters): ?array
    {
        $code = (string) ($v['tipe'] ?? $d->type_code ?? '');
        $type = self::CARDS[mb_strtoupper(trim($code))] ?? self::CARDS[mb_strtoupper(trim((string) ($masters['/id_card_type'][$code]->name ?? '')))] ?? null;
        if ($type === null || (string) $d->number_last4 === '') {
            return null;
        }

        return ['tipe_kartu' => $type, 'nomor_kartu' => str_repeat('*', 12).$d->number_last4, 'tanggal_kadaluarsa' => $this->yes($v['seumur'] ?? null) ? null : $d->date_to];
    }

    /** the code of a master record by its name or code, case ignored; empty when there is none */
    private function code(array $masters, string $collection, string $value): ?string
    {
        $value = mb_strtolower(trim($value));
        foreach ($masters[$collection] ?? [] as $key => $r) {
            if ($value !== '' && (mb_strtolower((string) $key) === $value || mb_strtolower((string) $r->name) === $value)) {
                return (string) $key;
            }
        }

        return null;
    }

    private function name(array $masters, string $collection, string $code): string
    {
        return (string) ($masters[$collection][$code]->name ?? $code);
    }

    private function yes(mixed $v): bool
    {
        return $v === true || $v === 1 || in_array(mb_strtolower((string) $v), ['1', 'yes', 'true'], true);
    }

    private function no(mixed $v): bool
    {
        return $v === false || $v === 0 || in_array(mb_strtolower((string) $v), ['0', 'no', 'false'], true);
    }
}
