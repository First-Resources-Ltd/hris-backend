<?php

// Keep in sync with api-employee-self-service/app/Services/DinasActivitySync.php

namespace App\Services;

use App\Models\TrnActivityModel;
use App\Models\TrnDinasNewModel;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Makes trn_activity match a new dinas trip for its employee (spec "Attendance calendar"), same writing rules as ESS
 * GeneralController::trn_approved type=dinas: the trip's kode_activity on every covered date, dates holding a leave
 * (kategori 'cuti') are skipped.
 *
 * trn_activity has no trip id, so the trip remembers the range it last wrote (activity_start / activity_end): "this trip's
 * activity" = the employee's kategori 'dinas' rows inside that range. Rows on dates that another trip of the employee still
 * covers are never removed. Call after the trip is saved, inside the caller's transaction on the trip's connection.
 */
class DinasActivitySync
{
    public function sync(TrnDinasNewModel $trip, string $by): void
    {
        // A guest trip has no travelling employee, so no attendance.
        if ($trip->employee_travels === 0) {
            return;
        }
        $covered = $this->covered_dates($trip);

        // Waiting for re-approval: the activity of the last final approval stays until the next one.
        if ($covered === null) {
            return;
        }

        $window = array_values(array_unique(array_merge($covered, $this->dates($trip->activity_start, $trip->activity_end))));
        $this->remember($trip, $covered);
        if (! $window) {
            return;
        }

        $existing = TrnActivityModel::on($trip->getConnectionName())->with('activity')->where('nik', $trip->nik)->whereIn('date', $window)->get()
            ->keyBy(fn ($row) => Carbon::parse($row->date)->format('Y-m-d'));
        $now = Carbon::now();

        foreach ($covered as $date) {
            $row = $existing[$date] ?? null;
            if ($row && $row->activity?->kategori === 'cuti') {
                continue;
            }
            if (! $row) {
                $row = new TrnActivityModel();
                $row->setConnection($trip->getConnectionName());
                $row->nik = $trip->nik;
                $row->date = $date;
                $row->created_at = $now;
                $row->created_by = $by;
            }
            if ($row->kode_activity === $trip->kode_activity && $row->exists) {
                continue;
            }
            $row->kode_activity = $trip->kode_activity;
            $row->updated_at = $now;
            $row->updated_by = $by;
            $row->save();
        }

        $stale = array_values(array_diff($window, $covered));
        if (! $stale) {
            return;
        }
        $kept = $this->dates_of_other_trips($trip, $stale);
        foreach ($stale as $date) {
            $row = $existing[$date] ?? null;
            if ($row && $row->activity?->kategori === 'dinas' && ! isset($kept[$date])) {
                $row->delete();
            }
        }
    }

    // Stores the written range on the trip without touching updated_at / updated_by.
    private function remember(TrnDinasNewModel $trip, array $covered): void
    {
        $start = $covered ? min($covered) : null;
        $end = $covered ? max($covered) : null;
        if ($trip->activity_start === $start && $trip->activity_end === $end) {
            return;
        }
        TrnDinasNewModel::where('id', $trip->id)->toBase()->update(['activity_start' => $start, 'activity_end' => $end]);
        $trip->activity_start = $start;
        $trip->activity_end = $end;
        $trip->syncOriginalAttributes(['activity_start', 'activity_end']);
    }

    /** Dates that must hold the trip's activity; [] when none (canceled, rejected), null when the activity must be left as is. */
    private function covered_dates(TrnDinasNewModel $trip): ?array
    {
        if ($trip->canceled_at || $trip->rejected_at) {
            return [];
        }
        if (! $trip->approved_final_at) {
            return $trip->ever_approved_final ? null : [];
        }

        return $this->dates($trip->start_date, $trip->attendance_end);
    }

    // date => true for dates (out of $dates) covered by another approved trip of the employee: new trips that reached final
    // approval in some revision, and old trn_dinas trips approved by the superior (old flow rule).
    private function dates_of_other_trips(TrnDinasNewModel $trip, array $dates): array
    {
        $from = min($dates);
        $to = max($dates);
        $ranges = TrnDinasNewModel::active()->everApprovedFinal()->where('nik', $trip->nik)->where('employee_travels', 1)->where('id', '!=', $trip->id)
            ->where('start_date', '<=', $to)->where(fn ($q) => $q->where('end_date', '>=', $from)->orWhere('actual_return_date', '>=', $from))
            ->get()->map(fn ($t) => [$t->start_date, $t->attendance_end]);

        $old_table = preg_replace('/trn_dinas_new$/', 'trn_dinas', $trip->getTable());
        $ranges = $ranges->concat(
            DB::connection($trip->getConnectionName())->table($old_table)->where('nik', $trip->nik)->whereNotNull('approved_at')
                ->whereNull('rejected_at')->whereNull('canceled_at')->where('start_date', '<=', $to)->where('end_date', '>=', $from)
                ->get(['start_date', 'end_date'])->map(fn ($t) => [$t->start_date, $t->end_date])
        );

        $kept = [];
        foreach ($ranges as [$start, $end]) {
            foreach ($this->dates($start, $end) as $date) {
                $kept[$date] = true;
            }
        }

        return $kept;
    }

    private function dates($start, $end): array
    {
        if (! $start || ! $end || Carbon::parse($start) > Carbon::parse($end)) {
            return [];
        }

        return collect(CarbonPeriod::create(Carbon::parse($start), Carbon::parse($end)))
            ->map(fn (Carbon $date) => $date->format('Y-m-d'))->all();
    }
}
