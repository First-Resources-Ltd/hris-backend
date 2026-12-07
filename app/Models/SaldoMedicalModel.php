<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// saldo medical per karyawan per periode, di-generate dari mst_medical_plafon. Sisa = amount - used
class SaldoMedicalModel extends ParentModel
{
    // satu koneksi dengan trn_medical supaya ikut satu transaksi
    protected $connection = 'ess_transaction';

    protected $casts = [
        'amount' => 'float',
        'plafon_proporsional' => 'float',
        'used' => 'float',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . "trn_saldo_medical";
    }

    public function medical_type(): BelongsTo
    {
        return $this->belongsTo(MedicalTypeModel::class, 'kode_medical', 'kode');
    }

    public function usage(): HasMany
    {
        return $this->hasMany(SaldoMedicalUsageModel::class, 'id_saldo_medical', 'id');
    }

    public function template_detail(): BelongsTo
    {
        return $this->belongsTo(TemplateMedicalDetailModel::class, 'id_template_medical_detail', 'id');
    }
}
