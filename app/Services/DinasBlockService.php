<?php

// Keep in sync with api-employee-self-service/app/Services/DinasBlockService.php

namespace App\Services;

use App\Models\TrnCutiDetailModel;
use App\Models\TrnCutiModel;
use App\Models\TrnDinasNewModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Rule F1-F2 of the new dinas flow (docs/superpowers/specs/2026-10-31-dinas-flow-baru-design.md): clashes of the trip's employee
 * with leave and other trips. Pure check, nothing is written. Call at create and when a requester edit changes the trip dates;
 * OM edits skip it (G5). Guests are never checked, and a guest trip (employee_travels = 0, nik = the sponsor) is never checked
 * and never blocks anyone.
 */
class DinasBlockService
{
    /** Returns the first clash as a message, or null when the employee is free on start_date..end_date. $trip may be unsaved. */
    public function check(TrnDinasNewModel $trip): ?DinasRefusal
    {
        if ($trip->employee_travels === 0) {
            return null;
        }
        $start = Carbon::parse($trip->start_date)->format('Y-m-d');
        $end = Carbon::parse($trip->end_date)->format('Y-m-d');

        return $this->leave($trip, $start, $end)
            ?? $this->overlapping_trip($trip, $start, $end)
            ?? $this->unfinished_trip($trip, $end)
            ?? $this->overlapping_old_trip($trip, $start, $end);
    }

    // F1: leave not rejected / canceled (pending or approved) on a trip date.
    private function leave(TrnDinasNewModel $trip, string $start, string $end): ?DinasRefusal
    {
        $detail = (new TrnCutiDetailModel())->getTable();
        $header = (new TrnCutiModel())->getTable();

        $dates = DB::connection($trip->getConnectionName())->table($detail . ' as d')
            ->join($header . ' as c', 'c.id', '=', 'd.id_header')
            ->where('c.nik', $trip->nik)->whereNull('c.rejected_at')->whereNull('c.canceled_at')
            ->whereRaw('DATE(d.date) BETWEEN ? AND ?', [$start, $end])
            ->orderBy('d.date')->get(['d.date'])
            ->map(fn($row) => Carbon::parse($row->date)->format('Y-m-d'))->unique();

        return $dates->isEmpty() ? null : DinasRefusal::key('the_employee_has_leave_on_value', ['arg1' => ($dates->implode(', '))]);
    }

    // F1-F2: another active new trip on the same dates (a manually finished one up to its actual return), whatever its status.
    private function overlapping_trip(TrnDinasNewModel $trip, string $start, string $end): ?DinasRefusal
    {
        $other = $this->other_trips($trip)->where('start_date', '<=', $end)
            ->whereRaw('COALESCE(actual_return_date, end_date) >= ?', [$start])
            ->orderBy('start_date')->first();

        return $other
            ? DinasRefusal::key('the_employee_already_has_business_trip_value_value_value_on', ['arg1' => ($other->id), 'arg2' => ($other->start_date), 'arg3' => (($other->actual_return_date ?? $other->end_date))])
            : null;
    }

    /**
     * F1-F2: a trip that reached final approval in some revision (also while waiting for re-approval) and is not finished (F3)
     * blocks every trip ending on or after its start. Trips planned entirely before it are left to the date overlap check.
     */
    private function unfinished_trip(TrnDinasNewModel $trip, string $end): ?DinasRefusal
    {
        $other = $this->other_trips($trip)->everApprovedFinal()->unfinished()->where('start_date', '<=', $end)
            ->orderBy('start_date')->first();

        return $other
            ? DinasRefusal::key('the_employee_s_business_trip_value_is_not_finished_yet_finish', ['arg1' => ($other->id)])
            : null;
    }

    // F1: an old-flow trip (old trn_dinas, not rejected / canceled) on the same dates.
    private function overlapping_old_trip(TrnDinasNewModel $trip, string $start, string $end): ?DinasRefusal
    {
        $old_table = preg_replace('/trn_dinas_new$/', 'trn_dinas', $trip->getTable());
        $other = DB::connection($trip->getConnectionName())->table($old_table)->where('nik', $trip->nik)
            ->whereNull('rejected_at')->whereNull('canceled_at')->where('start_date', '<=', $end)->where('end_date', '>=', $start)
            ->orderBy('start_date')->first(['id', 'start_date', 'end_date']);

        return $other
            ? DinasRefusal::key('the_employee_already_has_business_trip_value_value_value_on', ['arg1' => ($other->id), 'arg2' => ($other->start_date), 'arg3' => ($other->end_date)])
            : null;
    }

    private function other_trips(TrnDinasNewModel $trip)
    {
        return TrnDinasNewModel::active()->where('nik', $trip->nik)->where('employee_travels', 1)->when($trip->exists, fn($q) => $q->where('id', '!=', $trip->id));
    }
}
