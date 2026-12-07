<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KomponenGajiModel extends ParentModel
{
    /** Component types whose wage HR may change in a Personal Salary update. */
    public const UPDATE_SALARY_TYPES = ['Individual', 'Editable', 'Tunjangan Prestasi'];

    protected $primaryKey = "kode";
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_komponen_gaji";
    }

    /**
     * Components a salary adjustment may use: active components of master type Editable.
     * hitung_gaji only reads adjustments of that type, so any other type would be saved but not change the salary run.
     */
    public function scopeUntukPenyesuaian(Builder $query): Builder
    {
        return $query->where('aktif', 1)->where('type', 'Editable');
    }

    public function komponen_tunjangan(): HasMany
    {
        return $this->hasMany(KomponenTunjanganModel::class, 'kode_komponen_gaji', 'kode');
    }

    public function grup_komponen_gaji(): BelongsTo
    {
        return $this->belongsTo(GrupKomponenGajiModel::class, 'kode_grup_komponen_gaji', 'kode');
    }
}
