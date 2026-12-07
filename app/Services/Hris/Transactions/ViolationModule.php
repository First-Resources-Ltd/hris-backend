<?php

namespace App\Services\Hris\Transactions;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Violation: the end date follows the level; a level can lower the performance allowance of payroll. */
class ViolationModule extends Module
{
    public function prepare(array $data, ?object $employee = null): array
    {
        $months = (int) ($this->master('/tingkat_peringatan', $data['kode_peringatan'])['period_month'] ?? 0);
        // a level without a period keeps the date of the user
        if ($months > 0 && $data['tanggal_mulai'] !== '') {
            $data['tanggal_akhir'] = (new DateTimeImmutable($data['tanggal_mulai']))->modify("+$months months")->modify('-1 day')->format('Y-m-d');
        }

        return $data;
    }

    public function problems(array $data, object $employee, ?int $id): array
    {
        $out = [];
        if ($data['tanggal_mulai'] < $data['tanggal_peringatan']) {
            $out['tanggal_mulai'] = 'The issue date is before the incident date.';
        }
        // a level without its own list can be used with every violation
        $list = DB::connection('hris')->table('master_records')->where('collection', '/vio_level_map')->where('status', 'Active')
            ->get(['data'])->map(fn ($m) => json_decode($m->data, true))->where('warning_level_code', $data['kode_peringatan'])->pluck('violation_code');
        if ($list->isNotEmpty() && ! $list->contains($data['kode_pelanggaran'])) {
            $out['kode_pelanggaran'] = 'This violation is not in the list of this level.';
        }

        return $out;
    }

    public function blocked(object $row, array $data): ?string
    {
        $level = $this->master('/tingkat_peringatan', $data['kode_peringatan']) ?? [];
        if ((float) ($level['potongan_tp'] ?? 0) <= 0) {
            return null;
        }
        $start = $this->firstMonth($data['tanggal_mulai']);
        $months = (int) ($level['potongan_bulan'] ?? 0);
        $to = match (true) {
            $months > 0 => (new DateTimeImmutable($start.'-01'))->modify('+'.($months - 1).' months')->format('Y-m'),
            $this->policies->value('pay', 'sp_scope') === 'Whole warning period' => max($start, substr($data['tanggal_akhir'], 0, 7)),
            default => $start,
        };

        return $this->paid((int) $row->employee_id, $start, $to);
    }

    /** The first payroll month of the deduction: issued on or after the cut-off day = the next month. */
    public function firstMonth(string $issued): string
    {
        $cutoff = min(31, max(1, (int) $this->policies->value('pay', 'cutoff') ?: 16));
        $next = $this->policies->value('pay', 'sp_start') !== 'Month of the issue date' && (int) substr($issued, 8, 2) >= $cutoff;

        return $next ? (new DateTimeImmutable(substr($issued, 0, 7).'-01'))->modify('+1 month')->format('Y-m') : substr($issued, 0, 7);
    }
}
