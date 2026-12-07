<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UMRModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_umr";
    }

    public function kota(): BelongsTo
    {
        return $this->belongsTo(KotaModel::class, 'kode_kota', 'kode');
    }

    ## UMR of a kota that applies on a date: aktif, already started, not ended yet (empty tanggal_akhir = no end)
    ## The latest tanggal_efektif wins, then the latest id when a kota has duplicate rows
    public static function on_date(?string $kode_kota, string $date): ?self
    {
        if (empty($kode_kota)) {
            return null;
        }

        return self::where('kode_kota', $kode_kota)
            ->where('aktif', 1)
            ->whereDate('tanggal_efektif', '<=', $date)
            ->where(function ($query) use ($date) {
                $query->whereNull('tanggal_akhir')->orWhereDate('tanggal_akhir', '>=', $date);
            })
            ->orderBy('tanggal_efektif', 'desc')
            ->orderBy('id', 'desc')
            ->first();
    }
}
