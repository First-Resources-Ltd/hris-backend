<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class PPHTemplateModel extends ParentModel
{
    ## berlaku($date): template tanggal_awal - tanggal_akhir (empty tanggal_akhir = no end)
    use BerlakuTrait;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_template_pph";
    }

    public function detail(): HasMany
    {
        return $this->hasMany(PPHTemplateDetailModel::class, 'id_pph_template', 'id');
    }
}
