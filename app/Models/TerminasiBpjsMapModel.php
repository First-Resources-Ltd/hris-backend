<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;

## Maps mst_terminasi.kode to the BPJS TK SEBAB NA codes (A1..A10) used by the template_tk_na export.
## One row per pairing: a BPJS code can have several local kodes, a local kode has at most one BPJS code.
## A8, A9 and A10 have no local kode, so their kode_terminasi is NULL.
class TerminasiBpjsMapModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_terminasi_bpjs_map";
    }

    ## Every row, BPJS codes in numeric order (A1..A10, not A1, A10, A2), then in insert order.
    public static function ordered(): Collection
    {
        return static::orderByRaw("CAST(SUBSTRING(kode_na, 2) AS UNSIGNED)")->orderBy("id")->get();
    }
}
