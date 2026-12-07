<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class LogGenerateMedicalModel extends ParentModel
{
    protected $connection = 'ess_transaction';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->ess_trn . 'trn_log_generate_medical';
    }

    public function template(): HasMany
    {
        return $this->hasMany(LogGenerateMedicalTemplateModel::class, 'id_log_generate_medical', 'id');
    }

    public function lanjutan(): HasMany
    {
        return $this->hasMany(SaldoMedicalLanjutanModel::class, 'id_log_generate_medical', 'id');
    }
}
