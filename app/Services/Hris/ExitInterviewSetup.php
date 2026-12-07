<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exit Interview Setup as the "Form Exit Interview" of the user (05-12-2026): a form has sections (I. Alasan Pengunduran
 * Diri, II. Kesan Pribadi) with questions in order. A question is one choice, several choices (ticks), a text or Ya/Tidak,
 * required or not, active or not, and may have a follow-up question asked when the answer is a given one ("Sebutkan alasan
 * anda?"). A question marked as the resign reason is counted in the recap of the reasons. The text may use {company} and
 * {group}: the name of the company and of the business group of the employee, so no company name is written in the code.
 * Posting a termination makes the interview of the employee from the Active form of the company (Offboarding::open).
 */
class ExitInterviewSetup
{
    public const SETUP = '/exit_interview_setup';

    public const TYPES = ['Single choice', 'Checkboxes', 'Text', 'Yes/No'];

    public const YES_NO = ['Ya', 'Tidak'];

    public const TITLE = 'FORM EXIT INTERVIEW';

    /** who answers: the employee only, or the employee and the HRD PIC (two answers, the user 05-12-2026) */
    public const RESPONDENTS = ['Employee only', 'Employee and HRD'];

    public const HRD_PIC = ['Job title' => '/posisi', 'Organization' => '/department', 'Employee' => ''];

    public static function check(array $data, ?callable $exists = null): void
    {
        $two = ($data['responden'] ?? '') === 'Employee and HRD';
        if ($two && (! array_key_exists($data['hrd_pic_type'] ?? '', self::HRD_PIC) || ($exists && ! $exists(self::HRD_PIC[$data['hrd_pic_type']], trim((string) ($data['hrd_pic'] ?? '')))))) {
            throw ValidationException::withMessages(['hrd_pic' => ['Choose the HRD PIC of the interview: a job title, an organization or an employee.']]);
        }
        $secs = json_decode((string) ($data['bagian'] ?? ''), true);
        $msg = null;
        if (! is_array($secs) || ! array_is_list($secs) || ! $secs || count($secs) > 20) {
            $msg = 'Add 1 to 20 sections with their questions.';
        } else {
            foreach ($secs as $i => $s) {
                $at = 'Section '.($i + 1);
                $msg ??= is_array($s) && trim((string) ($s['judul'] ?? '')) !== '' ? null : "$at needs a title.";
                $qs = is_array($s) ? ($s['pertanyaan'] ?? null) : null;
                $msg ??= is_array($qs) && $qs && count($qs) <= 50 ? null : "$at needs 1 to 50 questions.";
                foreach (is_array($qs) ? $qs : [] as $j => $q) {
                    $msg ??= self::question($q, "$at question ".($j + 1));
                    if (is_array($q) && ! empty($q['lanjutan']) && $msg === null) {
                        $f = $q['lanjutan'];
                        $msg = self::question($f, "$at question ".($j + 1).' follow-up');
                        $opts = self::options($q);
                        $msg ??= ! is_array($f) || ($f['kapan'] ?? '') === '' || in_array($f['kapan'], $opts, true) ? null : "$at question ".($j + 1).' follow-up is asked on an answer that is not a choice.';
                    }
                }
            }
        }
        if ($msg !== null) {
            throw ValidationException::withMessages(['bagian' => [$msg]]);
        }
    }

    private static function question(mixed $q, string $at): ?string
    {
        return match (true) {
            ! is_array($q) => "$at is not readable.",
            trim((string) ($q['teks'] ?? '')) === '' || mb_strlen((string) $q['teks']) > 1000 => "$at needs a text of at most 1,000 characters.",
            ! in_array($q['jenis'] ?? '', self::TYPES, true) => "$at needs a type: ".implode(', ', self::TYPES).'.',
            in_array($q['jenis'], ['Single choice', 'Checkboxes'], true) && count(self::options($q)) < 2 => "$at needs at least 2 choices.",
            default => null,
        };
    }

    /** the choices of a question: Ya/Tidak, or one per line */
    public static function options(array $q): array
    {
        if (($q['jenis'] ?? '') === 'Yes/No') {
            return self::YES_NO;
        }
        $p = $q['pilihan'] ?? [];

        return array_values(array_unique(array_filter(array_map('trim', is_array($p) ? $p : preg_split('/[\r\n;]+/', (string) $p)), fn ($x) => $x !== '')));
    }

    /** The active form for the company of the employee: the one of that company, else one for all companies. */
    public function pick(object $employee): ?array
    {
        $best = null;
        foreach (DB::connection('hris')->table('module_records')->where('collection', self::SETUP)->where('status', 'Active')->orderBy('record_key')->get() as $r) {
            $f = app(ModuleStore::class)->fields($r);
            $cos = ClearanceSetup::codes($f['perusahaan'] ?? '');
            if ($cos && ! in_array($employee->company_code, $cos, true)) {
                continue;
            }
            if ($best === null || ($cos && ! $best[1])) {
                $best = [$f, (bool) $cos];
            }
        }

        return $best[0] ?? null;
    }

    /** @return array{0: array, 1: array} the header of the interview and its questions, for this employee */
    public function build(array $setup, object $e, array $termination): array
    {
        $db = DB::connection('hris');
        $master = fn (string $c, ?string $k) => $k ? $db->table('master_records')->where('collection', $c)->where('record_key', $k)->first(['name', 'data']) : null;
        $co = $master('/perusahaan', $e->company_code);
        $group = $master('/group_bisnis', (string) (json_decode((string) ($co->data ?? ''), true)['kode_grup_bisnis'] ?? ''));
        $words = ['{company}' => (string) ($co->name ?? $e->company_code), '{group}' => (string) ($group->name ?? $co->name ?? $e->company_code)];
        $text = fn (string $t) => strtr(trim($t), $words);
        $out = [];
        $n = 0;
        foreach (array_values(array_filter(json_decode((string) $setup['bagian'], true) ?: [], fn ($s) => ($s['aktif'] ?? true) !== false)) as $i => $s) {
            foreach (array_values(array_filter($s['pertanyaan'], fn ($q) => ($q['aktif'] ?? true) !== false)) as $j => $q) {
                $kode = 'Q'.(++$n);
                $one = fn (array $x, string $k, string $parent = '', string $when = '') => ['kode' => $k, 'bagian_no' => $i + 1, 'bagian' => $text((string) $s['judul']),
                    'pertanyaan' => $text((string) $x['teks']), 'jenis' => $x['jenis'], 'pilihan' => array_map($text, self::options($x)), 'wajib' => ($x['wajib'] ?? false) === true,
                    'alasan' => $parent === '' && ($q['alasan'] ?? false) === true, 'parent' => $parent, 'kapan' => $when, 'jawaban' => $x['jenis'] === 'Checkboxes' ? [] : ''];
                $out[] = $one($q, $kode);
                if (! empty($q['lanjutan']) && is_array($q['lanjutan'])) {
                    $out[] = $one($q['lanjutan'], $kode.'F', $kode, (string) ($q['lanjutan']['kapan'] ?? ''));
                }
            }
        }
        $head = ['setup_code' => (string) $setup['kode'], 'judul' => $text((string) ($setup['judul'] ?? '')) ?: self::TITLE, 'pengantar' => $text((string) ($setup['pengantar'] ?? '')),
            'company_name' => $words['{company}'], 'jabatan' => (string) ($master('/posisi', $e->job_title_code)->name ?? $e->job_title_code),
            'atasan' => DirectSuperior::name($e),
            'join_date' => (string) $e->join_date, 'resign_date' => (string) ($termination['tanggal_efektif'] ?? ''),
            'responden' => ($setup['responden'] ?? '') === 'Employee and HRD' ? 'Employee and HRD' : 'Employee only', 'employee_done' => '', 'hrd_done' => ''];
        if ($head['responden'] === 'Employee and HRD') {
            $pic = trim((string) ($setup['hrd_pic'] ?? ''));
            $head += ['hrd_pic_type' => (string) $setup['hrd_pic_type'], 'hrd_pic' => $pic, 'answers_hrd' => Offboarding::json($out),
                'hrd_role' => $setup['hrd_pic_type'] === 'Employee' ? (string) $db->table('employees')->where('employee_no', $pic)->value('full_name') : (string) ($master(self::HRD_PIC[$setup['hrd_pic_type']], $pic)->name ?? $pic)];
        }

        return [$head, $out];
    }

    /**
     * The answers of a form-style interview: a choice must be one of the choices, ticks a list of them; a follow-up is only
     * kept when its question is answered with the answer it is asked on. @return array{0: array, 1: array} questions, errors
     */
    public static function answer(array $qs, array $given): array
    {
        $errors = [];
        $by = [];
        foreach ($qs as &$q) {
            $a = $given[$q['kode']] ?? null;
            $asked = $q['parent'] === '' || (($p = $by[$q['parent']] ?? '') !== '' && $p !== [] && ($q['kapan'] === '' || $p === $q['kapan'] || (is_array($p) && in_array($q['kapan'], $p, true))));
            if ($q['jenis'] === 'Checkboxes') {
                $a = $asked ? array_values(array_unique(array_filter(array_map(fn ($x) => trim((string) $x), (array) $a), fn ($x) => $x !== ''))) : [];
                $bad = array_diff($a, $q['pilihan']);
            } else {
                $a = $asked && ! is_array($a) ? trim((string) $a) : '';
                $bad = $a !== '' && $q['jenis'] !== 'Text' && ! in_array($a, $q['pilihan'], true);
            }
            if ($bad) {
                $errors['answers.'.$q['kode']] = ['Choose from the choices.'];
            } elseif ($asked && $q['wajib'] && ($a === '' || $a === [])) {
                $errors['answers.'.$q['kode']] = ['Answer this question.'];
            } elseif (mb_strlen(is_array($a) ? implode('', $a) : $a) > 20000) {
                $errors['answers.'.$q['kode']] = ['Use at most 20,000 characters.'];
            }
            $q['jawaban'] = $a;
            $by[$q['kode']] = $a;
        }
        unset($q);

        return [$qs, $errors];
    }
}
