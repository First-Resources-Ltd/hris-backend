<?php

namespace App\Models;

class MstKompetensiModel extends ParentModel
{
    protected $primaryKey = 'kode';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_development.'mst_kompetensi';
    }
}
