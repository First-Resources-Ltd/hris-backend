<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrnPlafonMedicalModel extends ParentModel
{
    // satu koneksi dengan trn_medical supaya ikut satu transaksi
    protected $connection = 'ess_transaction';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . "trn_plafon_medical";
    }

    public function medical_type(): BelongsTo
    {
        return $this->belongsTo(MedicalTypeModel::class, 'kode_medical', 'kode');
    }
}
