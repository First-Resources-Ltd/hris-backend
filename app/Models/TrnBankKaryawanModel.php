<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TrnBankKaryawanModel extends ParentModel
{

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_trn . "trn_bank_karyawan";
    }

    public function biodata(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BiodataModel', 'nik', 'nik');
    }

    public function bank(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\BankModel', 'kode_bank', 'kode');
    }

    public function tipe_akun_bank(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TipeAkunBankModel', 'tipe_akun', 'kode');
    }

    public function bank_perusahaan(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo('App\Models\TrnBankPerusahaanModel', 'id_bank_perusahaan', 'id');
    }
}
