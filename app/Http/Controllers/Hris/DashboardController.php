<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\EmployeeScope;
use App\Services\Hris\HrisTime;
use App\Services\Hris\Payroll\PayrollService;
use App\Services\Hris\Payroll\Q;
use App\Services\Hris\PolicyService;
use App\Services\Hris\SalaryVault;
use App\Services\Hris\SchemaService;
use App\Services\Hris\SessionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Home: totals only, never names or amounts of one person. Each part is only given when the user may open its menu,
 * and only for employees in the data scope of the user (as the Home of port 3100).
 */
class DashboardController extends HrisController
{
    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private EmployeeScope $scope, private SchemaService $schema,
        private PayrollService $payroll, private PolicyService $policies, private SalaryVault $vault)
    {
        parent::__construct($sessions, $audit, $access);
    }

    public function __invoke(Request $request)
    {
        $me = $this->user($request);
        $can = fn (string $menu) => $this->access->canOpen($me, $this->schema->menus($menu)['open']);
        $today = HrisTime::today();
        $year = substr($today, 0, 4);
        $out = ['today' => $today];

        // to do: records waiting for approval or posting, per transaction type
        $todo = [];
        $types = array_keys(config('hris_transactions'));
        $types[] = config('hris_new_employee.type');
        foreach ($this->scope->transactions($me)->whereIn('transactions.type', $types)->whereIn('transactions.status', ['Open', 'Approved'])->where('transactions.is_historical', false)
            ->groupBy('transactions.type', 'transactions.status')->selectRaw('transactions.type, transactions.status, COUNT(*) n')->get() as $r) {
            $menus = $r->type === config('hris_new_employee.type') ? $this->schema->menus($r->type)['open'] : ($this->schema->transaction($r->type)['menus']['open'] ?? [$r->type]);
            if ($this->access->canOpen($me, $menus)) {
                $todo[$r->type][$r->status] = (int) $r->n;
            }
        }
        $out['todo'] = (object) $todo;

        if ($can(config('hris_employee.menu'))) {
            $all = $this->scope->employees($me)->get(['employees.company_code', 'employees.department_code', 'employees.employee_type_code', 'employees.gender', 'employees.birth_date',
                'employees.join_date', 'employees.resign_date', 'employees.employment_status', 'employees.contract_end', 'employees.termination_code']);
            $active = $all->where('employment_status', 'Active');
            $age = fn ($e, string $on) => $e->birth_date ? (int) ((strtotime($on) - strtotime($e->birth_date)) / 31557600) : null;
            $count = fn ($rows, callable $key) => collect($rows)->groupBy($key)->map->count()->sortDesc()->all();
            $retire = (int) ($this->policies->value('trm', 'retire_age') ?: 56);
            $in90 = date('Y-m-d', strtotime($today.' +90 days'));
            $months = [];
            for ($i = 11; $i >= 0; $i--) {
                $m = date('Y-m', strtotime(substr($today, 0, 7).'-01 -'.$i.' months'));
                $months[$m] = ['hired' => $all->filter(fn ($e) => str_starts_with((string) $e->join_date, $m))->count(), 'left' => $all->filter(fn ($e) => str_starts_with((string) $e->resign_date, $m))->count()];
            }
            $out['people'] = [
                'active' => $active->count(), 'total' => $all->count(),
                'hired' => $all->filter(fn ($e) => str_starts_with((string) $e->join_date, $year))->count(),
                'left' => $all->filter(fn ($e) => str_starts_with((string) $e->resign_date, $year))->count(),
                'company' => $count($active, fn ($e) => (string) $e->company_code),
                'department' => $count($active, fn ($e) => (string) $e->department_code),
                'type' => $count($active, fn ($e) => (string) $e->employee_type_code),
                'gender' => $count($active, fn ($e) => (string) ($e->gender ?: '-')),
                'age' => $count($active, function ($e) use ($age, $today) {
                    $a = $age($e, $today);

                    return $a === null ? '-' : ($a < 25 ? '< 25' : ($a < 35 ? '25-34' : ($a < 45 ? '35-44' : ($a < 55 ? '45-54' : '55+'))));
                }),
                'service' => $count($active, function ($e) use ($today) {
                    $t = (strtotime($today) - strtotime((string) $e->join_date)) / 31557600;

                    return $t < 1 ? '< 1 year' : ($t < 3 ? '1-3 years' : ($t < 5 ? '3-5 years' : ($t < 10 ? '5-10 years' : '10+ years')));
                }),
                'months' => $months,
                'reasons' => $count($all->filter(fn ($e) => str_starts_with((string) $e->resign_date, $year)), fn ($e) => (string) ($e->termination_code ?: '-')),
                'contracts' => $active->filter(fn ($e) => $e->contract_end && $e->contract_end >= $today && $e->contract_end <= $in90)->count(),
                'retire' => $active->filter(fn ($e) => ($a = $age($e, date('Y-m-d', strtotime($today.' +365 days')))) !== null && $a >= $retire && $age($e, $today) < $retire)->count(),
            ];
        }

        if ($can('/payroll_process')) {
            $runs = $this->db()->table('payroll_runs')->where('type', 'Salary')->orderByDesc('period')->limit(6)->get(['id', 'period']);
            $ids = $this->scope->employees($me)->pluck('employees.id')->flip();
            $trend = [];
            foreach ($runs->reverse() as $run) {
                $sum = Q::n(0);
                foreach ($this->grossOfRun($run->id) as $employee => $gross) {
                    if (isset($ids[$employee])) {
                        $sum = Q::add($sum, $gross);
                    }
                }
                $trend[$run->period] = Q::text(Q::round($sum));
            }
            $out['payroll'] = (object) $trend;
        }

        if ($can('/trn_pelanggaran')) {
            $out['warnings'] = (object) $this->scope->transactions($me)->where('transactions.type', '/trn_pelanggaran')->where('transactions.status', 'Posted')
                ->where(fn ($q) => $q->whereNull('transactions.effective_to')->orWhere('transactions.effective_to', '>=', $today))
                ->where(fn ($q) => $q->whereNull('transactions.effective_date')->orWhere('transactions.effective_date', '<=', $today))
                ->groupBy('transactions.reason_code')->selectRaw('transactions.reason_code k, COUNT(*) n')->pluck('n', 'k')->all();
        }

        return $this->ok($out);
    }

    /**
     * The gross pay per employee of the posted results of a run. It is kept sealed with the salary key until a posted result
     * of the run changes, so the Home opens one value instead of one per employee at every login (load test 03-12-2026).
     */
    private function grossOfRun(int $run): array
    {
        $q = $this->db()->table('payroll_results')->where('run_id', $run)->where('status', 'Posted');
        $mark = (array) (clone $q)->selectRaw('COUNT(*) n, MAX(id) i, MAX(updated_at) u, SUM(version) v')->first();
        $key = 'hris-home-gross|'.$run.'|'.md5(json_encode($mark));
        $purpose = 'home.gross|'.$run;
        $sealed = Cache::get($key);
        try {
            $open = is_string($sealed) ? $this->vault->open($purpose, $sealed) : null;
        } catch (\Throwable) {
            $open = null;
        }
        if ($open !== null) {
            return json_decode($open, true, 4, JSON_THROW_ON_ERROR);
        }
        $gross = [];
        foreach ($q->get(['employee_id', 'totals_encrypted']) as $r) {
            $gross[$r->employee_id] = (string) ($this->payroll->totals($r)['gross'] ?? 0);
        }
        Cache::put($key, $this->vault->seal($purpose, json_encode($gross)), now()->addDays(40));

        return $gross;
    }
}
