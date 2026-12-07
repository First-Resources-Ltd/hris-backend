<?php

namespace App\Http\Controllers\Hris;

use App\Services\Hris\AccessService;
use App\Services\Hris\AuditService;
use App\Services\Hris\SalaryVault;
use App\Services\Hris\SchemaService;
use App\Services\Hris\SessionService;
use Illuminate\Http\Request;

class AuditController extends HrisController
{
    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private SchemaService $schema, private SalaryVault $vault)
    {
        parent::__construct($sessions, $audit, $access);
    }

    /** Newest first; the next page starts before the last id of this page. */
    public function index(Request $request)
    {
        $v = $request->validate([
            'before_id' => ['nullable', 'integer', 'min:1'],
            'action' => ['nullable', 'string', 'max:50'],
            'record' => ['nullable', 'string', 'max:255'],
            'routes' => ['nullable', 'string', 'max:500'],
            'limit' => ['nullable', 'integer', 'between:1,200'],
        ]);
        $salary = $this->access->canOpen($this->user($request), $this->schema->menus(config('hris_employee.salary_menu'))['open']);
        $rows = $this->db()->table('audit_logs')
            ->when($v['before_id'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))
            ->when($v['action'] ?? null, fn ($q, $a) => $q->where('action', $a))
            ->when($v['record'] ?? null, fn ($q, $r) => $q->where('record', $r))
            // several menus at once, for example the C&B Diary (salary and job changes)
            ->when($v['routes'] ?? null, fn ($q, $r) => $q->whereIn('route', explode(',', $r)))
            ->orderByDesc('id')->limit((int) ($v['limit'] ?? 50))
            ->get(['id', 'occurred_at', 'user_code', 'user_name', 'group_name', 'action', 'result', 'route', 'record', 'before_value', 'after_value', 'detail', 'ip_address', 'device'])
            ->map(function ($r) use ($salary) {
                foreach (['before_value', 'after_value'] as $c) {
                    $v = $r->{$c} === null ? null : json_decode($r->{$c}, true);
                    $r->{$c} = ! is_array($v) ? $v : ($salary ? $this->vault->openJson($v, AuditService::purpose($r->route, $r->record)) : $this->vault->maskJson($v));
                }

                return $r;
            });

        return $this->ok($rows);
    }
}
