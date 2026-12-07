<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exit Clearance Setup as the "Form Check List Karyawan Berhenti" of the user (05-12-2026): a form has activities (Serah
 * Terima Dengan Atasan Langsung, Bagian HRD, ...) in order, each with its PIC and the companies, locations, location types
 * and employee types it is for (e.g. Estate only for the plantation), and the items of each activity, required or
 * "jika ada". The days before the last working day by which the form is due (7) and the note of the form are set here.
 * Posting a termination makes the checklist of the employee from the setup of the company (Offboarding::open).
 */
class ClearanceSetup
{
    public const SETUP = '/clearance_setup';

    public const PIC_TYPES = ['Direct superior', 'Job title', 'Organization', 'Employee'];

    public const TITLE = 'FORM CHECK LIST KARYAWAN BERHENTI';

    /** where the code of a PIC and of a filter is found */
    private const PIC_REF = ['Job title' => '/posisi', 'Organization' => '/department'];

    private const FILTERS = ['perusahaan' => '/perusahaan', 'lokasi' => '/lokasi', 'tipe_lokasi' => '/tipe_lokasi', 'tipe_karyawan' => '/tipe_karyawan'];

    /** The activities of a setup: JSON, checked before it is saved. $exists(collection, code) tells a master code; collection '' is an employee number. */
    public static function check(array $data, callable $exists): void
    {
        $e = [];
        $days = trim((string) ($data['batas_hari'] ?? ''));
        if ($days !== '' && (! ctype_digit($days) || (int) $days > 365)) {
            $e['batas_hari'] = ['Use a whole number of days from 0 to 365.'];
        }
        $acts = json_decode((string) ($data['kegiatan'] ?? ''), true);
        if (! is_array($acts) || ! array_is_list($acts) || ! $acts) {
            $e['kegiatan'] = ['Add at least one activity with its items.'];
        } elseif (count($acts) > 50) {
            $e['kegiatan'] = ['Use at most 50 activities.'];
        } else {
            foreach ($acts as $i => $a) {
                $n = $i + 1;
                $msg = match (true) {
                    ! is_array($a) => 'is not readable',
                    trim((string) ($a['nama'] ?? '')) === '' || mb_strlen((string) $a['nama']) > 255 => 'needs a name of at most 255 characters',
                    ! in_array($a['pic_type'] ?? '', self::PIC_TYPES, true) => 'needs a PIC type: '.implode(', ', self::PIC_TYPES),
                    ($a['pic_type'] !== 'Direct superior') && ! $exists(self::PIC_REF[$a['pic_type']] ?? '', trim((string) ($a['pic'] ?? ''))) => 'has a PIC that is not found',
                    ! is_array($a['items'] ?? null) || ! $a['items'] || count($a['items']) > 50 => 'needs 1 to 50 items',
                    default => null,
                };
                foreach (self::FILTERS as $f => $c) {
                    foreach (self::codes($a[$f] ?? '') as $code) {
                        $msg ??= $exists($c, $code) ? null : "has the code $code that is not found";
                    }
                }
                foreach (is_array($a['items'] ?? null) ? $a['items'] : [] as $j => $it) {
                    $msg ??= is_array($it) && trim((string) ($it['nama'] ?? '')) !== '' && mb_strlen((string) $it['nama']) <= 255 ? null : 'item '.($j + 1).' needs a name of at most 255 characters';
                }
                if ($msg !== null) {
                    $e['kegiatan'] = ["Activity $n $msg."];
                    break;
                }
            }
        }
        if ($e) {
            throw ValidationException::withMessages($e);
        }
    }

