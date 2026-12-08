<?php

namespace App\Services;

use App\Models\ActivityModel;
use App\Models\BiodataModel;
use App\Models\TrnActivityModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Applies one door scan to trn_activity, the one row per nik per date that the team and activity screens read.
 * Applying the same scan again changes nothing, so the sync can re-read an overlapping window every minute.
 */
class DoorAttendanceService
{
	/** notification.context of the first check-in push */
	const CONTEXT = 'door_checkin';

	public function __construct(protected NotificationService $notifications)
	{
	}

	/**
	 * @param string $direction 'in' (outside reader) or 'out' (inside reader)
	 * @return string what happened, for the command output; starts with "ignored" when nothing was written
	 */
	public function applyScan(string $nik, Carbon $at, string $direction, bool $dry_run = false): string
	{
		if (!BiodataModel::where('nik', $nik)->exists()) {
			Log::warning('Door scan for a nik that is not an employee, skipped', ['nik' => $nik, 'at' => $at->toDateTimeString()]);
			return 'ignored: unknown nik';
		}

		$date = $at->format('Y-m-d');
		$time = $at->format('H:i:s');
		$row = TrnActivityModel::with('activity')->where('nik', $nik)->whereDate('date', $date)->first();

		// Leave, permit and trip days keep their status; the door does not change them.
		if (isset($row) && $row->activity?->kategori !== 'kehadiran') {
			return 'ignored: day already has another activity';
		}

		if ($direction === 'in') {
			if (!isset($row)) {
				// A row without an activity crashes the team screens, so never write one.
				$kode = $this->attendanceKode($nik, $date, $time);
				if (!isset($kode)) {
					Log::error('Door sync: mst_activity has no activity with is_present (or is_late), nothing written', ['nik' => $nik]);
					return 'ignored: attendance activity not found';
				}
				if (!$dry_run) {
					$this->create($nik, $date, $time, $kode);
				}
				$this->notifyFirstCheckIn($nik, $at, $dry_run);
				return 'created: time_in ' . $time;
			}
			if (!isset($row->time_in)) {
				$result = $this->update($row, ['time_in' => $time], $dry_run, 'time_in ' . $time);
				$this->notifyFirstCheckIn($nik, $at, $dry_run);
				return $result;
			}
			return 'ignored: already checked in';
		}

		// 'out': only after a check-in, and only moves forward in time.
		if (!isset($row) || !isset($row->time_in)) {
			return 'ignored: no check-in yet today';
		}
		if (isset($row->time_out) && substr($row->time_out, 0, 8) >= $time) {
			return 'ignored: not later than current time_out';
		}
		return $this->update($row, ['time_out' => $time], $dry_run, 'time_out ' . $time);
	}

	/**
	 * A scan older than [push_max_age_minutes] is a catch-up after downtime, not news, so it gets no push. The row is
	 * already saved when this runs, and a later scan of the day finds time_in set, so the push is sent at most once.
	 */
	public function shouldNotify(Carbon $at, Carbon $now, bool $dry_run): bool
	{
		return !$dry_run && $at->diffInMinutes($now, false) <= config('ess.door.push_max_age_minutes');
	}

	/**
	 * Pushes "your check-in is recorded" to the employee. The sender is the employee too: notification.created_by is a
	 * foreign key to mst_biodata, as in ApprovalReminderService. NotificationService::send never throws, and a failed push
	 * is not retried.
	 */
	private function notifyFirstCheckIn(string $nik, Carbon $at, bool $dry_run): void
	{
		if (!$this->shouldNotify($at, Carbon::now(), $dry_run)) {
			return;
		}
		$this->notifications->send([
			'type' => 'push',
			'title' => 'Check-in tercatat',
			'subtitle' => 'Absen masuk Anda tercatat pukul ' . $at->format('H:i'),
			'payload' => ['type' => self::CONTEXT, 'id' => $nik . ':' . $at->format('Y-m-d')],
		], [['nik' => [$nik]]], $nik);
	}

	private function create(string $nik, string $date, string $time_in, string $kode): void
	{
		$row = new TrnActivityModel();
		$row->nik = $nik;
		$row->kode_activity = $kode;
		$row->date = $date;
		$row->time_in = $time_in;
		// created_by / updated_by stay null: that is how a door row is told apart from one a person saved.
		$row->created_at = Carbon::now();
		$row->created_by = null;
		$row->updated_at = Carbon::now();
		$row->updated_by = null;
		$row->save();
	}

	private function update(TrnActivityModel $row, array $values, bool $dry_run, string $what): string
	{
		if (!$dry_run) {
			$row->fill($values);
			$row->updated_at = Carbon::now();
			$row->updated_by = null;
			$row->save();
		}
		return 'updated: ' . $what;
	}

	/**
	 * The late activity when the first scan is after the shift start that applies on [date], otherwise the present
	 * activity (also when the employee has no shift or no shift that day). Same rule and same activity lookup as the
	 * approval of an attendance request in GeneralController.
	 */
	private function attendanceKode(string $nik, string $date, string $time_in): ?string
	{
		$day_shift = (new ShiftService())->day($nik, $date);
		$late = ShiftService::lateness($day_shift, $time_in, null)['late'] > 0;

		$activity = ($late ? ActivityModel::where('is_late', 1)->first() : null) ?? ActivityModel::where('is_present', 1)->first();

		return $activity?->kode;
	}
}
