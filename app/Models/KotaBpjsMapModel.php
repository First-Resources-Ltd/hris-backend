<?php

namespace App\Models;

## Maps mst_kota.kode to the BPJS TK "Lokasi Pekerjaan" codes used by the template_tk_lanjutan export.
## One row per pairing: a BPJS code can have several cities, a city has at most one BPJS code.
## kode_kota is NULL while a BPJS code has no city yet.
class KotaBpjsMapModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_kota_bpjs_map";
    }
}
