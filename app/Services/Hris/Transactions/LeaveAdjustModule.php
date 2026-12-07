<?php

namespace App\Services\Hris\Transactions;

use App\Services\Hris\LeaveService;

/** Adds days to an entitlement year, or takes days away. */
class LeaveAdjustModule extends Module
{
    public function problems(array $data, object $employee, ?int $id): array
    {
        return match (true) {
            ! preg_match('/^-?\d{1,3}(\.\d{1,2})?$/', $data['adj']) => ['adj' => 'Use at most 999 days with 2 decimals.'],
            bccomp($data['adj'], '0', 2) === 0 => ['adj' => 'The adjustment cannot be 0.'],
            default => [],
        };
    }

    public function post(object $row, array $data, object $employee, object $user): array
    {
        return ['entry' => app(LeaveService::class)->add($user, $employee->id, (int) $data['tahun'], 'Adjustment', $data['adj'], ['source_transaction_id' => $row->id])];
    }

    public function unpost(object $row, array $data, array $undo, object $user): void
    {
        app(LeaveService::class)->reverse($user, $undo['entry']);
    }
}
