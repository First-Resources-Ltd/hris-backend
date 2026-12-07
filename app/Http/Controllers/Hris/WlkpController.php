<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\EmployeeScope;
use App\Services\Hris\HrisTime;
use App\Services\Hris\SchemaService;
use App\Services\Hris\SessionService;
use Illuminate\Http\Request;

/**
 * WLKP (Wajib Lapor Ketenagakerjaan Perusahaan) for Disnaker (the user, 04-12-2026): the people employed on a date per company and
 * work location, counted men and women by employment status (PKWT / PKWTT), citizenship (WNI / WNA), highest education and age.
 * The data is what HRIS already keeps; the report is typed into wajiblapor.kemnaker.go.id by HR.
 */
class WlkpController extends HrisController
{
    private const MENU = '/wlkp_report';

    private const AGES = [[0, 17, '< 18'], [18, 24, '18 - 24'], [25, 34, '25 - 34'], [35, 44, '35 - 44'], [45, 54, '45 - 54'], [55, 200, '55 +']];

    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private EmployeeScope $scope, private SchemaService $schema)
    {
        parent::__construct($sessions, $audit, $access);
    }

    public function index(Request $request)
    {
        $v = $request->validate(['date' => ['nullable', 'date_format:Y-m-d'], 'company_code' => ['nullable', 'string', 'max:50']]);
        $m = $this->schema->menus(self::MENU);
        $this->allow($request, self::MENU, $m['open']);
        $date = $v['date'] ?? HrisTime::today();
        $people = $this->scope->employees($this->user($request))->where('employees.join_date', '<=', $date)
            ->where(fn ($q) => $q->whereNull('employees.resign_date')->orWhere('employees.resign_date', '>=', $date))
            ->when($v['company_code'] ?? null, fn ($q, $c) => $q->where('employees.company_code', $c))
            ->get(['employees.id', 'employees.company_code', 'employees.physical_location_code', 'employees.gender', 'employees.birth_date',
                'employees.is_foreign_worker', 'employees.contract_end']);
        $education = $this->db()->table('employee_details')->where('section', 'education')->where('is_active', true)->whereIn('employee_id', $people->pluck('id'))
            ->get(['employee_id', 'type_code', 'data'])->filter(fn ($d) => (json_decode((string) $d->data, true)['terakhir'] ?? '') === 'Yes')->pluck('type_code', 'employee_id');
        $out = [];
        foreach ($people as $e) {
            $age = $e->birth_date ? (int) (new \DateTimeImmutable($e->birth_date))->diff(new \DateTimeImmutable($date))->y : null;
            $band = $age === null ? 'Not filled' : collect(self::AGES)->first(fn ($a) => $age >= $a[0] && $age <= $a[1])[2];
            $items = [
                ['Employment status', $e->contract_end !== null && $e->contract_end >= $date ? 'PKWT (contract)' : 'PKWTT (permanent)'],
                ['Citizenship', $e->is_foreign_worker ? 'WNA (foreign)' : 'WNI'],
                ['Highest education', (string) ($education[$e->id] ?? 'Not filled')],
                ['Age', $band],
            ];
            foreach ($items as [$table, $item]) {
                $k = implode('|', [$e->company_code, $e->physical_location_code, $table, $item]);
                $out[$k] ??= ['company_code' => $e->company_code, 'location_code' => $e->physical_location_code, 'table' => $table, 'item' => $item, 'male' => 0, 'female' => 0, 'not_filled' => 0, 'total' => 0];
                $out[$k][match ($e->gender) { 'Male' => 'male', 'Female' => 'female', default => 'not_filled' }]++;
                $out[$k]['total']++;
            }
        }
        $order = ['Employment status' => 1, 'Citizenship' => 2, 'Highest education' => 3, 'Age' => 4];
        $out = array_values($out);
        usort($out, fn ($a, $b) => [$a['company_code'], (string) $a['location_code'], $order[$a['table']], $a['item']] <=> [$b['company_code'], (string) $b['location_code'], $order[$b['table']], $b['item']]);

        return $this->ok(['date' => $date, 'employees' => $people->count(), 'rows' => $out]);
    }
}
