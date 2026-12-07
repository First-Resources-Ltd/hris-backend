<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The work of the exit clearance and the exit interview, from HRIS and from ESS (the user, 05-12-2026):
 * - the PIC of an activity is the direct superior, everyone holding the job title, everyone in the organization, or one
 *   employee; one of them writes the comment of the activity and submits it for all: the activity is Done on the day it is
 *   submitted, and who submitted is recorded (NIK, name, HRIS or ESS);
 * - when every item is signed, the direct superior fills the completion date (in ESS; HR may in HRIS) and the clearance is
 *   Closed: the final salary and the Surat Keterangan Kerja are released;
 * - the exit interview is answered by the employee, and by the HRD PIC too when the setup says "Employee and HRD".
 */
class OffboardingTasks
{
    public function __construct(private ModuleStore $store)
    {
    }

    /** Is this employee a PIC of the item of the clearance of the leaver? */
    public function isPic(object $x, array $item, object $leaver): bool
    {
        $pic = (string) ($item['pic'] ?? '');

        return match ($item['pic_type'] ?? '') {
            'Direct superior' => DirectSuperior::is($x, $leaver),
            'Job title' => $x->employment_status === 'Active' && $x->job_title_code === $pic,
            'Organization' => $x->employment_status === 'Active' && $x->department_code === $pic,
            'Employee' => $x->employee_no === $pic,
            default => false,
        } && (int) $x->id !== (int) $leaver->id;
    }

    /** The HRD PIC of an exit interview: by job title, organization or one employee, as the setup says. */
    public function isInterviewer(object $x, array $f): bool
    {
        return $x->employment_status === 'Active' && match ($f['hrd_pic_type'] ?? '') {
            'Job title' => $x->job_title_code === ($f['hrd_pic'] ?? ''),
            'Organization' => $x->department_code === ($f['hrd_pic'] ?? ''),
            'Employee' => $x->employee_no === ($f['hrd_pic'] ?? ''),
            default => false,
        };
    }

    /**
     * Signs items: Done or Not applicable (a "jika ada" item only), the date and a note; Pending takes the signature back.
     * $may tells whether the signer may sign that item. @param array{no:string,name:string,via:string} $signer
     */
    public function sign(array $items, array $changes, array $signer, ?callable $may = null): array
    {
        $by = array_column($changes, null, 'kode');
        foreach ($items as &$it) {
            $new = $by[$it['kode']] ?? null;
            if ($new === null) {
                continue;
            }
            if ($may && ! $may($it)) {
                throw ValidationException::withMessages(['items.'.$it['kode'] => ['You are not the PIC of "'.$it['nama'].'".']]);
            }
            if ($new['status'] === 'Not applicable' && ($it['wajib'] ?? false)) {
                throw ValidationException::withMessages(['items.'.$it['kode'] => ['"'.$it['nama'].'" is required: it cannot be Not applicable.']]);
            }
            if ($new['status'] !== $it['status']) {
                $pending = $new['status'] === 'Pending';
                [$it['done_at'], $it['done_by'], $it['signed_by'], $it['signed_name'], $it['via']] = $pending ? ['', '', '', '', '']
                    : [HrisTime::now(), $signer['name'] !== '' ? $signer['name'] : $signer['no'], $signer['no'], $signer['name'], $signer['via']];
            }
            $it['status'] = $new['status'];
            $it['note'] = trim((string) ($new['note'] ?? ''));
            if (array_key_exists('wajib', $it)) {
                $it['tanggal'] = $it['status'] === 'Pending' ? '' : ((string) ($new['tanggal'] ?? '') ?: (($it['tanggal'] ?? '') ?: HrisTime::today()));
            }
        }
        unset($it);

        return $items;
    }

    /**
     * A PIC submits an activity with a comment: every item of it is Done, dated the day of the submit (the user, 05-12-2026).
     * @param array{no:string,name:string,via:string} $signer
     */
    public function submit(array $items, int $no, string $comment, array $signer, ?callable $may = null): array
    {
        $comment = trim($comment);
        if ($comment === '') {
            throw ValidationException::withMessages(['comment' => ['Write the comment of this activity first.']]);
        }
        $hit = false;
        foreach ($items as &$it) {
            if ((int) ($it['kegiatan_no'] ?? 0) !== $no) {
                continue;
            }
            if ($may && ! $may($it)) {
                throw ValidationException::withMessages(['kegiatan_no' => ['You are not the PIC of this activity.']]);
            }
            if ($it['status'] !== 'Pending') {
                throw ValidationException::withMessages(['kegiatan_no' => ['This activity is already submitted.']]);
            }
            $hit = true;
            [$it['status'], $it['tanggal'], $it['note'], $it['done_at'], $it['done_by'], $it['signed_by'], $it['signed_name'], $it['via']] =
                ['Done', HrisTime::today(), $comment, HrisTime::now(), $signer['name'] !== '' ? $signer['name'] : $signer['no'], $signer['no'], $signer['name'], $signer['via']];
        }
        unset($it);
        if (! $hit) {
            throw ValidationException::withMessages(['kegiatan_no' => ['This activity is not found.']]);
        }

        return $items;
    }

