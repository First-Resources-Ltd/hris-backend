<?php

namespace App\Services;

use App\Models\BiodataModel;
use App\Models\SettingAttendanceModel;
use App\Models\TrnGajiFinalModel;
use App\Models\TrnAttendanceModel;
use App\Models\TrnHariLiburModel;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Throwable;

/**
 * Aturan koreksi kehadiran (Attendance Correction):
 * 1. Hanya untuk hari sebelum hari ini, paling lama `max_hari_mundur` hari kerja ke belakang (default 14).
 * 2. Paling banyak `max_revisi` hari yang koreksinya di-approve atasan dalam satu bulan (NULL = tidak dibatasi).
 * 3. Tidak boleh kalau gaji bulan tanggal itu sudah diposting (TrnGajiFinalModel::sudahDipostingBulanIni, aturan sama dengan api-hris).
 * Setting per perusahaan di ess_master.mst_setting_attendance; tanpa baris pakai default.
 */
class AttendanceCorrectionService
{
    const DEFAULT_MAX_DAYS_BACK = 14;

    private ShiftService $shifts;

    public function __construct()
    {
        $this->shifts = new ShiftService();
    }

    /** ['max_days_back' => int, 'max_corrections' => ?int] untuk perusahaan karyawan. */
    public function setting(string $nik): array
    {
        $row = null;
        try {
            $kode = BiodataModel::with('riwayat_detail_perusahaan.detail_perusahaan')->where('nik', $nik)->first()
                ?->riwayat_detail_perusahaan?->detail_perusahaan?->kode_perusahaan;
            if ($kode) $row = SettingAttendanceModel::find($kode);
        } catch (Throwable $e) {
            // Tabel setting belum dibuat: pakai default
        }
        return [
            'max_days_back' => isset($row->max_hari_mundur) ? (int)$row->max_hari_mundur : self::DEFAULT_MAX_DAYS_BACK,
            'max_corrections' => isset($row->max_revisi) ? (int)$row->max_revisi : null,
        ];
    }

    /** Hari kerja: punya jam kerja di shift karyawan pada tanggal itu dan bukan hari libur. Tanpa shift, Senin–Jumat. */
    private function working(string $nik, Carbon $day, array $holidays, bool $has_shift): bool
    {
        if (in_array($day->format('Y-m-d'), $holidays)) return false;
        if (!$has_shift) return !$day->isWeekend();
        $shift_day = $this->shifts->day($nik, $day);
        return isset($shift_day->waktu_masuk, $shift_day->waktu_keluar);
    }

    /** Hari libur nasional (trn_hari_libur) dan cuti bersama tidak potong cuti yang meliburkan karyawan ini. */
    private function holidays(string $nik, Carbon $from, Carbon $until): array
    {
        $national = TrnHariLiburModel::whereBetween('date', [$from->format('Y-m-d'), $until->format('Y-m-d')])
            ->pluck('date')->map(fn($d) => substr((string)$d, 0, 10))->all();
        $mass = array_keys(app(MassLeaveService::class)->forNik($nik, $from->format('Y-m-d'), $until->format('Y-m-d')));

        return array_values(array_unique(array_merge($national, $mass)));
    }

    /** Jumlah hari kerja sesudah [from] sampai [until] (termasuk [until]). */
    public function workingDaysAfter(string $nik, Carbon $from, Carbon $until): int
    {
        if ($until->lte($from)) return 0;
        $has_shift = $this->shifts->has_shift($nik);
        $holidays = $this->holidays($nik, $from->copy()->addDay(), $until);
        $count = 0;
        foreach (CarbonPeriod::create($from->copy()->addDay(), $until) as $day) {
            if ($this->working($nik, $day, $holidays, $has_shift)) $count++;
        }
        return $count;
    }

    /** Tanggal paling lama yang masih boleh: hari kerja sesudahnya sampai hari ini tidak lebih dari [maxDaysBack]. */
    public function firstAllowedDate(string $nik, int $maxDaysBack): Carbon
    {
        $today = Carbon::today();
        $from = $today->copy()->subDays(max(31, $maxDaysBack * 3));
        $has_shift = $this->shifts->has_shift($nik);
        $holidays = $this->holidays($nik, $from, $today);

        // count = hari kerja di (d, today]; mulai dari d = kemarin
        $count = $this->working($nik, $today, $holidays, $has_shift) ? 1 : 0;
        $first = $today->copy()->subDay();
        while ($first->gt($from)) {
            $before = $first->copy()->subDay();
            $next = $count + ($this->working($nik, $first, $holidays, $has_shift) ? 1 : 0);
            if ($next > $maxDaysBack) break;
            $count = $next;
            $first = $before;
        }
        return $first;
    }

