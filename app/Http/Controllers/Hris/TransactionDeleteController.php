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
 * Deletes a transaction that was never approved (also a new employee). It gets the status Deleted and is gone from every
 * list; its employee ID or number is free again. The audit keeps who deleted it and when.
 */
class TransactionDeleteController extends HrisController
{
    public function __construct(SessionService $sessions, AuditService $audit, AccessService $access, private EmployeeScope $scope, private SchemaService $schema)
    {
        parent::__construct($sessions, $audit, $access);
    }

    public function __invoke(Request $request, string $id)
    {
        $v = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $type = $this->db()->table('transactions')->where('id', (int) $id)->value('type') ?? throw new HrisStop(404, 'NOT_FOUND', 'This transaction is not found.');
        $menus = $type === config('hris_new_employee.type') ? $this->schema->menus($type)['edit']
            : ($this->schema->transaction($type)['menus']['edit'] ?? throw new HrisStop(404, 'NOT_FOUND', 'This transaction is not found.'));
        $this->allow($request, $type, $menus, 'Delete');
        $me = $this->user($request);

        return $this->ok($this->atomic(function () use ($request, $id, $v, $type, $me) {
            $row = $this->scope->transactions($me)->where('transactions.id', (int) $id)->first(['transactions.*', 'employees.employee_no'])
                ?? throw new HrisStop(404, 'NOT_FOUND', 'This transaction is not found.');
            $this->db()->table('transactions')->where('id', $row->id)->lockForUpdate()->first(['id']);
            if ($row->is_historical || $row->status !== 'Open' || $row->approved_at !== null) {
                throw new HrisStop(409, 'STATUS', 'Only an Open record that was never approved can be deleted. Use Cancel.');
            }
            $this->saveVersion('transactions', $row->id, $v['version'], ['status' => 'Deleted', 'number' => null, 'canceled_at' => HrisTime::now(), 'canceled_by' => $me->id, 'cancel_reason' => 'Deleted'], $me);
            $this->audit->add(['action' => 'Delete', 'route' => $type, 'record' => '#'.$row->id.($row->number ? ' '.$row->number : '').($row->employee_no ? ' '.$row->employee_no : ''),
                'before' => ['status' => 'Open'], 'after' => ['status' => 'Deleted']], $me);

            return ['id' => $row->id, 'status' => 'Deleted'];
        }));
    }
}
