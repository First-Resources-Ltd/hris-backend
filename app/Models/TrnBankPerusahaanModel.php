<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnBankPerusahaanModel extends ParentModel
{
    

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_bank_perusahaan";
    }

    public function perusahaan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\PerusahaanModel', 'kode_perusahaan', 'kode');
    }

    public function bank(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BankModel', 'kode_bank', 'kode');
    }
}