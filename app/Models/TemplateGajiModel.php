<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class TemplateGajiModel extends ParentModel
{
    protected $primaryKey = "kode";
    public $incrementing = false;
    protected $keyType = 'string';

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->payroll . "mst_template_gaji";
    }

    public function detail(): HasMany
    {
        return $this->hasMany(TemplateGajiDetailModel::class, 'kode_template_gaji', 'kode');
    }
}
