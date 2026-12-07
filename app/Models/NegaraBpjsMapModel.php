<?php

namespace App\Models;

## Maps mst_negara.kode to the ISO country code BPJS wants in KODE_NEGARA of the template_tk_baru export.
## One row per country: kode_negara is unique, kode_bpjs is the ISO 3166-1 alpha-2 code (ID, US, DE ...).
class NegaraBpjsMapModel extends ParentModel
{
    public function __construct()
    {
        parent::__construct();
        $this->table = $this->hr_mst . "mst_negara_bpjs_map";
    }
}
