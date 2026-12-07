<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnPenyesuaianGajiModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "trn_penyesuaian_gaji";
    }

    /**
     * Paid = the employee's salary of the same month has this component with tanggal_bayar set.
     * Written as EXISTS so the list can filter and flag paid rows in SQL, without a query per row.
     */
    public function scopeDibayar(\Illuminate\Database\Eloquent\Builder $query, bool $dibayar = true): \Illuminate\Database\Eloquent\Builder
    {
        return $this->whereDiGaji($query, $dibayar, true);
    }

    /**
     * Processed = posting_gaji has pulled this adjustment into payroll: the employee's salary of the same month
     * has a detail row for this component, paid or not. unposting_gaji deletes that row, so it goes back to unprocessed.
     */
    public function scopeDiproses(\Illuminate\Database\Eloquent\Builder $query, bool $diproses = true): \Illuminate\Database\Eloquent\Builder
    {
        return $this->whereDiGaji($query, $diproses, false);
    }

    /** EXISTS (or NOT EXISTS when $ada is false) on the salary detail of the same NIK, component and month. */
    private function whereDiGaji(\Illuminate\Database\Eloquent\Builder $query, bool $ada, bool $harusDibayar): \Illuminate\Database\Eloquent\Builder
    {
        $gaji = (new TrnGajiFinalModel())->getTable();
        $detail = (new TrnGajiFinalDetailModel())->getTable();
        $penyesuaian = $this->getTable();

        return $query->whereExists(function ($sub) use ($gaji, $detail, $penyesuaian, $harusDibayar) {
            $sub->from($gaji)
                ->join($detail, $detail . '.id_trn_gaji', '=', $gaji . '.id')
                ->whereColumn($gaji . '.nik', $penyesuaian . '.nik')
                ->whereColumn($detail . '.kode_komponen_gaji', $penyesuaian . '.kode_komponen_gaji')
                ->whereRaw('YEAR(' . $gaji . '.tanggal_periode) = YEAR(' . $penyesuaian . '.tanggal_periode)')
                ->whereRaw('MONTH(' . $gaji . '.tanggal_periode) = MONTH(' . $penyesuaian . '.tanggal_periode)')
                ->when($harusDibayar, fn ($sub) => $sub->whereNotNull($detail . '.tanggal_bayar'));
        }, 'and', !$ada);
    }

    public function komponenGaji(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\KomponenGajiModel', 'kode_komponen_gaji', 'kode');
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }
}
