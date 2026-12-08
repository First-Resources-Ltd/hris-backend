<?php

namespace App\Http\Controllers;

use App\Http\Requests\GetTeamMemberAttendanceRequest;
use App\Http\Requests\GetTeamMemberSummaryRequest;
use App\Models\BiodataModel;
use App\Models\PlafonCutiModel;
use App\Models\TrnActivityModel;
use App\Models\TrnCutiDetailModel;
use App\Models\TrnDinasModel;
use App\Models\TrnDinasNewModel;
use App\Models\TrnHariLiburModel;
use App\Models\TrnIzinDetailModel;
use App\Models\TrnMedicalModel;
use App\Models\User;
use App\Services\CutiPlafonService;
use App\Services\LeaveSaldoService;
use App\Services\MedicalSaldoService;
use App\Services\MassLeaveService;
use App\Services\ShiftService;
use App\Support\PositionName;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ActivityController extends BaseController
{

	private $present;
	private $leave;
	private $trip;
	private $late;
	private $absent;
	private $none;

	private $late_nik = [];
	private $absent_nik = [];

	private $waktu_masuk = 240;

	public function team_activity(Request $request)
	{
		$input = $request->all();
		$token = $request->bearerToken();
		$nik = $this->getNik($token);

		if (!isset($nik)) {
			$res['message'] = __('domain.nik_is_required_225378');
			$this->jsonFalse($res);
		}

		$team = (new GeneralController())->get_bawahan($request);

		if (count($team) <= 0) {
			$res["data"] = [
				"team_status" => null,
				"dashboard_count" => null,
				"insight" => null
			];
			$this->jsonTrue($res);
		}

		$nik_array = array_column($team, 'nik');

		$key = array_search($nik, $nik_array);

		if ($key !== false) {
			unset($nik_array[$key]);
		}

		$this->present = 0;
		$this->leave = 0;
		$this->trip = 0;
		$this->late = 0;
		$this->absent = 0;
		$this->none = 0;

		$dateInput = $request->input('date');
		$date = $dateInput ? Carbon::parse($dateInput) : Carbon::today();
		$between = $date->copy();

		$trn_hari_libur = TrnHariLiburModel::whereYear('date', $date->year)->get()->pluck('date')->toArray();
		// Cuti bersama yang tidak memotong cuti: libur per perusahaan + lokasi, kecuali karyawan exception (dicek per karyawan di bawah)
		$mass_leave = app(MassLeaveService::class)->load($date->copy()->startOfWeek()->format('Y-m-d'), $date->copy()->endOfWeek()->format('Y-m-d'));


		$shifts = new ShiftService(); // shift yang berlaku per tanggal (riwayat trn_shift)
		$titles = PositionName::forNiks($nik_array); // alias of the node they hold, else the position name
		$trn_activity = BiodataModel::with([
			'trn_activity' => function ($query) use ($between) {
				$query->with('activity')->whereBetween('date', [
					$between->startOfWeek()->format('Y-m-d'),
					$between->endOfWeek()->format('Y-m-d')
				]);
			},
			'riwayat_posisi.trn_posisi' => function ($query) {
				$query->with([
					'trn_department' => function ($query) {
						$query->with([
							'department',
							'lokasi.kota'
						]);
					},
					'posisi'
				]);
			},
			// 'pekerjaan_terakhir' => function ($query) {
			//     $query->with([
			//         'jabatan',
			//         'organisasi',
			//         'lokasi.kota'
			//     ]);
			// },
			'riwayat_detail_perusahaan.detail_perusahaan.lokasi.tipe_lokasi'
		])->whereIn('nik', $nik_array)->get()->map(function ($item) use ($date, $trn_hari_libur, $mass_leave, $shifts, $titles) {

			$workplace = $item->riwayat_detail_perusahaan?->detail_perusahaan;
			$hari_libur = array_merge($trn_hari_libur, array_keys(MassLeaveService::forWorkplace($mass_leave, (string)$item->nik, $workplace?->kode_perusahaan, $workplace?->kode_lokasi)));

			$check_in = null;
			$check_out = null;
			$status = "";
			$kota = null;
			$lokasi = null;

			foreach ($item->trn_activity as $index => $trn) {

				$shift_check = $shifts->day((string)$item->nik, $trn->date);


				if (!isset($shift_check) || !isset($shift_check->waktu_masuk) && !isset($shift_check->waktu_keluar) || in_array($trn->date, $hari_libur)) {
					if ($trn->date == $date->format('Y-m-d')) {
						$status = "None";
						$this->none += 1;
					}
					continue;
				}

				if ($trn->activity->kategori == "cuti" || $trn->activity->kategori == "izin") {
					if ($trn->date == $date->format('Y-m-d')) {

						if ($trn->activity->is_izin_time == 1) {
							if (!isset($trn->time_in)) {
								$status = "Absent";
								$this->absent += 1;
							} else if (isset($trn->time_in) && !isset($trn->time_out)) {
								$status = "Present";
								$this->present += 1;
							} else if (isset($trn->time_in) && isset($trn->time_out)) {

								$time1 = Carbon::createFromFormat('H:i:s', $trn->time_in);
								$time2 = Carbon::createFromFormat('H:i:s', $trn->time_out);

								if ($time1->diffInMinutes($time2) >= 240) {
									$status = "Present";
									$this->present += 1;
								} else {
									$status = "Absent";
									$this->absent += 1;
								}
							} else {
								$status = "Absent";
								$this->absent += 1;
							}
						} else {
							$status = "Leave";
							$this->leave += 1;
						}
					}
				} else if ($trn->activity->kategori == "dinas") {
					if ($trn->date == $date->format('Y-m-d')) {
						$status = "Trip";
						$this->trip += 1;
						$trn_dinas = TrnDinasModel::with([
							"transport" => function ($query) {
								$query->with([
									'arrival',
									'departure'
								]);
							}
						])->where('nik', $item->nik)
							->whereDate('start_date', '<=', $date->format('Y-m-d'))
							->whereDate('end_date', '>=', $date->format('Y-m-d'))
							->whereNull('canceled_at')->whereNotNull('approved_at')->first();
						if (isset($trn_dinas)) {
							$transport = $trn_dinas->transport->sortByDesc('departure_date')->values();
							foreach ($transport as $t_idx => $t) {
								if ($date->gte(Carbon::parse($t->departure_date))) {
									$kota = $t->arrival?->nama;
									break;
								}
							}
						} else {
							// Alur baru: kota tujuan dari leg yang sedang berjalan (leg terakhir yang sudah berangkat)
							$new_trip = TrnDinasNewModel::active()->everApprovedFinal()->where('nik', $item->nik)
								->whereDate('start_date', '<=', $date->format('Y-m-d'))
								->whereDate('end_date', '>=', $date->format('Y-m-d'))->first();
							$leg = $new_trip?->destinations()->with('destination_kota')->whereNull('canceled_at')
								->whereDate('departure_date', '<=', $date->format('Y-m-d'))->reorder('seq', 'desc')->first();
							if (isset($leg)) {
								$kota = $leg->destination_kota?->nama;
							}
						}
					}
				} else if ($trn->activity->kategori == "kehadiran" && $trn->activity->nama == "Hadir") {
					if ($trn->date == $date->format('Y-m-d')) {
						$status = "Present";
						$check_in = $trn->time_in;
						$check_out = $trn->time_out;
						$this->present += 1;
					}
				} else if ($trn->activity->kategori == "kehadiran" && $trn->activity->nama == "Terlambat") {
					if ($trn->date == $date->format('Y-m-d')) {
						$status = "Late";
						$check_in = $trn->time_in;
						$check_out = $trn->time_out;
						$this->late += 1;
					} else {
						if (!isset($this->late_nik[$item->nik])) {
							$this->late_nik[$item->nik] = 0;
						}
						$this->late_nik[$item->nik] += 1;
					}

				} else if ($trn->activity->kategori == "kehadiran" && $trn->activity->nama == "Mangkir") {
					if ($trn->date == $date->format('Y-m-d')) {
						$status = "Absent";
						$this->absent += 1;
					} else {
						if (!isset($this->absent_nik[$item->nik])) {
							$this->absent_nik[$item->nik] = 1;
						}
						$this->absent_nik[$item->nik] += 1;
					}
				}
			}

			$shift_check = $shifts->day((string)$item->nik, $date);

			if ($status == "" && (!isset($shift_check) || !isset($shift_check->waktu_masuk) && !isset($shift_check->waktu_keluar) || in_array($date->format('Y-m-d'), $hari_libur))) {
				$status = "None";
				$this->none += 1;
			} else if ($status == "") {
				$status = "Absent";
				$this->absent += 1;
				if (!isset($this->absent_nik[$item->nik])) {
					$this->absent_nik[$item->nik] = 1;
				}
				$this->absent_nik[$item->nik] += 1;
			}

			if ($status == "Trip") {
				$lokasi = $kota;
			} else if (isset($check_in)) {
				$mst_lokasi = $item->riwayat_detail_perusahaan?->detail_perusahaan?->lokasi;
				if (isset($mst_lokasi)) {
					$lokasi = $mst_lokasi->tipe_lokasi?->nama . " - " . $mst_lokasi->nama;
				}
			}

			return [
				"nik" => $item->nik,
				"nama_lengkap" => $item->nama,
				"jabatan" => $titles[(string)$item->nik] ?? $item->riwayat_posisi?->trn_posisi?->posisi?->nama,
				"departemen" => $item->riwayat_posisi?->trn_posisi?->trn_department?->department?->nama,
				"email" => $item->email_kantor ?? $item->email_pribadi,
				"kota" => $item->riwayat_posisi?->trn_posisi?->trn_department?->lokasi?->kota?->nama,
				"file_path" => $this->file_exists_check($item->nik, 'employee_photo'),
				"check_in" => $check_in,
				"check_out" => $check_out,
				"lokasi" => $lokasi,
				"status" => $status
			];
		});

		$count_late_nik = count(array_filter($this->late_nik, fn($value) => $value >= 2));
		$count_absent_nik = count(array_filter($this->absent_nik, fn($value) => $value >= 2));

		// Kalimat insight mengikuti Accept-Language; yang jumlahnya 0 tidak dikirim (FE menyembunyikan kotak bila kosong).
		$insight = [];
		if ($count_late_nik > 0) {
			$insight[] = __($count_late_nik == 1 ? 'domain.team_insight_late_one' : 'domain.team_insight_late_many', ['count' => $count_late_nik]);
		}
		if ($count_absent_nik > 0) {
			$insight[] = __($count_absent_nik == 1 ? 'domain.team_insight_absent_one' : 'domain.team_insight_absent_many', ['count' => $count_absent_nik]);
		}

		$res["data"] = [
			"team_status" => $trn_activity,
			'length' => count($trn_activity),
			"dashboard_count" => [
				"present" => $this->present,
				"leave" => $this->leave,
				"trip" => $this->trip,
				"late" => $this->late,
				"absent" => $this->absent,
				"none" => $this->none
			],
			"insight" => $insight
		];
		$this->jsonTrue($res);
	}

	public function team_member_attendance(GetTeamMemberAttendanceRequest $request)
	{
		$input = $request->validated();
		$nik = (string)$input["nik"];
		// Requested NIK must be in the caller's team, otherwise 403
		$this->check_team_member($request, $nik);

		$biodata = BiodataModel::with([
			'riwayat_detail_perusahaan.detail_perusahaan.lokasi.tipe_lokasi'
		])->where('nik', $nik)->first();

		if (!isset($biodata)) {
			$res["message"] = __('domain.employee_not_found_70c437');
			$this->jsonFalse($res);
		}

		$now = Carbon::now();
		$today = Carbon::today();
		$first_date = Carbon::createFromFormat('!Y-m', $input["month"])->startOfMonth();
		$last_date = $first_date->copy()->endOfMonth()->startOfDay();
		$is_running = $today->between($first_date, $last_date);

		// Never count days after today
		$end_date = $last_date->lt($today) ? $last_date : $today->copy();

		// Optional date stops the count early, only if it falls inside the requested month
		$target_date = isset($input['date']) ? Carbon::createFromFormat('!Y-m-d', $input['date']) : null;
		$use_target_date = isset($target_date) && $target_date->between($first_date, $last_date);
		if ($use_target_date && $target_date->lt($end_date)) {
			$end_date = $target_date;
		}

		$shifts = new ShiftService(); // shift yang berlaku per tanggal (riwayat trn_shift)

		// First working day's shift (effective at the end of the period) is used as the displayed shift (null if no schedule)
		$main_shift = ($shifts->shift_on($nik, $end_date)?->shift?->shift_detail ?? collect())->first(fn($s) => isset($s->waktu_masuk) && isset($s->waktu_keluar));

		// Office location from master data, same format as team_activity (no check-in location is stored)
		$mst_lokasi = $biodata->riwayat_detail_perusahaan?->detail_perusahaan?->lokasi;
		$office_location = isset($mst_lokasi) ? $mst_lokasi->tipe_lokasi?->nama . " - " . $mst_lokasi->nama : null;

		$trn_hari_libur = TrnHariLiburModel::whereBetween('date', [$first_date->format('Y-m-d'), $last_date->format('Y-m-d')])->get()->keyBy('date');
		// Cuti bersama yang tidak memotong cuti juga hari libur karyawan ini (kecuali dia di-exception)
		foreach (app(MassLeaveService::class)->forNik((string)$nik, $first_date->format('Y-m-d'), $last_date->format('Y-m-d')) as $mass_date => $mass_name) {
			if (!isset($trn_hari_libur[$mass_date])) {
				$trn_hari_libur[$mass_date] = (object)["date" => $mass_date, "deskripsi" => $mass_name];
			}
		}

		$trn_activity = TrnActivityModel::with('activity')->where('nik', $nik)
			->whereBetween('date', [$first_date->format('Y-m-d'), $last_date->format('Y-m-d')])
			->get()->groupBy('date');

		// Leave / permit / trip requests not yet generated into trn_activity (pending or approved)
		$cuti_dates = TrnCutiDetailModel::whereBetween('date', [$first_date->format('Y-m-d'), $last_date->format('Y-m-d')])
			->whereHas('cuti', function ($query) use ($nik) {
				$query->where('nik', $nik)->whereNull('rejected_at')->whereNull('canceled_at');
			})->pluck('date')->toArray();

		$izin_dates = TrnIzinDetailModel::whereBetween('date', [$first_date->format('Y-m-d'), $last_date->format('Y-m-d')])
			->whereHas('izin', function ($query) use ($nik) {
				$query->where('nik', $nik)->whereNull('rejected_at')->whereNull('canceled_at');
			})->pluck('date')->toArray();

		$trn_dinas = TrnDinasModel::with('transport.arrival')->where('nik', $nik)
			->whereDate('start_date', '<=', $last_date->format('Y-m-d'))
			->whereDate('end_date', '>=', $first_date->format('Y-m-d'))
			->whereNull('canceled_at')->whereNull('rejected_at')->get();

		// Trip alur baru (trn_dinas_new) milik karyawan ini, termasuk yang dibuat atasannya
		$trn_dinas = $trn_dinas->concat(TrnDinasNewModel::with('destinations.destination_kota')->active()->where('nik', $nik)
			->whereDate('start_date', '<=', $last_date->format('Y-m-d'))
			->whereDate('end_date', '>=', $first_date->format('Y-m-d'))->get());

		$days = [];

		if ($first_date->lte($end_date)) {
			foreach (CarbonPeriod::create($first_date, $end_date) as $day) {

				if ($day->isWeekend()) {
					continue;
				}

				$date = $day->format('Y-m-d');

				if (isset($trn_hari_libur[$date])) {
					$days[] = [
						"date" => $date,
						"status" => "holiday",
						"holiday_name" => $trn_hari_libur[$date]->deskripsi
					];
					continue;
				}

				$day_shift = $shifts->day($nik, $day);

				// Skip off days in the employee's shift schedule
				if ($shifts->has_shift($nik) && (!isset($day_shift->waktu_masuk) || !isset($day_shift->waktu_keluar))) {
					continue;
				}

				$status = null;
				$check_in = null;
				$check_out = null;
				$location = null;
				$late_minutes = 0;

				$dinas = $trn_dinas->first(function ($d) use ($date) {
					return substr($d->start_date, 0, 10) <= $date && substr($d->end_date, 0, 10) >= $date;
				});

				$activity = $trn_activity->get($date)?->first();

				// trn_activity takes priority, then pending requests, otherwise absent
				if (isset($activity->activity)) {
					$act = $activity->activity;

					if ($act->kategori == "cuti") {
						$status = "leave";
					} else if ($act->kategori == "dinas") {
						$status = "trip";
					} else if ($act->kategori == "izin") {
						if ($act->is_izin_time == 1) {
							// Hourly permit counts as present if worked at least 4 hours (same as team_activity)
							if (isset($activity->time_in) && (!isset($activity->time_out) || Carbon::parse($activity->time_in)->diffInMinutes(Carbon::parse($activity->time_out)) >= $this->waktu_masuk)) {
								$status = "on_time";
							} else {
								$status = "absent";
							}
						} else {
							$status = "leave";
						}
					} else if ($act->is_late == 1 || $act->nama == "Terlambat") {
						$status = "late";
					} else if ($act->is_present == 1 || $act->nama == "Hadir") {
						$status = "on_time";
					} else {
						$status = "absent";
					}
				} else if (in_array($date, $cuti_dates) || in_array($date, $izin_dates)) {
					$status = "leave";
				} else if (isset($dinas)) {
					$status = "trip";
				} else if ($date == $today->format('Y-m-d') && (!isset($day_shift->waktu_keluar) || $now->lt(Carbon::parse($date . ' ' . $day_shift->waktu_keluar)))) {
					// No data yet today and the shift hasn't ended, don't mark as absent yet
					continue;
				} else {
					$status = "absent";
				}

				if ($status == "on_time" || $status == "late") {
					$check_in = isset($activity->time_in) ? substr($activity->time_in, 0, 5) : null;
					$check_out = isset($activity->time_out) ? substr($activity->time_out, 0, 5) : null;
					$location = $office_location;
				}

				// Late minutes = check-in minus shift start for that day
				if ($status == "late" && isset($check_in) && isset($day_shift->waktu_masuk)) {
					$diff = strtotime($date . ' ' . $check_in) - strtotime($date . ' ' . substr($day_shift->waktu_masuk, 0, 5));
					$late_minutes = max(0, intdiv($diff, 60));
				}

				// Trip location = arrival city of the latest transport departed on or before this day
				if ($status == "trip" && $dinas instanceof TrnDinasNewModel) {
					// New flow: destination of the latest live leg that departed on or before this day
					$leg = $dinas->destinations->whereNull('canceled_at')->sortByDesc('seq')
						->first(fn($l) => $day->gte(Carbon::parse($l->departure_date)->startOfDay()));
					$location = $leg?->destination_kota?->nama;
				} else if ($status == "trip" && isset($dinas)) {
					$transport = $dinas->transport->sortByDesc('departure_date')->values();
					foreach ($transport as $t) {
						if ($day->gte(Carbon::parse($t->departure_date)->startOfDay())) {
							$location = $t->arrival?->nama;
							break;
						}
					}
				}

				$days[] = [
					"date" => $date,
					"status" => $status,
					"check_in" => $check_in,
					"check_out" => $check_out,
					"location" => $location,
					"late_minutes" => $late_minutes
				];
			}
		}

		$res["data"] = [
			"nik" => $nik,
			"month" => $first_date->format('Y-m'),
			// until is only set for the running month or when date is used
			"until" => $is_running || $use_target_date ? $end_date->format('Y-m-d') : null,
			"shift" => isset($main_shift) ? [
				"start" => substr($main_shift->waktu_masuk, 0, 5),
				"end" => substr($main_shift->waktu_keluar, 0, 5)
			] : null,
			// Newest day first
			"days" => array_reverse($days)
		];

		$this->jsonTrue($res);
	}

	public function team_member_summary(GetTeamMemberSummaryRequest $request)
	{
		$input = $request->validated();
		$nik = (string)$input["nik"];
		$year = (int)$input["year"];
		$this->check_team_member($request, $nik);

		$biodata = BiodataModel::with([
			'riwayat_tingkat_jabatan',
			'status_nikah'
		])->where('nik', $nik)->first();

		if (!isset($biodata)) {
			$res["message"] = __('domain.employee_not_found_70c437');
			$this->jsonFalse($res);
		}

		$res["data"] = [
			"leave" => $this->leave_summary($nik, $year),
			"medical" => $this->medical_summary($biodata, $year)
		];
		$this->jsonTrue($res);
	}

	private function check_team_member(Request $request, string $nik)
	{
		$team = (new GeneralController())->get_bawahan($request);
		$nik_array = array_column($team, 'nik');

		if (!in_array($nik, $nik_array)) {
			$res["message"] = __('domain.employee_is_not_your_team_member_0c61c9');
			$this->jsonFalse($res, 403);
		}
	}

	private function leave_summary(string $nik, int $year)
	{
		$is_current_year = $year == Carbon::now()->year;

		$next_leave = TrnCutiDetailModel::whereHas('activity', function ($query) {
			$query->where('is_plafon_cuti', 1);
		})->whereHas('cuti', function ($query) use ($nik) {
			$query->where('nik', $nik)->whereNotNull('approved_final_at')->whereNull('canceled_at')->whereNull('rejected_at');
		})->where('date', '>', Carbon::today()->format('Y-m-d'))->min('date');

		// tahun berjalan sama persis dengan dashboard karyawan (LeaveSaldoService)
		if ($is_current_year) {
			$saldo = app(LeaveSaldoService::class)->summary($nik);

			return [
				"amount" => $saldo["amount"],
				"used" => $saldo["used"],
				"pending" => $saldo["pending"],
				"remainder" => $saldo["remainder"],
				"next_leave" => isset($next_leave) ? substr($next_leave, 0, 10) : null
			];
		}

		// tahun lain pakai plafon yang terbit di tahun tsb, plus hari pinjam di tahun tsb yang belum dilunasi
		$plafon_cuti = PlafonCutiModel::with([
			'cuti_detail' => function ($query) {
				$query->with('cuti')->whereIn('tipe', ['plafon', 'pinjam'])->whereHas('cuti', function ($query) {
					$query->whereNull('rejected_at')->whereNull('canceled_at');
				});
			}
		])->where('nik', $nik)->whereYear('date', $year)->get();

		// jatah cuti tiap periode dari regulasi trn_batas_plafon_cuti
		$amount = (int)app(CutiPlafonService::class)->amounts($nik, $plafon_cuti)->sum();
		$details = $plafon_cuti->flatMap(fn($p) => $p->cuti_detail);

		$unlinked = TrnCutiDetailModel::with('cuti')->where('tipe', 'pinjam')->where('kode_activity', LeaveSaldoService::KODE_ACTIVITY_PINJAM)->whereNull('id_plafon')->whereHas('cuti', function ($query) use ($nik) {
			$query->where('nik', $nik)->whereNull('canceled_at')->whereNull('rejected_at');
		})->whereYear('date', $year)->get();

		$details = $details->concat($unlinked);

		$used = $details->filter(fn($d) => isset($d->cuti?->approved_final_at))->count();
		$pending = $details->count() - $used;

		return [
			"amount" => $amount,
			"used" => $used,
			"pending" => $pending,
			"remainder" => $amount - $used - $pending,
			"next_leave" => isset($next_leave) ? substr($next_leave, 0, 10) : null
		];
	}

	private function medical_summary($biodata, int $year)
	{
		// tahun berjalan pakai saldo yang aktif hari ini, tahun lain pakai saldo yang aktif di akhir tahun tsb
		$date = $year == Carbon::now()->year ? Carbon::now() : Carbon::create($year)->endOfYear();

		$medical = app(MedicalSaldoService::class)->balance($biodata, $date)
			->filter(fn($item) => $item["type"]->kode_format == "RJ")
			->map(function ($item) use ($biodata, $year) {
				$trn_medical = TrnMedicalModel::where("nik", $biodata->nik)->where('kode_medical_type', $item["type"]->kode)->whereYear('tgl_dokumen', $year)->whereNull('canceled_at')->whereNull('rejected_superior_at')->whereNull('rejected_hrd_at')->get();

				return [
					"total_plafon" => $item["total_plafon"],
					"total_biaya" => $item["total_biaya"],
					"sisa_plafon" => $item["sisa_plafon"],
					"claims" => count($trn_medical),
					"pending" => count($trn_medical->filter(fn($m) => !isset($m->approved_superior_at) && !isset($m->approved_hrd_at)))
				];
			})->first();

		return $medical ?? [
			"total_plafon" => 0,
			"total_biaya" => 0,
			"sisa_plafon" => 0,
			"claims" => 0,
			"pending" => 0
		];
	}
}
