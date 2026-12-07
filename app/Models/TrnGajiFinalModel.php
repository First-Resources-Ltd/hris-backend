<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnGajiFinalModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_gaji_final";
    }

    /**
     * True when the employee has a posted salary, or a paid component, in the month of $tanggal or later.
     * Payment does not require posting (payment_gaji only looks at tanggal_bayar), so both are checked.
     */
    public static function sudahDikunci(string $nik, string $tanggal): bool
    {
        $periode_awal = Carbon::parse($tanggal)->firstOfMonth()->format('Y-m-d');

        return self::where('nik', $nik)->where('tanggal_periode', '>=', $periode_awal)
            ->where(function ($query) {
                $query->whereNotNull('tanggal_posting')
                    ->orWhereHas('detail', function ($query) {
                        $query->whereNotNull('tanggal_bayar');
                    });
            })->exists();
    }

    /**
     * True when the employee has a posted salary in the month of $tanggal or later.
     * Unlike sudahDikunci, payment alone does not count: a month without a posted salary is still open.
     */
    public static function sudahDiposting(string $nik, string $tanggal): bool
    {
        $periode_awal = Carbon::parse($tanggal)->firstOfMonth()->format('Y-m-d');

        return self::where('nik', $nik)->where('tanggal_periode', '>=', $periode_awal)
            ->whereNotNull('tanggal_posting')->exists();
    }

    /**
     * True when payroll is processed for the employee in the month of $tanggal or later, posted or not.
     * Unlike sudahDiposting, a final salary row without tanggal_posting counts too.
     */
    public static function sudahDiproses(string $nik, string $tanggal): bool
    {
        $periode_awal = Carbon::parse($tanggal)->firstOfMonth()->format('Y-m-d');

        return self::where('nik', $nik)->where('tanggal_periode', '>=', $periode_awal)->exists();
    }

    /**
     * True when the employee has a posted salary in the month of $tanggal only.
     * Unlike sudahDiposting, later months do not count: a posted later month leaves this month untouched here.
     */
    public static function sudahDipostingBulanIni(string $nik, string $tanggal): bool
    {
        $periode_awal = Carbon::parse($tanggal)->firstOfMonth()->format('Y-m-d');
        $periode_akhir = Carbon::parse($tanggal)->lastOfMonth()->format('Y-m-d');

        return self::where('nik', $nik)->whereBetween('tanggal_periode', [$periode_awal, $periode_akhir])
            ->whereNotNull('tanggal_posting')->exists();
    }

    public function detail(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany('App\Models\TrnGajiFinalDetailModel', 'id_trn_gaji', 'id');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function detail_perusahaan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnDetailPerusahaanModel', 'id_detail_perusahaan', 'id');
    }

    public function trn_posisi(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnPosisiModel', 'id_trn_posisi', 'id');
    }

    public function tingkat_jabatan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TingkatJabatanModel', 'kode_tingkat_jabatan', 'kode');
    }

    public function tipe_karyawan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipeKaryawanModel', 'kode_tipe_karyawan', 'kode');
    }
}