    /** Closed when every item is signed and, for a form of the setup, the completion date is filled. */
    public static function status(array $items, array $f): string
    {
        $all = ! array_filter($items, fn ($i) => $i['status'] === 'Pending');
        $form = $items && array_key_exists('wajib', $items[0]);

        return $all && (! $form || ($f['completion_date'] ?? '') !== '') ? 'Closed' : 'Open';
    }

    public static function progress(array $items): string
    {
        return count(array_filter($items, fn ($i) => $i['status'] !== 'Pending')).'/'.count($items);
    }

    /** Saves a clearance sheet with its items and fields; the status follows. */
    public function saveSheet(object $row, array $f, array $items, object $by): string
    {
        $f = ['items' => Offboarding::json($items), 'progress' => self::progress($items)] + $f;
        $status = self::status($items, $f);
        DB::connection('hris')->table('module_records')->where('id', $row->id)->update($this->store->columns(Offboarding::SHEET, $row->record_key, $f)
            + ['status' => $status, 'version' => $row->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $by->id]);

        return $status;
    }

    /**
     * The answers of one part of an exit interview: the employee's own, or the HRD interview. Closed when the employee has
     * answered and, with "Employee and HRD", the HRD too. The clearance gets the date the employee form came in.
     */
    public function answer(object $row, array $f, string $part, array $given, string $date, string $who, object $by): string
    {
        $key = $part === 'hrd' ? 'answers_hrd' : 'answers';
        $qs = json_decode((string) ($f[$key] ?? '[]'), true) ?: [];
        $errors = [];
        if ($qs && array_key_exists('bagian_no', $qs[0])) {
            [$qs, $errors] = ExitInterviewSetup::answer($qs, $given);
        } else {
            foreach ($qs as &$q) {
                $a = $given[$q['kode']] ?? '';
                $a = is_array($a) ? '' : trim((string) $a);
                if ($a === '' && $q['wajib']) {
                    $errors['answers.'.$q['kode']] = ['Answer this question.'];
                } elseif ($a !== '' && $q['jenis'] === 'Multiple choice' && ! in_array($a, $q['pilihan'], true)) {
                    $errors['answers.'.$q['kode']] = ['Choose one of the choices.'];
                }
                $q['jawaban'] = $a;
            }
            unset($q);
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
        $f[$key] = Offboarding::json($qs);
        if ($part === 'hrd') {
            [$f['hrd_done'], $f['interview_date'], $f['interviewer']] = [$date, $date, $who];
        } else {
            [$f['employee_done'], $f['employee_by']] = [$date, $who];
            if (($f['responden'] ?? '') !== 'Employee and HRD') {
                [$f['interview_date'], $f['interviewer']] = [$date, $who];
            }
        }
        $closed = ($f['employee_done'] ?? '') !== '' && (($f['responden'] ?? '') !== 'Employee and HRD' || ($f['hrd_done'] ?? '') !== '');
        DB::connection('hris')->table('module_records')->where('id', $row->id)->update($this->store->columns(Offboarding::INTERVIEW, $row->record_key, $f)
            + ['status' => $closed ? 'Closed' : 'Open', 'version' => $row->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $by->id]);
        if ($part !== 'hrd') {
            $sheet = $this->store->query(Offboarding::SHEET)->where('record_key', $row->record_key)->whereIn('status', ['Open', 'Closed'])->lockForUpdate()->first();
            if ($sheet && ($this->store->fields($sheet)['exit_form_date'] ?? '') === '') {
                DB::connection('hris')->table('module_records')->where('id', $sheet->id)->update($this->store->columns(Offboarding::SHEET, $sheet->record_key,
                    ['exit_form_date' => $date] + $this->store->fields($sheet)) + ['version' => $sheet->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $by->id]);
            }
        }

        return $closed ? 'Closed' : 'Open';
    }

    /**
     * The tasks of an employee in ESS: the own clearance and interview of a leaver, the activities to sign as PIC, the
     * completion to confirm as direct superior, and the interviews to do as HRD PIC.
     */
    public function tasks(object $x): array
    {
        $db = DB::connection('hris');
        $people = fn (array $ids) => $db->table('employees')->whereIn('id', $ids ?: [0])->get()->keyBy('id');
        $sheets = $this->store->query(Offboarding::SHEET)->where('status', 'Open')->orderBy('id')->get();
        $leavers = $people($sheets->pluck('employee_id')->all());
        $out = ['my_clearance' => [], 'pic' => [], 'confirm' => [], 'my_interview' => [], 'interview' => []];
        foreach ($sheets as $s) {
            $f = $this->store->fields($s);
            $items = json_decode((string) ($f['items'] ?? '[]'), true) ?: [];
            $l = $leavers[$s->employee_id] ?? null;
            if (! $l || ! $items || ! array_key_exists('wajib', $items[0])) {
                continue;
            }
            $head = ['id' => $s->id, 'version' => $s->version, 'employee_no' => $l->employee_no, 'full_name' => $l->full_name, 'bagian' => $f['bagian'] ?? '', 'posisi' => $f['posisi'] ?? '',
                'last_working_date' => $f['last_working_date'] ?? '', 'deadline' => $f['deadline'] ?? '', 'progress' => $f['progress'] ?? ''];
            if ((int) $l->id === (int) $x->id) {
                $out['my_clearance'][] = $head + ['activities' => self::activities($items)];
            }
            $mine = array_values(array_filter($items, fn ($i) => $this->isPic($x, $i, $l) && $i['status'] === 'Pending'));
            if ($mine) {
                $out['pic'][] = $head + ['activities' => self::activities($mine)];
            }
            if (DirectSuperior::is($x, $l) && ! array_filter($items, fn ($i) => $i['status'] === 'Pending')) {
                $out['confirm'][] = $head + ['activities' => self::activities($items)];
            }
        }
        $ivs = $this->store->query(Offboarding::INTERVIEW)->where('status', 'Open')->orderBy('id')->get();
        $leavers = $people($ivs->pluck('employee_id')->all());
        foreach ($ivs as $r) {
            $f = $this->store->fields($r);
            $l = $leavers[$r->employee_id] ?? null;
            if (! $l) {
                continue;
            }
            $head = ['id' => $r->id, 'version' => $r->version, 'employee_no' => $l->employee_no, 'full_name' => $l->full_name, 'judul' => $f['judul'] ?? 'FORM EXIT INTERVIEW',
                'jabatan' => $f['jabatan'] ?? '', 'resign_date' => $f['resign_date'] ?? ''];
            if ((int) $l->id === (int) $x->id && ($f['employee_done'] ?? '') === '') {
                $out['my_interview'][] = $head + ['part' => 'employee', 'questions' => json_decode((string) ($f['answers'] ?? '[]'), true) ?: []];
            }
            if (($f['responden'] ?? '') === 'Employee and HRD' && ($f['hrd_done'] ?? '') === '' && (int) $l->id !== (int) $x->id && $this->isInterviewer($x, $f)) {
                $out['interview'][] = $head + ['part' => 'hrd', 'questions' => json_decode((string) ($f['answers_hrd'] ?? '[]'), true) ?: []];
            }
        }

        return $out;
    }

    /** items grouped by activity, with the comment, the date and who submitted it */
    public static function activities(array $items): array
    {
        $g = [];
        foreach ($items as $i) {
            $n = (int) ($i['kegiatan_no'] ?? 0);
            $g[$n] ??= ['no' => $n, 'kegiatan' => $i['kegiatan'] ?? '', 'pic_role' => $i['pic_role'] ?? '', 'pic_name' => $i['pic_name'] ?? '',
                'status' => $i['status'] === 'Pending' ? 'Pending' : 'Done', 'comment' => (string) ($i['note'] ?? ''), 'tanggal' => (string) ($i['tanggal'] ?? ''),
                'submitted_by' => (string) ($i['signed_by'] ?? ''), 'submitted_name' => (string) ($i['signed_name'] ?? ''), 'via' => (string) ($i['via'] ?? ''), 'items' => []];
            if ($i['status'] === 'Pending') {
                $g[$n]['status'] = 'Pending';
            }
            $g[$n]['items'][] = array_intersect_key($i, array_flip(['kode', 'nama', 'wajib', 'status', 'tanggal', 'note', 'signed_by', 'signed_name', 'via']));
        }

        return array_values($g);
    }
}
