<?php

namespace App\Services;

use App\Models\MstKomponenGajiModel;
use App\Models\TrnCutoffDateModel;
use App\Models\TrnGajiFinalDetailModel;
use App\Models\TrnGajiFinalModel;
use Carbon\Carbon;

/**
 * Salary slip of one employee for one month, built from trn_gaji_final (posted rows only).
 * Follows the web slip in api-hris (PayrollController::trn_gaji_final_detail).
 *
 * - When the requested month has no posted slip, the month before it is used (once).
 * - Only components with mst_komponen_gaji.take_home_pay = 1 are listed.
 * - Rows of earlier slips are added when the slip has rapel = N > 0 (the N months before it), or when the
 *   employee joined after the cutoff date of the month before (all earlier slips). Of those rows only the ones
 *   not paid yet, or paid in this month, count (tanggal_bayar).
 * - A component code is shown once: rows with the same code are added together.
 * - The totals are the ones saved on the requested slip itself.
 */
class PayslipService
{
    /**
     * @return ?array<string, mixed> null when the employee has no posted slip in that month or the month before
     */
    public function forMonth(string $nik, int $year, int $month): ?array
    {
        $first = Carbon::create($year, $month, 1)->startOfDay();

        $slip = $this->postedSlip($nik, $first);
        if ($slip === null) {
            $slip = $this->postedSlip($nik, $first->copy()->subMonthNoOverflow());
        }
        if ($slip === null) {
            return null;
        }

        $periode = Carbon::parse($slip->tanggal_periode);
        $periodeFirst = $periode->copy()->firstOfMonth();
        $rapel = (int) $slip->rapel;

        $earlier = [];
        if ($this->joinedAfterLastCutoff($slip, $periode)) {
            $earlier = $this->earlierSlipIds($nik, null, $periodeFirst);
        } elseif ($rapel > 0) {
            $earlier = $this->earlierSlipIds($nik, $periodeFirst->copy()->subMonths($rapel), $periodeFirst);
        }

        $rows = $this->takeHomeComponents([(int) $slip->id], null);
        if ($earlier !== []) {
            $rows = array_merge($rows, $this->takeHomeComponents($earlier, $periodeFirst));
        }

        usort($rows, fn (object $a, object $b): int => strcmp((string) $a->kode, (string) $b->kode));

        /** @var array<string, array<string, mixed>> $income */
        $income = [];
        /** @var array<string, array<string, mixed>> $deduction */
        $deduction = [];
        foreach ($rows as $row) {
            $kode = (string) $row->kode;
            if ($row->iod === 'Income') {
                $income[$kode] = $this->addRow($income[$kode] ?? null, $row);
            } else {
                $deduction[$kode] = $this->addRow($deduction[$kode] ?? null, $row);
            }
        }

        return [
            'periode' => (string) $slip->tanggal_periode,
            'tanggal_posting' => (string) $slip->tanggal_posting,
            'rapel' => $rapel,
            'total_income' => (int) $slip->total_income,
            'total_deduction' => (int) $slip->total_deduction,
            'total_thp' => (int) $slip->total_thp,
            'income' => array_values($income),
            'deduction' => array_values($deduction),
        ];
    }

    /** The newest posted slip of the employee whose period falls in the month of $first. */
    private function postedSlip(string $nik, Carbon $first): ?TrnGajiFinalModel
    {
        /** @var ?TrnGajiFinalModel $slip */
        $slip = TrnGajiFinalModel::where('nik', $nik)
            ->whereBetween('tanggal_periode', [
                $first->copy()->firstOfMonth()->format('Y-m-d'),
                $first->copy()->lastOfMonth()->format('Y-m-d'),
            ])
            ->whereNotNull('tanggal_posting')
            ->orderByDesc('id')
            ->first();

        return $slip;
    }

    /**
     * True when the employee joined after the cutoff date of the month before the slip's period.
     * Without a cutoff row for that month (or without a join date) the answer is false.
     */
    private function joinedAfterLastCutoff(TrnGajiFinalModel $slip, Carbon $periode): bool
    {
        if (empty($slip->tanggal_bergabung)) {
            return false;
        }

        $lastMonth = $periode->copy()->subMonthNoOverflow();
        /** @var ?TrnCutoffDateModel $cutoff */
        $cutoff = TrnCutoffDateModel::whereMonth('date', $lastMonth->month)
            ->whereYear('date', $lastMonth->year)
            ->first();
        if ($cutoff === null) {
            return false;
        }

        return Carbon::parse($slip->tanggal_bergabung)->gt(Carbon::parse($cutoff->date));
    }

    /**
     * Ids of the posted slips of the employee with a period from $from (null = no lower limit)
     * up to the day before $before.
     *
     * @return array<int, int>
     */
    private function earlierSlipIds(string $nik, ?Carbon $from, Carbon $before): array
    {
        $query = TrnGajiFinalModel::where('nik', $nik)
            ->where('tanggal_periode', '<', $before->format('Y-m-d'))
            ->whereNotNull('tanggal_posting');
        if ($from !== null) {
            $query->where('tanggal_periode', '>=', $from->format('Y-m-d'));
        }

        return array_map('intval', $query->pluck('id')->all());
    }

    /**
     * Detail rows of the given slips whose component has take_home_pay = 1.
     * With $paidInMonth set, only rows not paid yet or paid in that month are returned.
     *
     * @param  array<int, int>  $slipIds
     * @return array<int, object>
     */
    private function takeHomeComponents(array $slipIds, ?Carbon $paidInMonth): array
    {
        $detail = (new TrnGajiFinalDetailModel())->getTable();
        $komponen = (new MstKomponenGajiModel())->getTable();

        $query = TrnGajiFinalDetailModel::query()
            ->join($komponen . ' as k', 'k.kode', '=', $detail . '.kode_komponen_gaji')
            ->whereIn($detail . '.id_trn_gaji', $slipIds)
            ->where('k.take_home_pay', 1);

        if ($paidInMonth !== null) {
            $query->where(function ($q) use ($detail, $paidInMonth): void {
                $q->whereNull($detail . '.tanggal_bayar')
                    ->orWhere(function ($q) use ($detail, $paidInMonth): void {
                        $q->whereYear($detail . '.tanggal_bayar', $paidInMonth->year)
                            ->whereMonth($detail . '.tanggal_bayar', $paidInMonth->month);
                    });
            });
        }

        return $query->orderBy($detail . '.id')
            ->get([
                $detail . '.kode_komponen_gaji as kode',
                'k.nama',
                'k.iod',
                $detail . '.upah',
            ])
            ->all();
    }

    /**
     * @param  ?array<string, mixed>  $current  the line already built for this code, if any
     * @return array<string, mixed>
     */
    private function addRow(?array $current, object $row): array
    {
        if ($current === null) {
            return [
                'kode' => (string) $row->kode,
                'nama' => (string) $row->nama,
                'upah' => (int) $row->upah,
            ];
        }
        $current['upah'] += (int) $row->upah;

        return $current;
    }
}
