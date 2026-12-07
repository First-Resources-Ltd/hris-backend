<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

// pemakaian saldo medical oleh satu klaim, per saldo (klaim Frame+Lens dari ESS memakai saldo Frame dan saldo Lens)
class SaldoMedicalUsageModel extends ParentModel
{
    // satu koneksi dengan trn_medical supaya ikut satu transaksi
    protected $connection = 'ess_transaction';

    protected $casts = [
        'amount' => 'float',
    ];

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . "trn_saldo_medical_usage";
    }

    public function saldo(): BelongsTo
    {
        return $this->belongsTo(SaldoMedicalModel::class, 'id_saldo_medical', 'id');
    }

    public function trn_medical(): BelongsTo
    {
        return $this->belongsTo(TrnMedicalModel::class, 'id_trn_medical', 'id');
    }
}
