<?php

namespace App\Services\Hris;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Offboarding Clearance and Exit Interview come from the termination (the user, 04-12-2026): posting a termination makes
 * the clearance sheet from the Exit Clearance Setup (or the plain Clearance Items) and the exit interview from the Exit Interview Questions
 * of the termination setup. Nobody adds them by hand; unposting the termination cancels them.
 */
class Offboarding
{
    public const SHEET = '/offboarding';

    public const INTERVIEW = '/exit_interview';

    public const ITEMS = '/clearance_item';

    public const QUESTIONS = '/exit_question';

    public const ITEM_STATES = ['Pending', 'Done', 'Not applicable'];

    public function __construct(private ModuleStore $store)
    {
    }

    public function open(object $row, array $data, object $employee, object $user, bool $sheet = true, bool $interview = true, ?string $key = null): void
    {
        $db = DB::connection('hris');
        // the Termination Reason says whether it needs an exit clearance and an exit interview (empty = Yes; PHK needs no interview, the user 05-12-2026)
        $need = self::needs((string) ($data['kode_terminasi'] ?? ''));
        [$sheet, $interview] = [$sheet && $need['clearance'], $interview && $need['interview']];
        $base = ['termination_no' => (string) ($row->number ?? ''), 'last_working_date' => (string) ($data['tanggal_kerja_terakhir'] ?? '')];
        $key ??= 'trm'.$row->id.'-'.Str::lower(Str::random(8));
        // the Exit Clearance Setup of the company (Form Check List Karyawan Berhenti, the user 05-12-2026); else the plain Clearance Items
        $setup = app(ClearanceSetup::class)->pick($employee);
        $sorted = fn (string $c) => collect($this->store->all($c, 'Active'))->map(fn ($r) => $r->fields)
            ->sortBy(fn ($f) => sprintf('%09d|%s', (int) ($f['urutan'] ?? 0), $f['kode'] ?? ''))->values()->all();
        $items = $setup ? [] : $sorted(self::ITEMS);
        $pics = $db->table('employees')->whereIn('employee_no', array_column($items, 'pic'))->pluck('full_name', 'employee_no')->all();
        $items = array_map(fn ($f) => ['kode' => (string) $f['kode'], 'nama' => (string) $f['nama'], 'pic' => (string) ($f['pic'] ?? ''), 'pic_name' => (string) ($pics[$f['pic'] ?? ''] ?? ''),
            'status' => 'Pending', 'note' => '', 'done_at' => '', 'done_by' => ''], $items);
        $questions = array_map(fn ($f) => ['kode' => (string) $f['kode'], 'pertanyaan' => (string) $f['pertanyaan'], 'jenis' => (string) $f['jenis'],
            'pilihan' => self::choices($f['pilihan'] ?? ''), 'wajib' => ($f['wajib'] ?? '') === 'Yes', 'jawaban' => ''], $sorted(self::QUESTIONS));
        $head = [];
        if ($setup) {
            [$head, $items] = app(ClearanceSetup::class)->build($setup, $employee, $base['last_working_date']);
        }
        if ($items && $sheet) {
            $this->add(self::SHEET, $key, $base + $head + ['progress' => '0/'.count($items), 'items' => self::json($items)], $employee, $user);
        }
        // the Exit Interview Setup of the company (Form Exit Interview, the user 05-12-2026); else the plain Exit Interview Questions
        $form = app(ExitInterviewSetup::class)->pick($employee);
        $ihead = [];
        if ($form) {
            [$ihead, $questions] = app(ExitInterviewSetup::class)->build($form, $employee, $data);
        }
        if ($questions && $interview) {
            $this->add(self::INTERVIEW, $key, $base + $ihead + ['interview_date' => '', 'interviewer' => '', 'answers' => self::json($questions)], $employee, $user);
        }
    }

    /**
     * The posted terminations that have no clearance sheet or no exit interview: those imported as Posted (the backup of
     * the old HRIS) or posted before a setup existed (the user, 05-12-2026). With $from, only those leaving on or after it.
     */
    public function missing(?string $from, $employees)
    {
        $has = fn (string $c) => fn ($q) => $q->selectRaw('1')->from('module_records as m')->where('m.collection', $c)->where('m.status', '<>', 'Canceled')
            ->whereRaw("m.record_key like concat('trm', t.id, '-%')");

        // a reason that needs no clearance / no interview is not missing it
        $no = fn (string $k) => fn ($q) => $q->selectRaw('1')->from('master_records as r')->where('r.collection', '/__terminasi')->whereColumn('r.record_key', 't.reason_code')
            ->whereRaw("json_unquote(json_extract(r.data, '$.".$k."')) = 'No'");

        return DB::connection('hris')->table('transactions as t')->join('employees as e', 'e.id', '=', 't.employee_id')
            ->where('t.type', '/employee_termination')->where('t.status', 'Posted')->whereIn('t.employee_id', $employees)
            ->when($from, fn ($q) => $q->where('t.effective_date', '>=', $from))
            ->where(fn ($q) => $q->where(fn ($q) => $q->whereNotExists($has(self::SHEET))->whereNotExists($no('perlu_clearance')))
                ->orWhere(fn ($q) => $q->whereNotExists($has(self::INTERVIEW))->whereNotExists($no('perlu_interview'))))
            ->selectRaw('t.id, t.number, t.effective_date, e.employee_no, e.full_name')
            ->selectRaw("exists(select 1 from module_records m where m.collection = ? and m.status <> 'Canceled' and m.record_key like concat('trm', t.id, '-%')) as has_sheet", [self::SHEET])
            ->selectRaw("exists(select 1 from module_records m where m.collection = ? and m.status <> 'Canceled' and m.record_key like concat('trm', t.id, '-%')) as has_interview", [self::INTERVIEW])
            ->orderByDesc('t.effective_date')->orderBy('t.id');
    }

