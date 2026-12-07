<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\EmployeeScope;
use App\Services\Hris\ExitInterviewSetup;
use App\Services\Hris\HrisTime;
use App\Services\Hris\ModuleStore;
use App\Services\Hris\Offboarding;
use App\Services\Hris\OffboardingTasks;
use App\Services\Hris\SalaryVault;
use App\Services\Hris\SessionService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The clearance items and the exit interview answers of a posted termination (the user, 04-12-2026). */
class OffboardingController extends HrisController
{
    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private EmployeeScope $scope, private ModuleStore $store)
    {
        parent::__construct($sessions, $audit, $access);
    }

    /**
     * Done / Not applicable / Pending per item, with a note and the date it was signed. A required item cannot be Not
     * applicable; only a "jika ada" item can. HRD fills the dates the resignation letter and the exit interview form came in.
     * When no item is Pending the sheet is Closed; a Closed sheet can still be corrected (the user, 05-12-2026).
     */
    public function items(Request $request, string $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1'], 'items' => ['present', 'array', 'max:200'], 'items.*.kode' => ['required', 'string', 'max:100'],
            'items.*.status' => ['required', 'string', 'in:'.implode(',', Offboarding::ITEM_STATES)], 'items.*.note' => ['nullable', 'string', 'max:1000'],
            'items.*.tanggal' => ['nullable', 'date_format:Y-m-d'], 'resign_letter_date' => ['nullable', 'date_format:Y-m-d'], 'exit_form_date' => ['nullable', 'date_format:Y-m-d'],
            'completion_date' => ['nullable', 'date_format:Y-m-d']]);
        $this->allow($request, Offboarding::SHEET, [Offboarding::SHEET], 'Edit');
        $me = $this->user($request);

        return $this->ok($this->atomic(function () use ($request, $id, $v, $me) {
            [$row, $f] = $this->open($request, Offboarding::SHEET, (int) $id, ['Open', 'Closed']);
            if ((int) $row->version !== (int) $v['version']) {
                throw new HrisStop(409, 'CHANGED', 'Someone else changed this record. Reload it and try again.');
            }
            $tasks = app(OffboardingTasks::class);
            $no = (string) ($me->employee_no ?? '');
            $signer = ['no' => $no, 'name' => (string) ($no !== '' ? $this->db()->table('employees')->where('employee_no', $no)->value('full_name') : '') ?: (string) ($me->username ?? $me->id), 'via' => 'HRIS'];
            $items = $tasks->sign(json_decode((string) ($f['items'] ?? '[]'), true) ?: [], $v['items'], $signer);
            $hrd = array_map(fn ($x) => (string) $x, array_intersect_key($v, array_flip(['resign_letter_date', 'exit_form_date', 'completion_date'])));
            // HR may fill the completion date in HRIS too, instead of the direct superior in ESS (the user, 05-12-2026)
            if (($hrd['completion_date'] ?? '') !== '' && ($hrd['completion_date'] ?? '') !== ($f['completion_date'] ?? '')) {
                $hrd += ['confirmed_by' => $signer['no'], 'confirmed_name' => $signer['name'], 'confirmed_via' => 'HRIS'];
            }
            $status = $tasks->saveSheet($row, $hrd + $f, $items, $me);
            $this->audit->add(['action' => 'Clearance', 'route' => Offboarding::SHEET, 'record' => '#'.$row->id.' '.$row->employee_no, 'detail' => OffboardingTasks::progress($items).' done'], $me);

            return ['progress' => OffboardingTasks::progress($items), 'status' => $status];
        }));
    }

    /** HR submits an activity of a checklist with its comment, for the PIC (dated today, recorded as HRIS) (the user, 05-12-2026) */
    public function submit(Request $request, string $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1'], 'kegiatan_no' => ['required', 'integer', 'min:1'], 'comment' => ['required', 'string', 'max:2000']]);
        $this->allow($request, Offboarding::SHEET, [Offboarding::SHEET], 'Edit');
        $me = $this->user($request);

        return $this->ok($this->atomic(function () use ($request, $id, $v, $me) {
            [$row, $f] = $this->open($request, Offboarding::SHEET, (int) $id);
            if ((int) $row->version !== (int) $v['version']) {
                throw new HrisStop(409, 'CHANGED', 'Someone else changed this record. Reload it and try again.');
            }
            $tasks = app(OffboardingTasks::class);
            $no = (string) ($me->employee_no ?? '');
            $signer = ['no' => $no, 'name' => (string) ($no !== '' ? $this->db()->table('employees')->where('employee_no', $no)->value('full_name') : '') ?: (string) ($me->username ?? $me->id), 'via' => 'HRIS'];
            $items = $tasks->submit(json_decode((string) ($f['items'] ?? '[]'), true) ?: [], (int) $v['kegiatan_no'], $v['comment'], $signer);
            $status = $tasks->saveSheet($row, $f, $items, $me);
            $this->audit->add(['action' => 'Clearance', 'route' => Offboarding::SHEET, 'record' => '#'.$row->id.' '.$row->employee_no, 'detail' => 'Activity '.$v['kegiatan_no'].' submitted'], $me);

            return ['progress' => OffboardingTasks::progress($items), 'status' => $status];
        }));
    }

    /** The answers of the exit interview. Required questions must be answered; a multiple choice answer is one of its choices. */
    public function answers(Request $request, string $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1'], 'interview_date' => ['required', 'date_format:Y-m-d'], 'interviewer' => ['required', 'string', 'max:255'],
            'answers' => ['present', 'array', 'max:200'], 'answers.*' => ['nullable'], 'answers.*.*' => ['nullable', 'string', 'max:1000'], 'part' => ['nullable', 'in:employee,hrd']]);
        $this->allow($request, Offboarding::INTERVIEW, [Offboarding::INTERVIEW], 'Edit');
        $me = $this->user($request);

        return $this->ok($this->atomic(function () use ($request, $id, $v, $me) {
            [$row, $f] = $this->open($request, Offboarding::INTERVIEW, (int) $id);
            if ((int) $row->version !== (int) $v['version']) {
                throw new HrisStop(409, 'CHANGED', 'Someone else changed this record. Reload it and try again.');
            }
            // "Employee and HRD": HR answers the HRD interview here unless the employee part is chosen; else the employee part
            $part = ($f['responden'] ?? '') === 'Employee and HRD' ? ($v['part'] ?? 'hrd') : 'employee';
            $status = app(OffboardingTasks::class)->answer($row, $f, $part, $v['answers'], $v['interview_date'], trim($v['interviewer']), $me);
            $this->audit->add(['action' => 'Exit Interview', 'route' => Offboarding::INTERVIEW, 'record' => '#'.$row->id.' '.$row->employee_no, 'detail' => $part], $me);

            return ['status' => $status];
        }));
    }

    /**
     * The recap of the resign reasons: the answers of the questions marked as the reason, in the exit interviews done in a
     * period, per choice (the user, 05-12-2026).
     */
    public function reasons(Request $request)
    {
        $v = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'company_code' => ['nullable', 'string', 'max:20']]);
        $this->allow($request, Offboarding::INTERVIEW, [Offboarding::INTERVIEW]);
        $rows = $this->store->query(Offboarding::INTERVIEW)->where('module_records.status', 'Closed')
            ->whereIn('module_records.employee_id', $this->scope->employees($this->user($request))->select('employees.id'))
            ->when($v['company_code'] ?? null, fn ($q, $c) => $q->where('module_records.company_code', $c))->get();
        $count = [];
        $people = 0;
        foreach ($rows as $r) {
            $f = $this->store->fields($r);
            $date = (string) ($f['interview_date'] ?? '');
            if ($date < $v['from'] || $date > $v['to']) {
                continue;
            }
            $people++;
            foreach (json_decode((string) ($f['answers'] ?? '[]'), true) ?: [] as $q) {
                if (! ($q['alasan'] ?? false)) {
                    continue;
                }
                foreach ((array) $q['jawaban'] as $a) {
                    if ($a !== '') {
                        $count[$q['pertanyaan']][$a] = ($count[$q['pertanyaan']][$a] ?? 0) + 1;
                    }
                }
            }
        }
        $out = [];
        foreach ($count as $question => $answers) {
            arsort($answers);
            foreach ($answers as $a => $n) {
                $out[] = ['question' => $question, 'reason' => (string) $a, 'count' => $n, 'percent' => $people ? round($n * 100 / $people, 1) : 0];
            }
        }

        return $this->ok(['interviews' => $people, 'rows' => $out]);
    }

    /**
     * Posted terminations without a clearance sheet or an exit interview: those imported as Posted from the old HRIS, or
     * posted before a setup existed. HR chooses which to make (the user, 05-12-2026); old leavers need none.
     */
    public function missing(Request $request)
    {
        $v = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'limit' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $this->allow($request, Offboarding::SHEET, [Offboarding::SHEET]);
        $q = app(Offboarding::class)->missing($v['from'] ?? null, $this->scope->employees($this->user($request))->select('employees.id'));

        return $this->ok(['total' => (clone $q)->count(), 'ready' => app(Offboarding::class)->ready(), 'rows' => $q->limit((int) ($v['limit'] ?? 200))->get()
            ->map(fn ($r) => ['id' => (int) $r->id, 'number' => $r->number, 'effective_date' => (string) $r->effective_date, 'employee_no' => $r->employee_no,
                'full_name' => $r->full_name, 'has_sheet' => (bool) $r->has_sheet, 'has_interview' => (bool) $r->has_interview])]);
    }

    /** Makes the missing clearance sheets and exit interviews of the chosen posted terminations from the setups of now. */
    public function make(Request $request)
    {
        $v = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer']]);
        $this->allow($request, Offboarding::SHEET, [Offboarding::SHEET], 'Edit');
        $me = $this->user($request);
        $ready = app(Offboarding::class)->ready();
        if (! $ready['clearance'] && ! $ready['interview']) {
            throw new HrisStop(409, 'NO_SETUP', 'There is no Active Exit Clearance Setup or Exit Interview Setup. Make one first in Termination › Setup.');
        }

        return $this->ok($this->atomic(function () use ($v, $me) {
            $vault = app(SalaryVault::class);
            $rows = $this->db()->table('transactions')->whereIn('id', $v['ids'])->where('type', '/employee_termination')->where('status', 'Posted')
                ->whereIn('employee_id', $this->scope->employees($me)->select('employees.id'))->lockForUpdate()->get();
            $out = ['sheets' => 0, 'interviews' => 0];
            foreach ($rows as $row) {
                $data = $vault->openJson(json_decode($row->data ?? '{}', true) ?: [], SalaryVault::purpose('transactions.data', (int) $row->employee_id));
                $e = $this->db()->table('employees')->where('id', $row->employee_id)->first();
                $made = app(Offboarding::class)->make($row, $data, $e, $me);
                $out['sheets'] += (int) $made['sheet'];
                $out['interviews'] += (int) $made['interview'];
            }
            $this->audit->add(['action' => 'Make offboarding', 'route' => Offboarding::SHEET, 'record' => count($rows).' termination(s)',
                'detail' => $out['sheets'].' clearance, '.$out['interviews'].' interview'], $me);

            return $out + ['terminations' => count($rows)];
        }));
    }

    /**
     * Exit Analysis (the user, 05-12-2026): the leavers of a period, by their posted termination, with the reason of the
     * termination, the answers of their exit interview and the state of their clearance, for the dashboard and the Excel
     * report. One row per termination; the page counts them by reason, organization, level and length of service.
     */
    public function analysis(Request $request)
    {
        $v = $request->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'], 'company_code' => ['nullable', 'string', 'max:20']]);
        $this->allow($request, '/exit_analysis', ['/exit_analysis']);
        $rows = $this->db()->table('transactions as t')->join('employees as e', 'e.id', '=', 't.employee_id')
            ->where('t.type', '/employee_termination')->where('t.status', 'Posted')->whereBetween('t.effective_date', [$v['from'], $v['to']])
            ->whereIn('t.employee_id', $this->scope->employees($this->user($request))->select('employees.id'))
            ->when($v['company_code'] ?? null, fn ($q, $c) => $q->where('e.company_code', $c))->orderBy('t.effective_date')->orderBy('t.id')->limit(20000)
            ->get(['t.id', 't.number', 't.effective_date', 't.reason_code', 'e.employee_no', 'e.full_name', 'e.company_code', 'e.department_code', 'e.job_title_code',
                'e.job_level_code', 'e.physical_location_code', 'e.employee_type_code', 'e.join_date', 'e.gender']);
        $records = $this->db()->table('module_records')->whereIn('collection', [Offboarding::SHEET, Offboarding::INTERVIEW])->where('status', '<>', 'Canceled')
            ->where('record_key', 'like', 'trm%')->whereIn('employee_id', $rows->pluck('id')->isEmpty() ? [0] : $this->db()->table('transactions')->whereIn('id', $rows->pluck('id'))->select('employee_id'))
            ->orderBy('id')->get();
        $by = [];
        foreach ($records as $r) {
            if (preg_match('/^trm([0-9]+)-/', $r->record_key, $m)) {
                $by[(int) $m[1]][$r->collection] = $r;
            }
        }

        return $this->ok($rows->map(function ($t) use ($by) {
            $iv = $by[$t->id][Offboarding::INTERVIEW] ?? null;
            $cl = $by[$t->id][Offboarding::SHEET] ?? null;
            $i = $iv ? $this->store->fields($iv) : [];
            $c = $cl ? $this->store->fields($cl) : [];
            $items = $cl ? (json_decode((string) ($c['items'] ?? '[]'), true) ?: []) : [];
            $dates = array_filter(array_map(fn ($x) => (string) (($x['tanggal'] ?? '') ?: substr((string) ($x['done_at'] ?? ''), 0, 10)), $items));

            return ['termination_no' => $t->number, 'effective_date' => (string) $t->effective_date, 'reason_code' => (string) $t->reason_code, 'employee_no' => $t->employee_no,
                'full_name' => $t->full_name, 'company_code' => $t->company_code, 'department_code' => $t->department_code, 'job_title_code' => $t->job_title_code,
                'job_level_code' => $t->job_level_code, 'location_code' => $t->physical_location_code, 'employee_type_code' => $t->employee_type_code,
                'join_date' => (string) $t->join_date, 'gender' => $t->gender,
                'interview' => $iv ? ['status' => $iv->status, 'interview_date' => (string) ($i['interview_date'] ?? ''), 'interviewer' => (string) ($i['interviewer'] ?? ''),
                    'answers' => array_map(fn ($q) => ['kode' => $q['kode'] ?? '', 'bagian' => $q['bagian'] ?? '', 'pertanyaan' => $q['pertanyaan'] ?? '', 'jenis' => $q['jenis'] ?? '',
                        'alasan' => (bool) ($q['alasan'] ?? false), 'parent' => $q['parent'] ?? '', 'jawaban' => $q['jawaban'] ?? ''], json_decode((string) ($i['answers'] ?? '[]'), true) ?: [])] : null,
                'clearance' => $cl ? ['status' => $cl->status, 'progress' => (string) ($c['progress'] ?? ''), 'deadline' => (string) ($c['deadline'] ?? ''),
                    'done_date' => $cl->status === 'Closed' && $dates ? max($dates) : '',
                    'pending' => array_values(array_unique(array_map(fn ($x) => (string) ($x['kegiatan'] ?? $x['nama'] ?? ''), array_filter($items, fn ($x) => ($x['status'] ?? '') === 'Pending'))))] : null];
        })->values());
    }

    /** Is the final salary and the Surat Keterangan Kerja of the employee held by an exit clearance that is not complete? */
    public function hold(Request $request)
    {
        $v = $request->validate(['employee_no' => ['required', 'string', 'max:30']]);
        $e = $this->scope->employees($this->user($request))->where('employees.employee_no', $v['employee_no'])->first(['employees.id'])
            ?? throw new HrisStop(404, 'NOT_FOUND', 'This employee is not found.');
        $sheet = $this->store->query(Offboarding::SHEET)->where('employee_id', $e->id)->whereIn('status', ['Open', 'Closed'])->orderByDesc('id')->first();

        return $this->ok(['held' => $sheet?->status === 'Open', 'id' => $sheet?->id, 'status' => $sheet?->status,
            'progress' => $sheet ? ($this->store->fields($sheet)['progress'] ?? '') : null]);
    }

    /** an Open record of an employee in the data scope of the user */
    private function open(Request $request, string $collection, int $id, array $status = ['Open']): array
    {
        $row = $this->store->query($collection)->join('employees', 'employees.id', '=', 'module_records.employee_id')->where('module_records.id', $id)
            ->whereIn('module_records.employee_id', $this->scope->employees($this->user($request))->select('employees.id'))->lockForUpdate()
            ->first(['module_records.*', 'employees.employee_no']) ?? throw new HrisStop(404, 'NOT_FOUND', 'This record is not found.');
        if (! in_array($row->status, $status, true)) {
            throw new HrisStop(409, 'STATUS', "This record is {$row->status}. Only an ".implode(' or ', $status).' record can be changed.');
        }

        return [$row, $this->store->fields($row)];
    }
}
