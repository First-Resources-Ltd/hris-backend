<?php

namespace App\Services\Hris\Transactions;

use App\Services\Hris\HrisTime;
use App\Services\Hris\LeaveService;
use App\Services\Hris\Payroll\Rules;

/** Leave and absence. Only annual leave uses the balance, when it is posted. */
class LeaveModule extends Module
{
    /** true while HRIS takes leave approved in ESS: ESS already checked the notice and its own balance (the user, 04-12-2026) */
    public static bool $checked = false;

    public function prepare(array $data, ?object $employee = null): array
    {
        $data['hari'] = $data['hari'] === '' ? 'Full Day' : $data['hari'];
        $short = in_array($data['jenis'], ['Late Present', 'Leaving Early'], true);
        $data['akhir'] = $short ? $data['mulai'] : $data['akhir'];
        // a long range is refused in problems(), so it is not counted day by day
        $days = $short || Rules::days($data['mulai'], $data['akhir']) > 366 ? 0 : app(LeaveService::class)->workDays($data['mulai'], $data['akhir']);
        $half = $data['jenis'] === LeaveService::ANNUAL && $data['hari'] !== 'Full Day';
        $data['jumlah'] = $half ? (string) ($days / 2) : (string) $days;

        return $data;
    }

    public function problems(array $data, object $employee, ?int $id): array
    {
        $out = [];
        if (Rules::days($data['mulai'], $data['akhir']) > 366) {
            $out['akhir'] = 'Use at most one year.';
        }
        if (! self::$checked && $this->policies->value('lv', 'half') !== 'Yes' && $data['hari'] !== 'Full Day') {
            $out['hari'] = 'Half-day leave is not allowed (Leave Policy).';
        }
        if ($data['jenis'] !== LeaveService::ANNUAL || $out || self::$checked) {
            return $out;
        }
        $notice = (int) $this->policies->value('lv', 'notice');
        if ($id === null && $notice > 0 && Rules::days(HrisTime::today(), $data['mulai']) < $notice) {
            $out['mulai'] = "Annual leave needs $notice day(s) notice (Leave Policy).";
        }
        $year = (int) substr($data['mulai'], 0, 4);
        $b = app(LeaveService::class)->balance($employee->id, $year);
        if (bccomp($b['entitled'], '0', 2) <= 0) {
            $out['jenis'] = "Annual leave for $year has not been posted for this employee.";
        } elseif (bccomp($data['jumlah'], $b['balance'], 2) > 0) {
            $out['akhir'] = 'Exceeds the leave balance ('.(float) $b['balance'].' day(s) left).';
        }

        return $out;
    }

    public function post(object $row, array $data, object $employee, object $user): array
    {
        if ($data['jenis'] !== LeaveService::ANNUAL || bccomp($data['jumlah'], '0', 2) === 0) {
            return [];
        }

        return ['entry' => app(LeaveService::class)->add($user, $employee->id, (int) substr($data['mulai'], 0, 4), 'Taken', bcmul($data['jumlah'], '-1', 2),
            ['date_from' => $data['mulai'], 'date_to' => $data['akhir'], 'source_transaction_id' => $row->id])];
    }

    public function unpost(object $row, array $data, array $undo, object $user): void
    {
        if (isset($undo['entry'])) {
            app(LeaveService::class)->reverse($user, $undo['entry']);
        }
    }
}
