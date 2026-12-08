<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\EmployeeScope;
use App\Services\Hris\HrisTime;
use App\Services\Hris\LaborCost;
use App\Services\Hris\SchemaService;
use App\Services\Hris\SalaryVault;
use App\Services\Hris\SessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Labor Costing (the user, 04-12-2026): the setup (GL accounts, cost centers, the GL account of each salary item, the split
 * of employees over cost centers) and, per month, the labor cost report and the payroll journal. See LaborCost.
 * Lists are paged on the server.
 */
class LaborCostController extends HrisController
{
    public const SETUP = '/labor_cost_setup';

    public const REPORT = '/labor_cost_report';

    private const PERIOD = ['required', 'regex:/^(19|20)\d{2}-(0[1-9]|1[0-2])$/'];

    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private EmployeeScope $scope, private SchemaService $schema,
        private LaborCost $labor, private SalaryVault $vault)
    {
        parent::__construct($sessions, $audit, $access);
    }

    /* ---------- setup ---------- */

    public function setup(Request $request)
    {
        $this->may($request, self::SETUP);
        $items = $this->labor->items();
        $system = ['I56' => ['JKK & JKM (company)', 'Income'], 'I59' => ['BPJS Kesehatan (company)', 'Income'], 'I60' => ['JP (company)', 'Employer'], 'I62' => ['JHT (company)', 'Employer'],
            'D03' => ['JHT (employee)', 'Deduction'], 'D05' => ['JKK & JKM (company)', 'Deduction'], 'D06' => ['BPJS Kesehatan (employee)', 'Deduction'], 'D07' => ['BPJS Kesehatan (company)', 'Deduction'],
            'D08' => ['JP (employee)', 'Deduction'], 'D04' => ['PPh 21', 'Tax'], LaborCost::NET => ['Net pay', 'Net']];
        $list = [];
        foreach ($items as $k => $x) {
            $list[] = ['code' => $k, 'name' => $x['name'], 'kind' => $x['iod'] ?: 'Income', 'group' => $x['group']];
        }
        foreach ($system as $k => [$n, $kind]) {
            if (! isset($items[$k])) {
                $list[] = ['code' => $k, 'name' => $n, 'kind' => $kind, 'group' => ''];
            }
        }
        $db = $this->db();

        return $this->ok([
            'accounts' => $db->table('gl_accounts')->orderBy('code')->get(['id', 'code', 'name', 'type', 'status', 'version']),
            'cost_centers' => $db->table('cost_centers')->orderBy('code')->get(['id', 'code', 'name', 'company_code', 'status', 'version']),
            'mappings' => $db->table('gl_mappings')->where('status', 'Active')->orderBy('item_code')->orderBy('employee_type_code')
                ->get(['item_code', 'employee_type_code', 'debit_account', 'credit_account', 'in_journal'])->map(fn ($m) => (array) $m + ['in_journal' => (bool) $m->in_journal]),
            'items' => $list,
        ]);
    }

    public function saveAccount(Request $request, ?string $id = null)
    {
        $v = $request->validate(['code' => [$id ? 'prohibited' : 'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'], 'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Expense,Liability,Receivable,Bank,Other'], 'status' => ['nullable', 'in:Active,Inactive'], 'version' => [$id ? 'required' : 'nullable', 'integer']]);

        return $this->saveMaster($request, 'gl_accounts', 'GL Account', $id, $v, ['name' => $v['name'], 'type' => $v['type']]);
    }

    public function saveCostCenter(Request $request, ?string $id = null)
    {
        $v = $request->validate(['code' => [$id ? 'prohibited' : 'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/'], 'name' => ['required', 'string', 'max:255'],
            'company_code' => ['nullable', 'string', 'max:50'], 'status' => ['nullable', 'in:Active,Inactive'], 'version' => [$id ? 'required' : 'nullable', 'integer']]);

        return $this->saveMaster($request, 'cost_centers', 'Cost Center', $id, $v, ['name' => $v['name'], 'company_code' => ($v['company_code'] ?? '') ?: null]);
    }

    /** A GL Account or Cost Center that was never used is deleted (the user, 05-12-2026); a used one is made Inactive. */
    public function deleteAccount(Request $request, string $id)
    {
        return $this->deleteMaster($request, 'gl_accounts', 'GL Account', (int) $id, fn (string $code) => $this->db()->table('gl_mappings')
            ->where(fn ($q) => $q->where('debit_account', $code)->orWhere('credit_account', $code))->exists() ? 'the GL mapping of a salary item' : null);
    }

    public function deleteCostCenter(Request $request, string $id)
    {
        return $this->deleteMaster($request, 'cost_centers', 'Cost Center', (int) $id, function (string $code) {
            $db = $this->db();
            $json = fn ($q) => $q->whereRaw("JSON_SEARCH(`lines`, 'one', ?) IS NOT NULL", [addcslashes($code, '%_\\')])->exists();

            return match (true) {
                $db->table('employees')->where('cost_center_code', $code)->exists() => 'employee data',
                $db->table('payroll_results')->where('cost_center_code', $code)->exists() => 'a payroll',
                $json($db->table('cost_allocations')) => 'a cost allocation',
                default => null,
            };
        });
    }

    private function deleteMaster(Request $request, string $table, string $what, int $id, callable $used)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $this->may($request, self::SETUP, 'Delete');
        $me = $this->user($request);

        return $this->ok($this->atomic(function () use ($table, $what, $id, $v, $used, $me) {
            $row = $this->db()->table($table)->where('id', $id)->lockForUpdate()->first() ?? throw new HrisStop(404, 'NOT_FOUND', "This $what is not found.");
            if ((int) $row->version !== (int) $v['version']) {
                throw new HrisStop(409, 'CHANGED', 'Someone else changed this record. Reload it and try again.');
            }
            if ($where = $used((string) $row->code)) {
                throw new HrisStop(409, 'USED', "This $what is already used ($where), so it cannot be deleted. Make it Inactive instead.");
            }
            $this->db()->table($table)->where('id', $id)->delete();
            $this->audit->add(['action' => 'Delete', 'route' => self::SETUP, 'record' => "$what {$row->code}", 'detail' => (string) $row->name], $me);

            return ['id' => $id, 'status' => 'Deleted'];
        }));
    }

    private function saveMaster(Request $request, string $table, string $what, ?string $id, array $v, array $values)
    {
        $this->may($request, self::SETUP, $id ? 'Edit' : 'Add');
        $me = $this->user($request);
        $values['status'] = $v['status'] ?? 'Active';
        $new = $id === null;

        return $this->ok($this->atomic(function () use ($table, $what, $id, $v, $values, $me, $new) {
            if ($id) {
                $row = $this->db()->table($table)->where('id', (int) $id)->lockForUpdate()->first() ?? throw new HrisStop(404, 'NOT_FOUND', "This $what is not found.");
                $this->saveVersion($table, $row->id, (int) $v['version'], $values, $me);
                $code = $row->code;
            } else {
                $code = $v['code'];
                $id = $this->db()->table($table)->insertGetId($values + ['code' => $code, 'created_at' => HrisTime::now(), 'created_by' => $me->id]);
            }
            $this->audit->add(['action' => $new ? 'Add' : 'Edit', 'route' => self::SETUP, 'record' => "$what $code", 'detail' => $values['name'].' ('.$values['status'].')'], $me);

            return $this->db()->table($table)->where('id', (int) $id)->first();
        }), $new ? 201 : 200);
    }

    /** The GL accounts of the salary items; a row with no account and in the journal is removed (Inactive). */
    public function saveMappings(Request $request)
    {
        $v = $request->validate(['rows' => ['required', 'array', 'min:1', 'max:2000'], 'rows.*.item_code' => ['required', 'string', 'max:50'],
            'rows.*.employee_type_code' => ['nullable', 'string', 'max:50'], 'rows.*.debit_account' => ['nullable', 'string', 'max:50'], 'rows.*.credit_account' => ['nullable', 'string', 'max:50'],
            'rows.*.in_journal' => ['required', 'boolean']]);
        $this->may($request, self::SETUP, 'Edit');
        $me = $this->user($request);
        $accounts = $this->db()->table('gl_accounts')->where('status', 'Active')->pluck('code')->flip()->all();
        $errors = [];
        foreach ($v['rows'] as $i => $r) {
            foreach (['debit_account', 'credit_account'] as $k) {
                if (($r[$k] ?? '') !== '' && ! isset($accounts[$r[$k]])) {
                    $errors[] = 'Row '.($i + 1).' ('.$r['item_code'].'): GL account '.$r[$k].' is not an active GL account.';
                }
            }
        }
        if ($errors) {
            throw new HrisStop(422, 'INVALID', implode(' ', array_slice($errors, 0, 20)));
        }

        return $this->ok($this->atomic(function () use ($v, $me) {
            $n = 0;
            foreach ($v['rows'] as $r) {
                $key = ['item_code' => $r['item_code'], 'employee_type_code' => (string) ($r['employee_type_code'] ?? '')];
                $empty = ($r['debit_account'] ?? '') === '' && ($r['credit_account'] ?? '') === '' && $r['in_journal'];
                $values = ['debit_account' => ($r['debit_account'] ?? '') ?: null, 'credit_account' => ($r['credit_account'] ?? '') ?: null, 'in_journal' => $r['in_journal'],
                    'status' => $empty ? 'Inactive' : 'Active'];
                $old = $this->db()->table('gl_mappings')->where($key)->lockForUpdate()->first();
                if ($old) {
                    if ($old->debit_account === $values['debit_account'] && $old->credit_account === $values['credit_account'] && (bool) $old->in_journal === $values['in_journal'] && $old->status === $values['status']) {
                        continue;
                    }
                    $this->db()->table('gl_mappings')->where('id', $old->id)->update($values + ['version' => $old->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $me->id]);
                } elseif (! $empty) {
                    $this->db()->table('gl_mappings')->insert($key + $values + ['created_at' => HrisTime::now(), 'created_by' => $me->id]);
                } else {
                    continue;
                }
                $n++;
            }
            if ($n) {
                $this->audit->add(['action' => 'Edit', 'route' => self::SETUP, 'record' => 'GL Mapping', 'detail' => "$n salary item row(s) changed"], $me);
            }

            return ['changed' => $n];
        }));
    }

    /* ---------- cost center split of employees ---------- */

    /** Employees with their split on a date (default today), paged. */
    public function allocations(Request $request)
    {
        $v = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'search' => ['nullable', 'string', 'max:100'], 'filter' => ['nullable', 'in:with,without'],
            'page' => ['nullable', 'integer', 'between:1,100000'], 'limit' => ['nullable', 'integer', 'between:1,500']]);
        $this->may($request, self::SETUP);
        $date = $v['date'] ?? HrisTime::today();
        $q = $this->scope->employees($this->user($request))->where('employees.employment_status', 'Active');
        if (($v['search'] ?? '') !== '') {
            $like = '%'.addcslashes($v['search'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('employees.employee_no', 'like', $like)->orWhere('employees.full_name', 'like', $like));
        }
        if ($f = $v['filter'] ?? null) {
            $has = $this->db()->table('cost_allocations')->where('status', 'Active')->where('effective_from', '<=', $date)->select('employee_id');
            $f === 'with' ? $q->whereIn('employees.id', $has) : $q->whereNotIn('employees.id', $has);
        }
        $limit = (int) ($v['limit'] ?? 50);
        $total = (clone $q)->count();
        $rows = $q->orderBy('employees.employee_no')->offset(((int) ($v['page'] ?? 1) - 1) * $limit)->limit($limit)
            ->get(['employees.id', 'employees.employee_no', 'employees.full_name', 'employees.company_code', 'employees.department_code', 'employees.employee_type_code']);
        $ids = $rows->pluck('id')->all();
        $latest = [];
        foreach ($this->db()->table('cost_allocations')->whereIn('employee_id', $ids ?: [0])->where('status', 'Active')->where('effective_from', '<=', $date)
            ->orderBy('effective_from')->orderBy('id')->get(['id', 'employee_id', 'effective_from', 'lines', 'version']) as $a) {
            $latest[$a->employee_id] = $a;
        }
        $later = $this->db()->table('cost_allocations')->whereIn('employee_id', $ids ?: [0])->where('status', 'Active')->where('effective_from', '>', $date)
            ->selectRaw('employee_id, MIN(effective_from) d')->groupBy('employee_id')->pluck('d', 'employee_id');

        return $this->ok(['date' => $date, 'total' => $total, 'rows' => $rows->map(fn ($e) => [
            'employee_id' => $e->id, 'employee_no' => $e->employee_no, 'full_name' => $e->full_name, 'company_code' => $e->company_code, 'department_code' => $e->department_code,
            'employee_type_code' => $e->employee_type_code, 'allocation_id' => $latest[$e->id]->id ?? null, 'version' => $latest[$e->id]->version ?? null,
            'effective_from' => $latest[$e->id]->effective_from ?? null, 'lines' => isset($latest[$e->id]) ? json_decode($latest[$e->id]->lines, true) : [],
            'next_from' => $later[$e->id] ?? null])->all()]);
    }

    public function history(Request $request, string $employee)
    {
        $this->may($request, self::SETUP);
        $e = $this->scope->employees($this->user($request))->where('employees.id', (int) $employee)->first(['employees.id']) ?? throw new HrisStop(404, 'NOT_FOUND', 'This employee is not found.');

        return $this->ok($this->db()->table('cost_allocations')->where('employee_id', $e->id)->orderByDesc('effective_from')->orderByDesc('id')
            ->get(['id', 'effective_from', 'lines', 'status', 'version', 'created_at', 'updated_at'])->map(fn ($a) => ['lines' => json_decode($a->lines, true)] + (array) $a)->all());
    }

    /** One split, or many from an upload: rows of employee_no, effective_from, cost_center, percent. All are saved, or none. */
    public function saveAllocations(Request $request)
    {
        $v = $request->validate(['rows' => ['required', 'array', 'min:1', 'max:30000'], 'rows.*.employee_no' => ['required', 'string', 'max:30'],
            'rows.*.effective_from' => ['required', 'date_format:Y-m-d'], 'rows.*.cost_center' => ['required', 'string', 'max:50'], 'rows.*.percent' => ['required', 'numeric', 'gt:0', 'max:100']]);
        $this->may($request, self::SETUP, 'Add');
        $me = $this->user($request);
        $ccs = $this->db()->table('cost_centers')->where('status', 'Active')->pluck('code')->flip()->all();
        $nos = array_values(array_unique(array_column($v['rows'], 'employee_no')));
        $emps = [];
        foreach (array_chunk($nos, 1000) as $part) {
            $emps += $this->scope->employees($me)->whereIn('employees.employee_no', $part)->pluck('employees.id', 'employees.employee_no')->all();
        }
        $errors = [];
        $groups = [];
        foreach ($v['rows'] as $i => $r) {
            $n = 'Row '.($i + 1).': ';
            if (! isset($emps[$r['employee_no']])) {
                $errors[] = $n.'employee '.$r['employee_no'].' is not found or not in your access.';
            }
            if (! isset($ccs[$r['cost_center']])) {
                $errors[] = $n.'cost center '.$r['cost_center'].' is not an active cost center.';
            }
            $k = $r['employee_no'].'|'.$r['effective_from'];
            if (isset($groups[$k]['lines'][$r['cost_center']])) {
                $errors[] = $n.'cost center '.$r['cost_center'].' is twice for '.$r['employee_no'].' on '.$r['effective_from'].'.';
            }
            $groups[$k]['lines'][$r['cost_center']] = round((float) $r['percent'], 2);
        }
        foreach ($groups as $k => $g) {
            if (abs(array_sum($g['lines']) - 100) > 0.001) {
                [$no, $d] = explode('|', $k);
                $errors[] = "$no on $d: the percents make ".rtrim(rtrim(number_format(array_sum($g['lines']), 2, '.', ''), '0'), '.').', not 100.';
            }
        }
        if ($errors) {
            throw new HrisStop(422, 'INVALID', implode(' ', array_slice($errors, 0, 30)).(count($errors) > 30 ? ' And '.(count($errors) - 30).' more.' : ''));
        }

        return $this->ok($this->atomic(function () use ($groups, $emps, $me) {
            $n = ['added' => 0, 'replaced' => 0];
            foreach ($groups as $k => $g) {
                [$no, $d] = explode('|', $k);
                $lines = json_encode(array_map(fn ($cc, $p) => ['cost_center' => (string) $cc, 'percent' => $p], array_keys($g['lines']), array_values($g['lines'])));
                $old = $this->db()->table('cost_allocations')->where('employee_id', $emps[$no])->where('effective_from', $d)->where('status', 'Active')->lockForUpdate()->first();
                if ($old) {
                    $this->db()->table('cost_allocations')->where('id', $old->id)->update(['lines' => $lines, 'version' => $old->version + 1, 'updated_at' => HrisTime::now(), 'updated_by' => $me->id]);
                    $n['replaced']++;
                } else {
                    $this->db()->table('cost_allocations')->insert(['employee_id' => $emps[$no], 'effective_from' => $d, 'lines' => $lines, 'created_at' => HrisTime::now(), 'created_by' => $me->id]);
                    $n['added']++;
                }
            }
            $this->audit->add(['action' => 'Add', 'route' => self::SETUP, 'record' => 'Cost Center Allocation',
                'detail' => $n['added'].' added, '.$n['replaced'].' replaced'.(count($groups) === 1 ? ' ('.array_key_first($groups).')' : '')], $me);

            return $n;
        }));
    }

    public function cancelAllocation(Request $request, string $id)
    {
        $v = $request->validate(['version' => ['required', 'integer']]);
        $this->may($request, self::SETUP, 'Edit');
        $me = $this->user($request);

        return $this->ok($this->atomic(function () use ($id, $v, $me) {
            $a = $this->db()->table('cost_allocations')->where('id', (int) $id)->where('status', 'Active')->lockForUpdate()->first() ?? throw new HrisStop(404, 'NOT_FOUND', 'This allocation is not found.');
            $no = $this->scope->employees($me)->where('employees.id', $a->employee_id)->value('employees.employee_no') ?? throw new HrisStop(404, 'NOT_FOUND', 'This allocation is not found.');
            $this->saveVersion('cost_allocations', $a->id, (int) $v['version'], ['status' => 'Canceled'], $me);
            $this->audit->add(['action' => 'Cancel', 'route' => self::SETUP, 'record' => 'Cost Center Allocation', 'detail' => "$no from $a->effective_from"], $me);

            return ['id' => $a->id, 'status' => 'Canceled'];
        }));
    }

    /* ---------- report and journal ---------- */

    private function filters(Request $request, array $more = []): array
    {
        $v = $request->validate($more + ['period' => self::PERIOD, 'type' => ['nullable', 'in:Salary,THR,All'], 'draft' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'between:1,100000'], 'limit' => ['nullable', 'integer', 'between:1,5000']]);
        $this->may($request, self::REPORT);
        $v['types'] = ($v['type'] ?? 'All') === 'All' ? ['Salary', 'THR'] : [$v['type']];
        $v['draft'] = (bool) ($v['draft'] ?? false);

        return $v;
    }

    private function names(): array
    {
        $n = fn ($c) => $this->db()->table('master_records')->where('collection', $c)->pluck('name', 'record_key')->all();

        return ['cost_center' => $this->db()->table('cost_centers')->pluck('name', 'code')->all(), 'department' => $n('/department'), 'company' => $n('/perusahaan'), 'location' => $n('/lokasi')];
    }

    /** The key of a result in a grouping other than cost center. */
    private static function groupKey(object $r, string $group): string
    {
        return (string) match ($group) { 'company' => $r->company_code, 'department' => $r->department_code, 'location' => $r->physical_location_code };
    }

    private function page(array $rows, array $v): array
    {
        $limit = (int) ($v['limit'] ?? 50);

        return array_slice($rows, ((int) ($v['page'] ?? 1) - 1) * $limit, $limit);
    }

    /** Labor cost by cost center (or company, department, location), paged; see reportAll. */
    public function report(Request $request)
    {
        $v = $this->filters($request, ['group' => ['nullable', 'in:cost_center,company,department,location']]);

        return $this->pagedLabor($request, 'report', $v, fn () => $this->reportAll($request, $v));
    }

    /** The employees of one row of the report, paged; see employeesAll. */
    public function employees(Request $request)
    {
        $v = $this->filters($request, ['group' => ['nullable', 'in:cost_center,company,department,location'], 'code' => ['present', 'nullable', 'string', 'max:50'],
            'source' => ['nullable', 'in:Allocation,Department'], 'search' => ['nullable', 'string', 'max:100']]);

        return $this->pagedLabor($request, 'employees', $v, fn () => $this->employeesAll($request, $v));
    }

    /** The payroll journal of a month, paged; see journalAll. */
    public function journal(Request $request)
    {
        $v = $this->filters($request);

        return $this->pagedLabor($request, 'journal', $v, fn () => $this->journalAll($request, $v));
    }

    /**
     * The whole answer is worked out once and kept sealed with the salary key for 10 minutes, so the next pages and the
     * export do not read every payroll result again (10,000 employees). Any change of the results, the setup, the employees
     * or the access of the user gives another key.
     */
    // named apart from HrisController::paged(), which is protected: the same name was a fatal error on every request (QA, 08-12-2026)
    private function pagedLabor(Request $request, string $what, array $v, callable $make)
    {
        $me = $this->user($request);
        $db = $this->db();
        $runs = $db->table('payroll_runs')->where('period', $v['period'])->whereIn('type', $v['types'])->orderBy('id')->get(['id', 'status', 'version'])->all();
        $mark = fn ($t) => (array) $db->table($t)->selectRaw('COUNT(*) n, MAX(id) i, MAX(updated_at) u')->first();
        $state = [$me->id, $me->group_id ?? null, $runs, (array) $db->table('payroll_results')->whereIn('run_id', array_column($runs, 'id') ?: [0])
            ->selectRaw('COUNT(*) n, MAX(id) i, MAX(updated_at) u, SUM(version) v')->first(), $mark('employees'), $mark('access_groups'), $mark('gl_accounts'),
            $mark('cost_centers'), $mark('gl_mappings'), $mark('cost_allocations'), $mark('master_records'), array_diff_key($v, ['page' => 1, 'limit' => 1])];
        $key = 'hris-labor|'.$what.'|'.md5(json_encode($state));
        $purpose = 'labor.cost|'.$me->id;
        $sealed = Cache::get($key);
        try {
            $data = is_string($sealed) ? json_decode((string) $this->vault->open($purpose, $sealed), true) : null;
        } catch (\Throwable) {
            $data = null;
        }
        if (! is_array($data)) {
            $data = $make();
            Cache::put($key, $this->vault->seal($purpose, json_encode($data)), now()->addMinutes(10));
        }
        $data['rows'] = $this->page($data['rows'], $v);

        return $this->ok($data);
    }

    /** Labor cost by cost center (or company, department, location): one column per salary item group and company BPJS. */
    private function reportAll(Request $request, array $v): array
    {
        $group = $v['group'] ?? 'cost_center';
        $items = $this->labor->items();
        $sum = [];
        $people = [];
        $info = $this->labor->walk($this->user($request), $v['period'], $v['types'], $v['draft'], function ($r, $lines, $split) use ($items, $group, &$sum, &$people) {
            $percents = array_column($split, 1);
            foreach ($lines as [$item, $kind, $c]) {
                $col = LaborCost::column($items, $item, $kind);
                if ($col === null || $c === 0) {
                    continue;
                }
                if ($group === 'cost_center') {
                    foreach (LaborCost::share($c, $percents) as $i => $part) {
                        $k = $split[$i][0]."\t".$split[$i][2];
                        $sum[$k][$col] = ($sum[$k][$col] ?? 0) + $part;
                    }
                } else {
                    $k = self::groupKey($r, $group)."\t";
                    $sum[$k][$col] = ($sum[$k][$col] ?? 0) + $c;
                }
            }
            foreach ($group === 'cost_center' ? array_map(fn ($s) => $s[0]."\t".$s[2], $split) : [self::groupKey($r, $group)."\t"] as $k) {
                $people[$k][$r->employee_id] = true;
            }
        });
        $names = $this->names()[$group];
        $dept = $this->names()['department'];
        $cols = [];
        foreach ($sum as $x) {
            $cols += array_fill_keys(array_keys($x), true);
        }
        $cols = array_keys($cols);
        usort($cols, fn ($a, $b) => ($a === LaborCost::BPJS_COLUMN) <=> ($b === LaborCost::BPJS_COLUMN) ?: strcmp($a, $b));
        $rows = [];
        $total = [];
        foreach ($sum as $k => $x) {
            [$code, $source] = explode("\t", $k);
            $rows[] = ['code' => $code, 'name' => $source === 'Department' ? ($dept[$code] ?? '') : ($names[$code] ?? ''), 'source' => $source ?: null, 'employees' => count($people[$k] ?? []),
                'values' => array_map(fn ($c) => LaborCost::money($x[$c] ?? 0), array_combine($cols, $cols)), 'total' => LaborCost::money(array_sum($x))];
            foreach ($x as $c => $a) {
                $total[$c] = ($total[$c] ?? 0) + $a;
            }
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['source'], (string) $b['source']) ?: strcmp($a['code'], $b['code']));

        return (['period' => $v['period'], 'group' => $group, 'runs' => $info['runs'], 'results' => $info['results'], 'columns' => $cols, 'count' => count($rows),
            'rows' => $rows, 'total' => ['values' => array_map(fn ($c) => LaborCost::money($total[$c] ?? 0), array_combine($cols, $cols)), 'total' => LaborCost::money(array_sum($total))]]);
    }

    /** The employees of one row of the report, with their share, paged. */
    private function employeesAll(Request $request, array $v): array
    {
        $group = $v['group'] ?? 'cost_center';
        $code = (string) ($v['code'] ?? '');
        $items = $this->labor->items();
        $like = mb_strtolower((string) ($v['search'] ?? ''));
        $out = [];
        $this->labor->walk($this->user($request), $v['period'], $v['types'], $v['draft'], function ($r, $lines, $split) use ($items, $group, $code, $v, $like, &$out) {
            if ($like !== '' && ! str_contains(mb_strtolower($r->employee_no.' '.$r->full_name), $like)) {
                return;
            }
            if ($group === 'cost_center') {
                $i = null;
                foreach ($split as $j => $s) {
                    if ($s[0] === $code && (($v['source'] ?? null) === null || $s[2] === $v['source'])) {
                        $i = $j;
                    }
                }
                if ($i === null) {
                    return;
                }
            } elseif (self::groupKey($r, $group) !== $code) {
                return;
            }
            $percents = array_column($split, 1);
            $cost = 0;
            $bpjs = 0;
            foreach ($lines as [$item, $kind, $c]) {
                $col = LaborCost::column($items, $item, $kind);
                if ($col === null) {
                    continue;
                }
                $part = $group === 'cost_center' ? LaborCost::share($c, $percents)[$i] : $c;
                $cost += $part;
                $bpjs += $col === LaborCost::BPJS_COLUMN ? $part : 0;
            }
            $k = $r->employee_id;
            $o = $out[$k] ?? ['employee_no' => $r->employee_no, 'full_name' => $r->full_name, 'department_code' => $r->department_code, 'employee_type_code' => $r->employee_type_code,
                'percent' => $group === 'cost_center' ? $split[$i][1] : 100, 'status' => $r->status, 'salary' => 0, 'bpjs' => 0, 'total' => 0];
            $o['salary'] += $cost - $bpjs;
            $o['bpjs'] += $bpjs;
            $o['total'] += $cost;
            $out[$k] = $o;
        });
        $rows = array_values($out);
        usort($rows, fn ($a, $b) => strcmp($a['employee_no'], $b['employee_no']));

        return ['count' => count($rows), 'rows' => array_map(fn ($o) => array_merge($o, ['salary' => LaborCost::money($o['salary']), 'bpjs' => LaborCost::money($o['bpjs']),
            'total' => LaborCost::money($o['total'])]), $rows)];
    }

    /** The payroll journal of a month: account and cost center with debit and credit; unmapped items are listed. */
    private function journalAll(Request $request, array $v): array
    {
        $map = $this->labor->mappings();
        $sum = [];
        $missing = [];
        $info = $this->labor->walk($this->user($request), $v['period'], $v['types'], $v['draft'], function ($r, $lines, $split) use ($map, &$sum, &$missing) {
            foreach (LaborCost::journal($r, $lines, $split, $map) as [$acct, $cc, $d, $c, $item]) {
                $k = $acct."\t".$cc;
                $sum[$k] ??= [0, 0];
                $sum[$k][0] += $d;
                $sum[$k][1] += $c;
                if ($acct === '') {
                    $missing[$item] ??= [0, 0];
                    $missing[$item][0] += $d;
                    $missing[$item][1] += $c;
                }
            }
        });
        $accounts = $this->db()->table('gl_accounts')->get(['code', 'name', 'type'])->keyBy('code');
        $ccNames = $this->names()['cost_center'] + $this->names()['department'];
        $rows = [];
        foreach ($sum as $k => [$d, $c]) {
            [$acct, $cc] = explode("\t", $k);
            // a debit and a credit on the same account and cost center are shown as one net amount
            $net = $d - $c;
            if ($net === 0) {
                continue;
            }
            $rows[] = ['account' => $acct, 'account_name' => $acct === '' ? 'Not mapped' : ($accounts[$acct]->name ?? ''), 'account_type' => $accounts[$acct]->type ?? null,
                'cost_center' => $cc, 'cost_center_name' => $cc === '' ? '' : ($ccNames[$cc] ?? ''), 'debit' => LaborCost::money(max($net, 0)), 'credit' => LaborCost::money(max(-$net, 0)), '_d' => $net];
        }
        usort($rows, fn ($a, $b) => ($b['_d'] > 0) <=> ($a['_d'] > 0) ?: strcmp($a['account'], $b['account']) ?: strcmp($a['cost_center'], $b['cost_center']));
        $debit = array_sum(array_map(fn ($r) => max($r['_d'], 0), $rows));
        $credit = array_sum(array_map(fn ($r) => max(-$r['_d'], 0), $rows));
        $rows = array_map(fn ($r) => array_diff_key($r, ['_d' => 1]), $rows);
        $setup = $this->labor->items();

        return (['period' => $v['period'], 'runs' => $info['runs'], 'results' => $info['results'], 'count' => count($rows), 'rows' => $rows,
            'debit' => LaborCost::money($debit), 'credit' => LaborCost::money($credit), 'balanced' => $debit === $credit,
            'unmapped' => array_map(fn ($i, $x) => ['item' => $i, 'name' => $i === 'DIFF' ? 'Difference of items left out of the journal' : ($i === LaborCost::NET ? 'Net pay' : ($setup[$i]['name'] ?? '')),
                'debit' => LaborCost::money($x[0]), 'credit' => LaborCost::money($x[1])], array_keys($missing), array_values($missing))]);
    }

    private function may(Request $request, string $menu, ?string $button = null): void
    {
        $m = $this->schema->menus($menu);
        $this->allow($request, $menu, $m[$button === null ? 'open' : 'edit'], $button);
    }
}
