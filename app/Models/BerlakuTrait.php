<?php

namespace App\Models;

use Carbon\Carbon;

## Untuk tabel master dengan periode berlaku tanggal_awal - tanggal_akhir (tanggal_akhir kosong = masih berlaku)
trait BerlakuTrait
{
    ## Data yang berlaku pada $date
    public function scopeBerlaku($query, $date)
    {
        $date = Carbon::parse($date)->format('Y-m-d');

        return $query->where('tanggal_awal', '<=', $date)->where(function ($query) use ($date) {
            $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $date);
        });
    }

    ## Data yang periodenya beririsan dengan $start - $end
    public function scopeBerlakuAntara($query, $start, $end)
    {
        $start = Carbon::parse($start)->format('Y-m-d');
        $end = Carbon::parse($end)->format('Y-m-d');

        return $query->where('tanggal_awal', '<=', $end)->where(function ($query) use ($start) {
            $query->whereNull('tanggal_akhir')->orWhere('tanggal_akhir', '>=', $start);
        });
    }

    ## Cek di collection yang sudah di-load
    public function isBerlaku($date): bool
    {
        $date = Carbon::parse($date)->format('Y-m-d');

        return $this->tanggal_awal <= $date && (!isset($this->tanggal_akhir) || $this->tanggal_akhir >= $date);
    }
}