    /** Makes the missing clearance sheet and exit interview of a posted termination, with the same key as the part that exists. */
    public function make(object $row, array $data, object $employee, object $user): array
    {
        $old = DB::connection('hris')->table('module_records')->whereIn('collection', [self::SHEET, self::INTERVIEW])->where('status', '<>', 'Canceled')
            ->where('record_key', 'like', 'trm'.$row->id.'-%')->get(['collection', 'record_key']);
        $before = $old->count();
        $this->open($row, $data, $employee, $user, ! $old->contains('collection', self::SHEET), ! $old->contains('collection', self::INTERVIEW), $old->first()?->record_key);
        $now = DB::connection('hris')->table('module_records')->whereIn('collection', [self::SHEET, self::INTERVIEW])->where('status', '<>', 'Canceled')
            ->where('record_key', 'like', 'trm'.$row->id.'-%')->pluck('collection')->all();

        return ['sheet' => in_array(self::SHEET, $now, true) && ! $old->contains('collection', self::SHEET), 'interview' => in_array(self::INTERVIEW, $now, true) && ! $old->contains('collection', self::INTERVIEW), 'made' => count($now) - $before];
    }

    /** Is there anything to make a clearance sheet or an exit interview from? */
    public function ready(): array
    {
        $any = fn (string $c) => DB::connection('hris')->table('module_records')->where('collection', $c)->where('status', 'Active')->exists();

        return ['clearance' => $any(ClearanceSetup::SETUP) || $any(self::ITEMS), 'interview' => $any(ExitInterviewSetup::SETUP) || $any(self::QUESTIONS)];
    }

    public function cancel(object $row, object $user): void
    {
        DB::connection('hris')->table('module_records')->whereIn('collection', [self::SHEET, self::INTERVIEW])->where('record_key', 'like', 'trm'.$row->id.'-%')
            ->where('status', '<>', 'Canceled')->update(['status' => 'Canceled', 'version' => DB::raw('version + 1'), 'updated_at' => HrisTime::now(), 'updated_by' => $user->id]);
    }

    /**
     * The employees whose exit clearance is not complete (an Open sheet): their final salary and their Surat Keterangan Kerja
     * are held (the note of the form, the user 05-12-2026). With $until, only those who leave on or before that date.
     */
    public function held(array $employeeIds, ?string $until = null): array
    {
        return $employeeIds ? DB::connection('hris')->table('module_records as m')->join('employees as e', 'e.id', '=', 'm.employee_id')
            ->where('m.collection', self::SHEET)->where('m.status', 'Open')->whereIn('m.employee_id', $employeeIds)
            ->when($until, fn ($q) => $q->whereNotNull('e.resign_date')->where('e.resign_date', '<=', $until))
            ->distinct()->pluck('m.employee_id')->map(fn ($x) => (int) $x)->all() : [];
    }

    /** Does the termination reason need an exit clearance / an exit interview? Empty or unknown = Yes. */
    public static function needs(string $reason): array
    {
        $f = $reason === '' ? [] : (json_decode((string) DB::connection('hris')->table('master_records')->where('collection', '/__terminasi')->where('record_key', $reason)->value('data'), true) ?: []);

        return ['clearance' => ($f['perlu_clearance'] ?? '') !== 'No', 'interview' => ($f['perlu_interview'] ?? '') !== 'No'];
    }

    /** one choice per line (or separated by ;) */
    public static function choices(string $text): array
    {
        return array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n;]+/', $text)), fn ($x) => $x !== '')));
    }

    public static function json(array $v): string
    {
        return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function add(string $collection, string $key, array $data, object $e, object $user): void
    {
        DB::connection('hris')->table('module_records')->insert($this->store->columns($collection, $key, $data) + ['collection' => $collection, 'record_key' => $key,
            'employee_id' => $e->id, 'company_code' => $e->company_code, 'location_code' => $e->physical_location_code, 'department_code' => $e->department_code,
            'job_level_code' => $e->job_level_code, 'status' => 'Open', 'created_at' => HrisTime::now(), 'created_by' => $user->id]);
    }
}