    /** The active setup for the company of the employee: the one of that company, else one for all companies. */
    public function pick(object $employee): ?array
    {
        $rows = DB::connection('hris')->table('module_records')->where('collection', self::SETUP)->where('status', 'Active')->orderBy('record_key')->get();
        $best = null;
        foreach ($rows as $r) {
            $f = app(ModuleStore::class)->fields($r);
            $cos = self::codes($f['perusahaan'] ?? '');
            if ($cos && ! in_array($employee->company_code, $cos, true)) {
                continue;
            }
            if ($best === null || ($cos && ! $best[1])) {
                $best = [$f, (bool) $cos];
            }
        }

        return $best[0] ?? null;
    }

    /** @return array{0: array, 1: array} the header of the checklist and its items, for this employee */
    public function build(array $setup, object $e, string $lastDay): array
    {
        $db = DB::connection('hris');
        $name = fn (string $c, ?string $k) => $k ? (string) ($db->table('master_records')->where('collection', $c)->where('record_key', $k)->value('name') ?? $k) : '';
        $locType = (string) (json_decode((string) $db->table('master_records')->where('collection', '/lokasi')->where('record_key', $e->physical_location_code)->value('data'), true)['kode_tipe_lokasi'] ?? '');
        $mine = ['perusahaan' => $e->company_code, 'lokasi' => $e->physical_location_code, 'tipe_lokasi' => $locType, 'tipe_karyawan' => $e->employee_type_code];
        $acts = array_values(array_filter(json_decode((string) $setup['kegiatan'], true) ?: [], function ($a) use ($mine) {
            foreach ($mine as $f => $v) {
                $codes = self::codes($a[$f] ?? '');
                if ($codes && ! in_array((string) $v, $codes, true)) {
                    return false;
                }
            }

            return ($a['aktif'] ?? true) !== false;
        }));
        $items = [];
        foreach ($acts as $i => $a) {
            $pic = trim((string) ($a['pic'] ?? ''));
            $who = match ($a['pic_type']) {
                'Direct superior' => DirectSuperior::name($e),
                'Job title' => (string) $db->table('employees')->where('job_title_code', $pic)->where('employment_status', 'Active')
                    ->orderByRaw('company_code = ? desc', [$e->company_code])->orderBy('employee_no')->value('full_name'),
                'Employee' => (string) $db->table('employees')->where('employee_no', $pic)->value('full_name'),
                default => '',
            };
            $role = match ($a['pic_type']) {
                'Direct superior' => 'Atasan Langsung',
                'Job title' => $name('/posisi', $pic),
                'Organization' => $name('/department', $pic),
                default => '',
            };
            foreach ($a['items'] as $j => $it) {
                $items[] = ['kode' => ($i + 1).'.'.($j + 1), 'kegiatan_no' => $i + 1, 'kegiatan' => trim((string) $a['nama']), 'nama' => trim((string) $it['nama']),
                    'wajib' => ($it['wajib'] ?? true) !== false, 'pic_type' => $a['pic_type'], 'pic' => $pic, 'pic_role' => $role, 'pic_name' => $who,
                    'status' => 'Pending', 'tanggal' => '', 'note' => '', 'done_at' => '', 'done_by' => ''];
            }
        }
        $days = trim((string) ($setup['batas_hari'] ?? '')) === '' ? 7 : (int) $setup['batas_hari'];
        $head = ['setup_code' => (string) $setup['kode'], 'judul' => trim((string) ($setup['judul'] ?? '')) ?: self::TITLE, 'catatan' => (string) ($setup['catatan'] ?? ''),
            'form_date' => HrisTime::today(), 'deadline' => $lastDay !== '' ? date('Y-m-d', strtotime($lastDay." -$days days")) : '',
            'bagian' => $name('/department', $e->department_code), 'posisi' => $name('/posisi', $e->job_title_code), 'resign_letter_date' => '', 'exit_form_date' => ''];

        return [$head, $items];
    }

    /** codes separated by commas */
    public static function codes(mixed $v): array
    {
        $v = is_array($v) ? implode(',', $v) : (string) $v;

        return array_values(array_filter(array_map('trim', explode(',', $v)), fn ($x) => $x !== ''));
    }
}
