<?php

namespace App\Models;

use Carbon\Carbon;
use DateTime;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TrnPelanggaranModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_pelanggaran";
    }

    ## Last day a violation is active: exactly period_month months after the start date, minus one day
    ## (1 month from 19 Nov ends 18 Dec, 1 month from 27 Oct ends 26 Nov, 2 months from 18 Nov end 17 Jan)
    ## A month that is shorter than the start day does not overflow: 1 month from 31 Jan is 28 Feb, so it ends 27 Feb
    public static function tanggalAkhir(string $tanggal_mulai, int $period_month): string
    {
        return Carbon::parse($tanggal_mulai)->addMonthsNoOverflow($period_month)->subDay()->format('Y-m-d');
    }

    ## Earliest end date a user may send: the day after the last active day (1 month from 1 Oct => 1 Nov)
    public static function tanggalAkhirMinimum(string $tanggal_mulai, int $period_month): string
    {
        return Carbon::parse(self::tanggalAkhir($tanggal_mulai, $period_month))->addDay()->format('Y-m-d');
    }

    ## A violation cannot be dated after the employee's resign date (biodata.tanggal_resign, set when the termination is approved).
    ## The resign date itself is still allowed. Returns one error per date that is after it ($tanggal: label => Y-m-d or null)
    ## @param array<string, mixed> $tanggal
    ## @return list<string>
    public static function setelahResignError(?string $tanggal_resign, array $tanggal): array
    {
        if (! isset($tanggal_resign) || $tanggal_resign === '') {
            return [];
        }

        $resign = substr($tanggal_resign, 0, 10);
        $error = [];

        foreach ($tanggal as $label => $nilai) {
            if (is_string($nilai) && $nilai !== '' && substr($nilai, 0, 10) > $resign) {
                $error[] = $label.' cannot be after the resign date ('.$resign.')';
            }
        }

        return $error;
    }

    ## Warning levels from this level up cut Tunjangan Prestasi (P1 = level 4). Lower levels are warning letters (teguran)
    public const LEVEL_POTONG_TUNJANGAN_PRESTASI = 4;

    ## "YYYY-MM" => first day of that month ("YYYY-MM-01"), null when the text is not a valid month
    public static function periodePotonganTanggal(string $periode): ?string
    {
        $d = DateTime::createFromFormat('!Y-m', $periode);

        return $d !== false && $d->format('Y-m') === $periode ? $d->format('Y-m-01') : null;
    }

    ## Month (Y-m-d) in which a violation starts to cut Tunjangan Prestasi: the saved deduction start ("YYYY-MM" or a date), else tanggal_mulai.
    ## Null when the level is a warning letter (it cuts nothing, so nothing can lock). A posted salary of this month locks the deduction.
    public static function bulanKunciPotongan(int $level, ?string $periode_potongan, string $tanggal_mulai): ?string
    {
        if ($level < self::LEVEL_POTONG_TUNJANGAN_PRESTASI) {
            return null;
        }

        return isset($periode_potongan) && $periode_potongan !== '' ? substr($periode_potongan, 0, 7).'-01' : substr($tanggal_mulai, 0, 10);
    }

    ## UAT 07 ReUAT01 "deduction start in". Returns the error message, or null when $periode (YYYY-MM) may be saved.
    ## - only a level that cuts Tunjangan Prestasi, and only an employee who has Tunjangan Prestasi
    ## - only the current month or the next month
    ## - not a month whose salary is already posted ($gaji_diposting gets "YYYY-MM-01" and answers true or false)
    public static function periodePotonganError(string $periode, int $level, bool $punya_tunjangan_prestasi, Carbon $sekarang, callable $gaji_diposting): ?string
    {
        $tanggal = self::periodePotonganTanggal($periode);

        if (! isset($tanggal)) {
            return 'Deduction start has wrong format, use YYYY-MM';
        }

        if ($level < self::LEVEL_POTONG_TUNJANGAN_PRESTASI) {
            return 'Deduction start cannot be inputted for a warning letter, it does not cut Tunjangan Prestasi';
        }

        if (! $punya_tunjangan_prestasi) {
            return 'Deduction start cannot be inputted, the employee has no Tunjangan Prestasi';
        }

        $bulan_ini = $sekarang->copy()->firstOfMonth()->format('Y-m-01');
        $bulan_depan = $sekarang->copy()->firstOfMonth()->addMonthNoOverflow()->format('Y-m-01');

        if ($tanggal !== $bulan_ini && $tanggal !== $bulan_depan) {
            return 'Deduction start must be the current month or the next month';
        }

        if ($gaji_diposting($tanggal)) {
            return 'Salary of '.substr($tanggal, 0, 7).' has been posted, deduction start cannot be '.($tanggal === $bulan_ini ? 'the current month' : 'that month');
        }

        return null;
    }

    ## Days the Tunjangan Prestasi deduction runs: $durasi_bulan months from the deduction start month when it is set,
    ## else from tanggal_mulai (old rule). Returns [first day, last day] as Y-m-d
    ## @return array{0: string, 1: string}
    public static function jendelaPotongan(string $tanggal_mulai, ?string $periode_potongan, int $durasi_bulan): array
    {
        $mulai = isset($periode_potongan) && $periode_potongan !== '' ? Carbon::parse($periode_potongan)->firstOfMonth()->format('Y-m-d') : Carbon::parse($tanggal_mulai)->format('Y-m-d');

        return [$mulai, self::tanggalAkhir($mulai, $durasi_bulan)];
    }

    ## True when the employee's salary template (latest one effective today) has a Tunjangan Prestasi component with an amount
    public static function punyaTunjanganPrestasi(string $nik): bool
    {
        $hari_ini = Carbon::now()->format('Y-m-d');

        $template = TrnTemplateGajiModel::where('nik', $nik)->where('tanggal_efektif', '<=', $hari_ini)
            ->orderBy('tanggal_efektif', 'desc')->orderBy('id', 'desc')->first();

        if (! isset($template)) {
            return false;
        }

        return TrnKomponenGajiModel::where('id_trn_template_gaji', $template->id)->where('tanggal_efektif', '<=', $hari_ini)->where('upah', '>', 0)
            ->whereHas('komponen_gaji', function ($query) {
                $query->where('type', 'Tunjangan Prestasi');
            })->exists();
    }

    ## Not canceled and not rejected: Pending (Open) and Approved violations both count as active
    ## $kecuali_id skips the violation that is being edited
    private static function belumBatal(string $nik, ?int $kecuali_id = null): Builder
    {
        return self::with(['tingkat_peringatan_detail.tingkat_peringatan'])
            ->where('nik', $nik)
            ->whereNull('canceled_at')
            ->whereNull('rejected_at')
            ->when(isset($kecuali_id), function ($query) use ($kecuali_id) {
                $query->where('id', '<>', $kecuali_id);
            });
    }

    ## Latest violation of the employee that is not canceled or rejected
    public static function terakhir(string $nik, ?int $kecuali_id = null): ?TrnPelanggaranModel
    {
        return self::belumBatal($nik, $kecuali_id)->latest()->first();
    }

    ## Highest warning level that is still active on $tanggal (start <= tanggal <= end), with its last day.
    ## Returns ["tingkat_peringatan" => TingkatPeringatanModel, "tanggal_akhir" => "Y-m-d"] or null when nothing is active
    public static function tingkatAktifTertinggi(string $nik, string $tanggal, ?int $kecuali_id = null): ?array
    {
        $tanggal = Carbon::parse($tanggal)->startOfDay();
        /** @var ?array $tertinggi */
        $tertinggi = null;

        foreach (self::belumBatal($nik, $kecuali_id)->get() as $pelanggaran) {
            $tingkat_peringatan = $pelanggaran->tingkat_peringatan_detail->tingkat_peringatan ?? null;
            if (! isset($tingkat_peringatan)) {
                continue;
            }

            $tanggal_akhir = self::tanggalAkhir($pelanggaran->tanggal_mulai, (int) $tingkat_peringatan->period_month);

            if (Carbon::parse($pelanggaran->tanggal_mulai)->startOfDay()->gt($tanggal) || Carbon::parse($tanggal_akhir)->startOfDay()->lt($tanggal)) {
                continue;
            }

            if (! isset($tertinggi) || $tingkat_peringatan->level > $tertinggi['tingkat_peringatan']->level) {
                $tertinggi = ['tingkat_peringatan' => $tingkat_peringatan, 'tanggal_akhir' => $tanggal_akhir];
            }
        }

        return $tertinggi;
    }

    ## Same precedence as the status filter in EmployeeController::get_violation: canceled, rejected, approved, else pending
    public function statusLabel(): string
    {
        return match (true) {
            (bool) $this->canceled_at => 'Canceled',
            (bool) $this->rejected_at => 'Rejected',
            (bool) $this->approved_at => 'Approved',
            default => 'Pending',
        };
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function tingkat_peringatan_detail(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatPeringatanDetailModel', 'id_tingkat_peringatan_detail', 'id');
    }
}
