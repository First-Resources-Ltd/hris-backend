<?php

namespace App\Models;

// Read-only here: recruitment owns the talent_recruitment tables.
class MstHubunganModel extends ParentModel
{
    protected $primaryKey = 'kode';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    public function __construct()
    {
        parent::__construct();
        $this->table = $this->talent_recruitment.'mst_hubungan';
    }
}