    /** Bulan kalender yang memuat [date]: [awal, akhir] (inklusif). Posting gaji dan kuota koreksi dihitung per bulan. */
    public function period(Carbon $date): array
    {
        return [$date->copy()->startOfMonth()->startOfDay(), $date->copy()->endOfMonth()->startOfDay()];
    }

    /** Gaji karyawan untuk bulan [date] sudah diposting. */
    public function isPosted(string $nik, Carbon $date): bool
    {
        try {
            return TrnGajiFinalModel::sudahDipostingBulanIni($nik, $date->format('Y-m-d'));
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Tanggal (Y-m-d) yang koreksinya sudah di-approve atasan dalam periode (approval attendance final di atasan, approved_hrd_at tidak dipakai). */
    public function correctedDates(string $nik, Carbon $start, Carbon $end): array
    {
        return TrnAttendanceModel::where('nik', $nik)
            ->whereDate('date', '>=', $start->format('Y-m-d'))->whereDate('date', '<=', $end->format('Y-m-d'))
            ->whereNotNull('approved_superior_at')->whereNull('canceled_at')
            ->pluck('date')->map(fn($d) => substr((string)$d, 0, 10))->unique()->values()->all();
    }

    /** Pesan kenapa tanggal itu tidak boleh dikoreksi, atau null kalau boleh. */
    public function refusal(string $nik, Carbon $date): ?string
    {
        $date = $date->copy()->startOfDay();
        $setting = $this->setting($nik);

        if ($date->gte(Carbon::today())) {
            return __('domain.attendance_correction_only_for_days_before_today');
        }

        $back = $this->workingDaysAfter($nik, $date, Carbon::today());
        if ($back > $setting['max_days_back']) {
            return __('domain.attendance_can_only_be_applied_up_to_value_working_days_back_value_is_value__c0a620', [
                'arg1' => $setting['max_days_back'], 'arg2' => $date->format('D j M Y'), 'arg3' => $back,
            ]);
        }

        if ($this->isPosted($nik, $date)) {
            return __('domain.attendance_cannot_be_applied_once_the_salary_of_that_month_is_posted', ['arg1' => $date->format('M Y')]);
        }

        if ($setting['max_corrections'] !== null) {
            [$start, $end] = $this->period($date);
            $dates = $this->correctedDates($nik, $start, $end);
            if (!in_array($date->format('Y-m-d'), $dates) && count($dates) >= $setting['max_corrections']) {
                return __('domain.attendance_correction_limit_per_month_reached', ['arg1' => $setting['max_corrections'], 'arg2' => $date->format('M Y')]);
            }
        }
        return null;
    }

    /** Ringkasan untuk app: rentang tanggal yang bisa dipilih dan pemakaian kuota bulan dari tanggal terakhir (kemarin). */
    public function summary(string $nik): array
    {
        $setting = $this->setting($nik);
        $last = Carbon::yesterday();
        $first = $this->firstAllowedDate($nik, $setting['max_days_back']);

        // Bulan yang gajinya sudah diposting tidak bisa dikoreksi: mulai sesudah bulan itu
        while ($first->lte($last) && $this->isPosted($nik, $first)) {
            $first = $first->copy()->addMonthNoOverflow()->startOfMonth();
        }

        [$pStart, $pEnd] = $this->period($last);
        $used = count($this->correctedDates($nik, $pStart, $pEnd));
        return [
            'max_days_back' => $setting['max_days_back'],
            'max_corrections' => $setting['max_corrections'],
            'first_date' => $first->format('Y-m-d'),
            'last_date' => $last->format('Y-m-d'),
            'period_start' => $pStart->format('Y-m-d'),
            'period_end' => $pEnd->format('Y-m-d'),
            'used_in_period' => $used,
        ];
    }
}
